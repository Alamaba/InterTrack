<?php

namespace App\Support;

use App\Models\Holiday;
use App\Models\WorkPeriod;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Horaires de travail : seul le temps compris dans ces plages compte (pause, nuit et repos exclus). */
class WorkCalendar
{
    /** Dimanche à jeudi (0 = dimanche). */
    public const WORKDAYS = [0, 1, 2, 3, 4];

    private ?Collection $periods = null;

    private ?Collection $holidays = null;

    public static function get(): self
    {
        return app(self::class);
    }

    public function periodFor(CarbonInterface $date): WorkPeriod
    {
        $this->periods ??= WorkPeriod::all();
        $day = $date->format('Y-m-d');

        return $this->periods->first(fn (WorkPeriod $p) => ! $p->is_default
            && $p->starts_on->format('Y-m-d') <= $day && $p->ends_on->format('Y-m-d') >= $day)
            ?? $this->periods->firstWhere('is_default', true);
    }

    public function holidayName(CarbonInterface $date): ?string
    {
        $this->holidays ??= Holiday::all()->mapWithKeys(fn (Holiday $h) => [$h->day->format('Y-m-d') => $h->name]);

        return $this->holidays->get($date->format('Y-m-d'));
    }

    public function isWorkday(CarbonInterface $date): bool
    {
        return in_array($date->dayOfWeek, self::WORKDAYS, true) && $this->holidayName($date) === null;
    }

    /** @return list<array{CarbonInterface, CarbonInterface}> plages travaillées du jour */
    public function slots(CarbonInterface $date): array
    {
        if (! $this->isWorkday($date)) {
            return [];
        }

        $p = $this->periodFor($date);
        $at = fn (string $time) => $date->copy()->setTimeFromTimeString($time);

        return $p->break_starts
            ? [[$at($p->opens), $at($p->break_starts)], [$at($p->break_ends), $at($p->closes)]]
            : [[$at($p->opens), $at($p->closes)]];
    }

    /** Début et fin de la journée de travail, ou null un jour de repos. */
    public function day(CarbonInterface $date): ?array
    {
        $slots = $this->slots($date);

        return $slots ? [$slots[0][0], $slots[count($slots) - 1][1]] : null;
    }

    /** La journée est en cours (pause comprise) : on peut signaler un départ. */
    public function isOpen(?CarbonInterface $at = null): bool
    {
        // Mode essai (ACCESS_RELAX) : le service est toujours ouvert, pour tester un week-end ou le soir.
        if (config('access.relax')) {
            return true;
        }

        $at ??= now();
        $day = $this->day($at);

        return $day !== null && $at >= $day[0] && $at < $day[1];
    }

    /** « open », « break » ou « closed ». */
    public function state(?CarbonInterface $at = null): string
    {
        $at ??= now();

        if (config('access.relax')) {
            return 'open';
        }

        if (! $this->isOpen($at)) {
            return 'closed';
        }

        foreach ($this->slots($at) as [$start, $end]) {
            if ($at >= $start && $at < $end) {
                return 'open';
            }
        }

        return 'break';
    }

    public function minutesBetween(CarbonInterface $from, CarbonInterface $to): int
    {
        $seconds = 0;

        for ($date = $from->copy()->startOfDay(); $date <= $to; $date = $date->copy()->addDay()) {
            foreach ($this->slots($date) as [$start, $end]) {
                $a = max($start->getTimestamp(), $from->getTimestamp());
                $b = min($end->getTimestamp(), $to->getTimestamp());
                $seconds += max(0, $b - $a);
            }
        }

        return intdiv($seconds, 60);
    }

    /** Ajoute des minutes travaillées, sans dépasser la fin de la journée. */
    public function addMinutes(CarbonInterface $from, int $minutes): CarbonInterface
    {
        $cursor = $from->copy();

        foreach ($this->slots($from) as [$start, $end]) {
            if ($cursor >= $end) {
                continue;
            }

            $cursor = $cursor->max($start)->copy();
            $free = intdiv($end->getTimestamp() - $cursor->getTimestamp(), 60);

            if ($minutes <= $free) {
                return $cursor->addMinutes($minutes);
            }

            $minutes -= $free;
            $cursor = $end->copy();
        }

        return $this->day($from)[1] ?? $cursor;
    }

    /** Prochaine ouverture après l'instant donné. */
    public function nextOpening(?CarbonInterface $at = null): ?CarbonInterface
    {
        $at ??= now();

        for ($i = 0; $i <= 30; $i++) {
            $day = $this->day($at->copy()->addDays($i));

            if ($day && $day[0] > $at) {
                return $day[0];
            }
        }

        return null;
    }

    /** Plages du jour en minutes depuis minuit, pour le navigateur : « 480-720,840-1005 ». */
    public function encoded(?CarbonInterface $date = null): string
    {
        return collect($this->slots($date ?? now()))
            ->map(fn (array $s) => ($s[0]->hour * 60 + $s[0]->minute).'-'.($s[1]->hour * 60 + $s[1]->minute))
            ->implode(',');
    }
}
