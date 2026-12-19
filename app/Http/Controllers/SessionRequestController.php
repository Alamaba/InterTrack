<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Holiday;
use App\Models\SessionRequest;
use App\Models\User;
use App\Support\Alerts;
use App\Support\Audit;
use App\Support\WorkCalendar;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Ouverture de session hors des heures de travail : l'agent ou son chef la demande avant l'heure limite ;
 * ses chefs la voient, et le courriel part tout seul à l'heure limite vers ceux qui ouvrent les sessions
 * (voir SessionDigest).
 */
class SessionRequestController extends Controller
{
    public function index(Request $request)
    {
        $me = $request->user();

        return view('sessions.index', [
            'days' => $me->canValidate() ? $this->grouped(SessionRequest::receivedBy($me)) : null,
            'mine' => $me->role->canDeclare() ? $this->grouped(SessionRequest::where('user_id', $me->id)) : null,
        ]);
    }

    /** Détail d'un jour, en une seule page : toutes les demandes que l'on peut voir ce jour-là. */
    public function day(Request $request, string $date)
    {
        $me = $request->user();
        abort_unless(Carbon::hasFormat($date, 'Y-m-d') && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)), 404);
        $day = Carbon::createFromFormat('Y-m-d', $date)->startOfDay();

        $requests = SessionRequest::whereDate('work_date', $day)->where('status', '!=', SessionRequest::CANCELLED)
            ->with(['user', 'section', 'service'])->orderBy('starts_at')->get()
            ->filter(fn (SessionRequest $r) => $r->canBeSeenBy($me))->values();

        abort_if($requests->isEmpty(), 404);

        return view('sessions.day', ['day' => $day, 'requests' => $requests]);
    }

    public function create(Request $request)
    {
        $me = $request->user();
        abort_unless($me->service_id, 403, 'Votre compte n\'est rattaché à aucun service.');

        return view('sessions.create', [
            'team' => $this->team($me),
            'holidays' => Holiday::where('day', '>=', today()->subDays(7))->pluck('day')->map(fn ($d) => $d->format('Y-m-d'))->all(),
            'workdays' => WorkCalendar::WORKDAYS,
            'cutoff' => (string) config('access.cutoff'),
            'relax' => (bool) config('access.relax'),
            // Fin de la journée de travail, jour par jour : la session ne peut pas commencer avant.
            'closes' => collect(range(0, 90))->mapWithKeys(fn (int $i) => [
                ($d = today()->addDays($i))->format('Y-m-d') => ($day = WorkCalendar::get()->day($d)) ? $day[1]->format('H:i') : null,
            ])->all(),
        ]);
    }

    public function store(Request $request)
    {
        $me = $request->user();
        abort_unless($me->service_id, 403, 'Votre compte n\'est rattachée à aucun service.');
        $team = $this->team($me);

        $data = $request->validate([
            'work_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'reason' => ['required', 'string', 'max:300'],
            'agents' => ['required', 'array', 'min:1', 'max:50'],
            'agents.*' => ['integer', 'distinct'],
            'hours' => ['required', 'array'],
        ], [
            'agents.required' => 'Choisissez au moins une personne.',
            'agents.min' => 'Choisissez au moins une personne.',
        ]);

        // Seules les personnes de son équipe, ou soi-même.
        $people = $team->whereIn('id', $data['agents'])->values();

        if ($people->count() !== count($data['agents'])) {
            throw ValidationException::withMessages(['agents' => 'Une des personnes choisies ne fait pas partie de votre équipe.']);
        }

        // Chaque personne a ses propres heures.
        $agents = $people->map(function (User $person) use ($data) {
            $hours = Validator::make((array) ($data['hours'][$person->id] ?? []), [
                'starts_at' => ['required', 'date_format:H:i'],
                'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            ], [
                'starts_at.required' => "Indiquez l'heure de début de {$person->name}.",
                'ends_at.required' => "Indiquez l'heure de fin de {$person->name}.",
                'date_format' => "Les heures de {$person->name} ne sont pas valides.",
                'ends_at.after' => "L'heure de fin de {$person->name} doit suivre son heure de début.",
            ]);

            if ($hours->fails()) {
                throw ValidationException::withMessages(['hours' => $hours->errors()->first()]);
            }

            return ['id' => $person->id, 'name' => mb_convert_case(mb_strtolower($person->name), MB_CASE_TITLE), 'username' => $person->username]
                + ['starts_at' => $hours->validated()['starts_at'], 'ends_at' => $hours->validated()['ends_at']];
        });

        $day = Carbon::parse($data['work_date']);

        // Un jour travaillé, la session ne peut commencer qu'une fois la journée de travail terminée.
        if (! config('access.relax') && ($closing = WorkCalendar::get()->day($day))) {
            $closes = $closing[1]->format('H:i');

            foreach ($agents as $agent) {
                if ($agent['starts_at'] < $closes) {
                    throw ValidationException::withMessages(['hours' => "{$agent['name']} : le travail se termine à {$closes} ce jour-là, la session ne peut pas commencer à {$agent['starts_at']}."]);
                }
            }
        }
        $deadline = SessionRequest::deadlineFor($day);

        if (! config('access.relax') && now() > $deadline) {
            $weekend = SessionRequest::kindFor($day) === 'weekend';

            throw ValidationException::withMessages(['work_date' => ($weekend
                ? 'Pour un week-end ou un jour férié, la demande se dépose au plus tard le '
                : 'Pour un soir de semaine, la demande se dépose au plus tard le jour même, ')
                .$deadline->translatedFormat('l d/m').' à '.$deadline->format('H:i').' : ce délai est dépassé.']);
        }

        $leave = SessionRequest::create([
            'user_id' => $me->id,
            'service_id' => $me->service_id,
            'section_id' => $me->section_id,
            'work_date' => $day,
            'starts_at' => $agents->min('starts_at'),
            'ends_at' => $agents->max('ends_at'),
            'reason' => $data['reason'],
            'agents' => $agents->all(),
        ]);

        Audit::log('session', "Demande du {$day->format('d/m/Y')} de {$leave->window()}");
        Alerts::sessionSubmitted($leave->load(['user', 'service']));

        return redirect()->route('sessions.index')->with('success', 'Demande enregistrée : elle sera transmise à '.config('access.team').' le '.$leave->sendsAt()->translatedFormat('l d/m à H:i').'.');
    }

    public function cancel(Request $request, SessionRequest $sessionRequest)
    {
        abort_unless($sessionRequest->isOwnedBy($request->user()), 403);
        abort_unless($sessionRequest->isPending(), 409, 'Cette demande a déjà été traitée.');

        $sessionRequest->forceFill(['status' => SessionRequest::CANCELLED])->save();
        Audit::log('session', 'Demande retirée');

        return redirect()->route('sessions.index')->with('success', 'Demande retirée.');
    }

    /** Demandes de l'équipe regroupées par jour : à venir d'abord (le plus proche en tête), puis les deux dernières semaines. */
    private function grouped($query)
    {
        $today = today()->format('Y-m-d');
        $groups = $query->where('work_date', '>=', today()->subDays(14))->where('status', '!=', SessionRequest::CANCELLED)
            ->with(['user', 'section', 'service'])->orderBy('starts_at')->get()
            ->groupBy(fn (SessionRequest $r) => $r->work_date->format('Y-m-d'))->toBase();

        return $groups->filter(fn ($g, string $day) => $day >= $today)->sortKeys()
            ->merge($groups->filter(fn ($g, string $day) => $day < $today)->sortKeysDesc());
    }

    /** Personnes pour lesquelles on peut demander une session : soi-même et, pour un chef, ses agents. */
    private function team(User $me)
    {
        $agents = match ($me->role) {
            Role::ChefSection => User::where('role', Role::Agent)->where('section_id', $me->section_id),
            Role::Responsable => User::where('role', Role::Agent)->where('service_id', $me->service_id)->whereNull('section_id'),
            default => null,
        };

        return collect([$me])
            ->concat($agents ? $agents->where('is_active', true)->orderBy('name')->get() : [])
            ->unique('id')->values();
    }
}
