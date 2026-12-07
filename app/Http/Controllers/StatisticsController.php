<?php

namespace App\Http\Controllers;

use App\Enums\DepartureStatus;
use App\Enums\DepartureType;
use App\Enums\Role;
use App\Models\Departure;
use App\Models\Section;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** Statistiques des chefs : uniquement des chiffres, aucun motif. */
class StatisticsController extends Controller
{
    private const PERIODS = [7, 30, 90];

    public function __invoke(Request $request)
    {
        \App\Support\Alerts::maintain();
        $me = $request->user();

        // Périmètre : département, service, cellule, ou la seule section pour un chef de section.
        $all = Section::with('service')
            ->whereIn('service_id', $me->visibleServiceIds())
            ->when($me->role === Role::ChefSection, fn ($q) => $q->whereKey($me->section_id))
            ->orderBy('name')->get();

        // Le chef de département choisit d'abord un service, puis une de ses sections.
        $byDepartment = $me->role === Role::ChefDepartement;
        $services = $byDepartment ? Service::whereIn('id', $me->visibleServiceIds())->orderBy('name')->get() : collect();

        $service = $request->validate([
            'service' => ['nullable', 'integer', Rule::in($services->pluck('id')->all())],
        ])['service'] ?? null;
        $service = $service ? (int) $service : null;

        $sections = match (true) {
            ! $byDepartment => $all,
            $service !== null => $all->where('service_id', $service)->values(),
            default => $all->take(0),
        };

        $input = $request->validate([
            'days' => ['nullable', Rule::in(self::PERIODS)],
            'section' => ['nullable', 'integer', Rule::in($sections->modelKeys())],
        ]);

        $days = (int) ($input['days'] ?? 30);
        $selected = isset($input['section']) ? (int) $input['section'] : null;

        // Les cellules n'ont pas de sections : hors section choisie, on compte par service.
        $section = $selected ?? ($me->role === Role::ChefSection ? $me->section_id : null);
        $serviceIds = $service !== null ? [$service] : $me->visibleServiceIds();
        $cells = $services->where('is_cell', true);
        $ownCell = $me->role === Role::Responsable ? $me->service : null;
        $from = now()->startOfDay()->subDays($days - 1);

        $scope = fn (): Builder => $section !== null
            ? Departure::where('section_id', $section)
            : Departure::whereIn('service_id', $serviceIds);
        $actual = fn (): Builder => $scope()->whereIn('status', DepartureStatus::publicOnes());

        $departures = $actual()->with('user')->where('departed_at', '>=', $from)->get();
        $previous = $actual()->where('departed_at', '>=', $from->copy()->subDays($days))->where('departed_at', '<', $from)->count();

        // Les retours non confirmés sont comptés à part : leur heure réelle est inconnue.
        $closed = $departures->where('status', DepartureStatus::Termine)->whereNotNull('returned_at');
        $finished = $closed->where('return_unconfirmed', false);
        $late = $finished->filter(fn (Departure $d) => $d->lateMinutes() > 0)->count();

        $requests = $scope()->where('type', DepartureType::Personnel)->where('created_at', '>=', $from)->get();

        $minutes = fn (Departure $d): int => $d->workedMinutes();
        $total = $departures->sum($minutes);

        return view('statistics', [
            'days' => $days,
            'periods' => self::PERIODS,
            'selected' => $selected,
            'sections' => $sections,
            'services' => $services,
            'service' => $service,
            'overview' => $byDepartment && $service === null,
            'scopeLabel' => match (true) {
                $selected !== null => $sections->firstWhere('id', $selected)->name,
                $byDepartment && $service !== null => $cells->firstWhere('id', $service)?->name
                    ?? $services->firstWhere('id', $service)->name.' · '.$sections->count().' section(s)',
                $byDepartment => $me->department?->name.' · '.($services->count() - $cells->count()).' service(s)'
                    .($cells->count() ? ' · '.$cells->count().' cellule(s)' : ''),
                $ownCell !== null => $ownCell->name,
                $sections->count() === 1 => $sections->first()->name,
                default => $sections->count().' sections suivies',
            },
            'count' => $departures->count(),
            'previous' => $previous,
            'split' => $this->split($departures),
            'totalTime' => $this->human($total),
            'averageTime' => $this->human($departures->count() ? intdiv($total, $departures->count()) : 0),
            'finished' => $finished->count(),
            'late' => $late,
            'unconfirmed' => $closed->count() - $finished->count(),
            'requests' => [
                'Acceptées' => $requests->whereIn('status', DepartureStatus::publicOnes())->count(),
                'Refusées' => $requests->where('status', DepartureStatus::Refuse)->count(),
                'En attente' => $requests->where('status', DepartureStatus::EnAttente)->count(),
            ],
            'timeline' => $this->timeline($departures, $from, $days),
            'hours' => $this->hours($departures),
            // Vue département : on compare les services et cellules ; sinon les sections.
            'comparison' => ($byDepartment && $service === null
                    ? $services->map(fn (Service $s) => ['label' => $s->name, 'sub' => $s->is_cell ? 'Cellule' : $all->where('service_id', $s->id)->count().' section(s)']
                        + $this->split($departures->where('service_id', $s->id)))
                    : ($section !== null ? $all->where('id', $section) : $sections)->map(fn (Section $s) => ['label' => $s->name, 'sub' => $s->service->name]
                        + $this->split($departures->where('section_id', $s->id))))
                ->sortByDesc(fn (array $row) => $row['pro'] + $row['perso'])->values(),
            'people' => $departures->groupBy('user_id')
                ->map(fn (Collection $own) => [
                    'label' => $own->first()->user->name,
                    'count' => $own->count(),
                    'minutes' => $own->sum($minutes),
                    'time' => $this->human($own->sum($minutes)),
                    'pro' => $own->where('type', DepartureType::Professionnel)->sum($minutes),
                    'perso' => $own->where('type', DepartureType::Personnel)->sum($minutes),
                ])
                ->sortByDesc('minutes')->take(6)->values(),
        ]);
    }

    private function split(Collection $departures): array
    {
        return [
            'pro' => $departures->where('type', DepartureType::Professionnel)->count(),
            'perso' => $departures->where('type', DepartureType::Personnel)->count(),
        ];
    }

    /** Une colonne par jour, ou par semaine sur les longues périodes. */
    private function timeline(Collection $departures, $from, int $days): array
    {
        $step = $days > 30 ? 7 : 1;
        $columns = [];

        for ($offset = 0; $offset < $days; $offset += $step) {
            $start = $from->copy()->addDays($offset);
            $end = $start->copy()->addDays(min($step, $days - $offset));

            $columns[] = [
                'axis' => $start->format('d/m'),
                'label' => $step === 1 ? $start->translatedFormat('l j F') : 'Du '.$start->format('d/m').' au '.$end->copy()->subDay()->format('d/m'),
            ] + $this->split($departures->filter(fn (Departure $d) => $d->departed_at >= $start && $d->departed_at < $end));
        }

        return $columns;
    }

    /** Heures de départ, sur la journée de travail élargie aux départs hors horaires. */
    private function hours(Collection $departures): array
    {
        $used = $departures->map(fn (Departure $d) => $d->departed_at->hour);
        $columns = [];

        foreach (range(min(7, $used->min() ?? 7), max(18, $used->max() ?? 18)) as $hour) {
            $columns[] = ['axis' => $hour.'h', 'label' => "Entre {$hour} h et ".($hour + 1).' h']
                + $this->split($departures->filter(fn (Departure $d) => $d->departed_at->hour === $hour));
        }

        return $columns;
    }

    private function human(int $minutes): string
    {
        return $minutes < 60 ? $minutes.' min' : intdiv($minutes, 60).' h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }
}
