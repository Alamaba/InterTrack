<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Interim;
use App\Models\Section;
use App\Models\Service;
use App\Models\User;
use App\Notifications\DepartureAlert;
use App\Support\Audit;
use App\Support\Push;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Désignation des intérimaires, par le chef concerné ou par le chef de département. */
class InterimController extends Controller
{
    public function index(Request $request)
    {
        $me = $request->user();

        $interims = $this->manageable($me)->with(['user', 'service', 'section'])
            ->orderBy('starts_on')->orderBy('id')->get();
        [$past, $open] = $interims->partition(fn (Interim $i) => $i->state() === 'termine');

        return view('interim', [
            'me' => $me,
            'posts' => $this->posts($me, $open),
            'history' => $past->sortByDesc('starts_on')->take(10)->values(),
            'hasCells' => $me->role === Role::ChefDepartement
                && Service::where('department_id', $me->department_id)->where('is_cell', true)->exists(),
        ]);
    }

    /** Les postes que cet utilisateur peut faire remplacer, avec leur titulaire et leurs intérims. */
    private function posts(User $me, Collection $open): Collection
    {
        $units = match ($me->role) {
            Role::ChefSection => collect([$me->section]),
            Role::ChefService => collect([$me->service]),
            Role::ChefDepartement => Service::with(['sections' => fn ($q) => $q->orderBy('name')])
                ->where('department_id', $me->department_id)->where('is_cell', false)->orderBy('name')->get()
                ->flatMap(fn (Service $service) => collect([$service])->concat($service->sections)),
            default => collect(),
        };

        $candidates = $this->candidates($me)->orderBy('name')->get();
        $chiefs = User::where('is_active', true)->whereIn('role', [Role::ChefService, Role::ChefSection])->get();

        return $units->filter()->map(function ($unit) use ($candidates, $chiefs, $open) {
            $section = $unit instanceof Section;
            $matches = fn ($row) => $section
                ? $row->section_id === $unit->id
                : $row->service_id === $unit->id;
            $own = $open->filter(fn (Interim $i) => $matches($i) && ($section || $i->section_id === null));

            return [
                'key' => ($section ? 'section-' : 'service-').$unit->id,
                'section' => $section,
                'role' => $section ? 'Chef de section' : 'Chef de service',
                'unit' => $unit->name,
                'holder' => $chiefs->first(fn (User $u) => $u->role === ($section ? Role::ChefSection : Role::ChefService) && $matches($u)),
                // Un agent remplace son chef de section ; un chef de section, son chef de service.
                'candidates' => $candidates->filter(fn (User $u) => $u->role === ($section ? Role::Agent : Role::ChefSection) && $matches($u))->values(),
                'current' => $own->first(fn (Interim $i) => $i->state() === 'en_cours'),
                'planned' => $own->filter(fn (Interim $i) => $i->state() === 'prevu')->values(),
            ];
        })->values();
    }

    public function store(Request $request)
    {
        $me = $request->user();

        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::in($this->candidates($me)->pluck('id')->all())],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before_or_equal:'.today()->addYear()->format('Y-m-d')],
        ], [
            'starts_on.after_or_equal' => 'L\'intérim ne peut pas commencer dans le passé.',
            'ends_on.after_or_equal' => 'La date de fin doit suivre la date de début.',
            'ends_on.before_or_equal' => 'Un intérim ne peut pas dépasser un an.',
        ]);

        // Le poste découle de la personne : un agent remplace son chef de section, un chef de section son chef de service.
        $deputy = User::findOrFail($data['user_id']);
        $position = ['service_id' => $deputy->service_id, 'section_id' => $deputy->role === Role::Agent ? $deputy->section_id : null];

        $busy = Interim::whereNull('ended_at')->where($position)
            ->whereDate('starts_on', '<=', $data['ends_on'])->whereDate('ends_on', '>=', $data['starts_on'])->with('user')->first();

        if ($busy) {
            throw ValidationException::withMessages([
                'user_id' => "Un intérim est déjà prévu à ce poste sur cette période ({$busy->user->name}). Terminez-le d'abord.",
            ]);
        }

        $interim = Interim::create($data + $position + ['created_by' => $me->id]);
        $period = 'du '.$interim->starts_on->format('d/m').' au '.$interim->ends_on->format('d/m');

        $this->notify(collect([$deputy]), 'Intérim à assurer', "Vous remplacez le {$interim->position()} {$period}.");
        $this->notify($this->holder($interim)->reject->is($me), 'Intérim désigné', "{$deputy->name} vous remplace {$period}.");
        Audit::log('interim', "{$deputy->username} : {$interim->position()}, {$period}");

        return back()->with('success', "{$deputy->name} assurera l'intérim {$period}.");
    }

    public function destroy(Request $request, Interim $interim)
    {
        abort_unless($this->manageable($request->user())->whereKey($interim->id)->exists(), 403);
        abort_if($interim->state() === 'termine', 409, 'Cet intérim est déjà terminé.');

        $interim->update(['ended_at' => now()]);
        $this->notify(collect([$interim->user]), 'Intérim terminé', "Vous n'assurez plus l'intérim du {$interim->position()}.");
        Audit::log('interim', "Fin : {$interim->user->username}, {$interim->position()}");

        return back()->with('success', 'Intérim terminé.');
    }

    /** Personnes que cet utilisateur peut désigner comme intérimaires. */
    private function candidates(User $me): Builder
    {
        $query = User::query()->where('is_active', true);
        $agentsOfSections = fn (Builder $q) => $q->where('role', Role::Agent)->whereNotNull('section_id');

        return match ($me->role) {
            Role::ChefSection => $query->where('role', Role::Agent)->where('section_id', $me->section_id),
            Role::ChefService => $query->where('role', Role::ChefSection)->where('service_id', $me->service_id),
            Role::ChefDepartement => $query
                ->whereIn('service_id', Service::where('department_id', $me->department_id)->where('is_cell', false)->pluck('id'))
                ->where(fn (Builder $q) => $q->where('role', Role::ChefSection)->orWhere($agentsOfSections)),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /** Intérims des postes que cet utilisateur peut gérer. */
    private function manageable(User $me): Builder
    {
        return match ($me->role) {
            Role::ChefSection => Interim::query()->where('section_id', $me->section_id),
            Role::ChefService => Interim::query()->where('service_id', $me->service_id)->whereNull('section_id'),
            Role::ChefDepartement => Interim::query()->whereIn('service_id', $me->visibleServiceIds()),
            default => Interim::query()->whereRaw('1 = 0'),
        };
    }

    /** Le chef remplacé. */
    private function holder(Interim $interim)
    {
        return User::where('is_active', true)
            ->where($interim->section_id
                ? ['role' => Role::ChefSection, 'section_id' => $interim->section_id]
                : ['role' => Role::ChefService, 'service_id' => $interim->service_id])
            ->get();
    }

    private function notify($users, string $title, string $body): void
    {
        Notification::send($users, new DepartureAlert($title, $body, 'dashboard', 'info'));
        Push::send($users->values(), $title, $body);
    }
}
