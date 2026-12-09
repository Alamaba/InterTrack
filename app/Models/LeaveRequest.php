<?php

namespace App\Models;

use App\Models\Concerns\WithinAuthority;
use App\Support\WorkCalendar;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveRequest extends Model
{
    use WithinAuthority;

    protected $fillable = [
        'user_id', 'service_id', 'section_id', 'civility', 'name', 'employee', 'unit', 'starts_on', 'ends_on',
        'working_days', 'days_off', 'exceptional', 'resumes_on', 'unpaid_days', 'signature', 'seen_at', 'seen_by',
    ];

    /** Congés exceptionnels prévus par le modèle : clé => [libellé, durée affichée, jours ouvrables maximum]. */
    public const EXCEPTIONAL = [
        'marriage' => ["Mariage de l'intéressé(e)", '03 jours', 3],
        'paternity' => ['Paternité', '03 jours', 3],
        'child_marriage' => ["Mariage de l'enfant", '1 jour', 1],
        'death_close' => ['Décès : conjoint, enfant, père, mère', '3 jours', 3],
        'death_other' => ['Décès : belle-mère, beau-père, frère, sœur', '1 jour', 1],
    ];

    protected $hidden = ['signature'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'resumes_on' => 'date',
            'seen_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function seenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seen_by');
    }

    /**
     * Jours ouvrables de la période, autres jours inclus (repos et fériés), et jour de reprise.
     *
     * @return array{int, int, CarbonInterface}
     */
    public static function span(CarbonInterface $start, CarbonInterface $end): array
    {
        $calendar = WorkCalendar::get();
        $working = $off = 0;

        for ($day = $start->copy()->startOfDay(); $day <= $end; $day->addDay()) {
            $calendar->isWorkday($day) ? $working++ : $off++;
        }

        // Reprise : le premier jour travaillé après la fin du congé.
        $resume = $end->copy()->startOfDay()->addDay();

        for ($guard = 0; $guard < 60 && ! $calendar->isWorkday($resume); $guard++) {
            $resume->addDay();
        }

        return [$working, $off, $resume];
    }

    public function isOwnedBy(User $viewer): bool
    {
        return $this->user_id === $viewer->id;
    }

    public function canBeSeenBy(User $viewer): bool
    {
        return $this->isOwnedBy($viewer) || $this->isManagedBy($viewer);
    }

    /** Demandes dont dépend l'utilisateur (jamais les siennes). */
    public function scopeReceivedBy(Builder $query, User $viewer): Builder
    {
        $authorities = $viewer->authorities();

        return $authorities === []
            ? $query->whereRaw('1 = 0')
            : $query->where('user_id', '!=', $viewer->id)->where(function (Builder $q) use ($authorities) {
                foreach ($authorities as $authority) {
                    $q->orWhere(fn (Builder $own) => self::within($own, $authority));
                }
            });
    }

    public function fileName(): string
    {
        return 'demande-conge-'.$this->starts_on->format('Y-m-d').'-'.str($this->name)->slug().'.pdf';
    }
}
