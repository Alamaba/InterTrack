<?php

namespace App\Models;

use App\Models\Concerns\WithinAuthority;
use App\Support\WorkCalendar;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Demande d'ouverture de session hors des heures de travail (soir ou week-end). */
class SessionRequest extends Model
{
    use WithinAuthority;

    /** Déposée, en attente de l'heure limite : le courriel part alors tout seul. */
    public const PENDING = 'pending';

    /** Transmise à l'équipe qui ouvre les sessions. */
    public const SENT = 'sent';

    public const CANCELLED = 'cancelled';

    /** La date était passée avant l'envoi. */
    public const EXPIRED = 'expired';

    protected $fillable = [
        'user_id', 'service_id', 'section_id', 'work_date', 'starts_at', 'ends_at', 'reason', 'agents',
        'status', 'mailed_at',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'agents' => 'array',
            'mailed_at' => 'datetime',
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

    /** « weekend » (repos ou férié) ou « evening » (jour travaillé, après les heures). */
    public static function kindFor(CarbonInterface $day): string
    {
        return WorkCalendar::get()->isWorkday($day) ? 'evening' : 'weekend';
    }

    /**
     * Dernier moment pour déposer la demande : l'heure limite du jour même s'il est travaillé,
     * sinon celle du dernier jour travaillé qui précède (le jeudi pour le week-end).
     */
    public static function deadlineFor(CarbonInterface $day): CarbonInterface
    {
        $calendar = WorkCalendar::get();
        $limit = $day->copy()->startOfDay();

        for ($guard = 0; $guard < 30 && ! $calendar->isWorkday($limit); $guard++) {
            $limit->subDay();
        }

        return $limit->setTimeFromTimeString((string) config('access.cutoff'));
    }

    /** Plage d'ensemble : du début le plus tôt à la fin la plus tard, tous agents confondus. */
    public function window(): string
    {
        return substr($this->starts_at, 0, 5).' – '.substr($this->ends_at, 0, 5);
    }

    /** Les personnes avec leurs heures ; une demande ancienne, faite avant les heures par agent, reprend la plage d'ensemble. */
    public function people(): array
    {
        return array_map(fn (array $agent) => $agent + [
            'starts_at' => substr($this->starts_at, 0, 5),
            'ends_at' => substr($this->ends_at, 0, 5),
        ], $this->agents ?? []);
    }

    /** Moment où le courriel part pour cette demande. */
    public function sendsAt(): CarbonInterface
    {
        return self::deadlineFor($this->work_date);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function isOwnedBy(User $viewer): bool
    {
        return $this->user_id === $viewer->id;
    }

    public function canBeSeenBy(User $viewer): bool
    {
        return $this->isOwnedBy($viewer) || $this->isManagedBy($viewer);
    }

    public function startsOn(): Carbon
    {
        return Carbon::parse($this->work_date->format('Y-m-d').' '.$this->starts_at);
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
}
