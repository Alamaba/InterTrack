<?php

namespace App\Models;

use App\Enums\DepartureStatus;
use App\Enums\DepartureType;
use App\Enums\Role;
use App\Support\WorkCalendar;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Departure extends Model
{
    protected $fillable = [
        'user_id', 'service_id', 'section_id', 'type', 'status', 'destination', 'reason',
        'departed_at', 'expected_return_at', 'returned_at', 'validated_by', 'validated_at', 'refusal_reason',
        'extended_minutes', 'extension_requested', 'extension_note', 'closed_by', 'late_notified_at', 'return_unconfirmed',
    ];

    protected function casts(): array
    {
        return [
            'type' => DepartureType::class,
            'status' => DepartureStatus::class,
            'departed_at' => 'datetime',
            'expected_return_at' => 'datetime',
            'returned_at' => 'datetime',
            'validated_at' => 'datetime',
            'late_notified_at' => 'datetime',
            'extended_minutes' => 'integer',
            'extension_requested' => 'integer',
            'return_unconfirmed' => 'boolean',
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

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public static function duration(int $minutes): string
    {
        return $minutes < 60 ? $minutes.' min' : intdiv($minutes, 60).' h'.($minutes % 60 ? ' '.($minutes % 60) : '');
    }

    /** Section de l'intéressé ; à défaut, sa cellule. */
    public function unitName(): string
    {
        return $this->section?->name ?? $this->service->name;
    }

    /** Chef ou intérimaire pouvant agir sur ce départ (jamais sur le sien). */
    public function isManagedBy(User $viewer): bool
    {
        if ($this->user_id === $viewer->id) {
            return false;
        }

        foreach ($viewer->authorities() as $authority) {
            if ($this->isWithin($authority)) {
                return true;
            }
        }

        return false;
    }

    private function isWithin(array $authority): bool
    {
        return in_array($this->{$authority['column']}, $authority['ids'], true)
            && (! $authority['role'] || $this->user->role === $authority['role'])
            && (! $authority['since'] || $this->created_at >= $authority['since']);
    }

    /** La même condition, côté base de données. */
    private static function within(Builder $query, array $authority): void
    {
        $query->whereIn($authority['column'], $authority['ids'])
            ->when($authority['role'], fn (Builder $q, Role $role) => $q->whereHas('user', fn (Builder $u) => $u->where('role', $role)))
            ->when($authority['since'], fn (Builder $q, $since) => $q->where('created_at', '>=', $since));
    }

    public function canDecideExtension(User $viewer): bool
    {
        return $this->status === DepartureStatus::EnCours && $this->extension_requested && $this->isManagedBy($viewer);
    }

    /** Repousse le retour en temps de travail, sans dépasser la fin de la journée. */
    public function extendBy(int $minutes): void
    {
        $this->expected_return_at = WorkCalendar::get()->addMinutes($this->expected_return_at->max(now()), $minutes);
        $this->extended_minutes += $minutes;
        $this->extension_requested = null;
        $this->late_notified_at = null;
        $this->save();
    }

    /** Il reste du temps de travail après le retour prévu (ou après maintenant). */
    public function canBeExtended(): bool
    {
        $calendar = WorkCalendar::get();
        $end = $calendar->day(now())[1] ?? null;

        return $end !== null && $this->expected_return_at->max(now()) < $end;
    }

    /** Minutes de retard, comptées pendant les heures de travail seulement. */
    public function lateMinutes(): int
    {
        $until = $this->status === DepartureStatus::EnCours ? now() : $this->returned_at;

        return $until && $until > $this->expected_return_at
            ? WorkCalendar::get()->minutesBetween($this->expected_return_at, $until)
            : 0;
    }

    /** Temps passé à l'extérieur pendant les heures de travail. */
    public function workedMinutes(): int
    {
        return $this->departed_at ? WorkCalendar::get()->minutesBetween($this->departed_at, $this->returned_at ?? now()) : 0;
    }

    /** Fin de la journée du départ ; à défaut (jour de repos), le retour prévu. */
    public function closingTime(): CarbonInterface
    {
        $start = $this->departed_at ?? $this->created_at;
        $end = WorkCalendar::get()->day($start)[1] ?? null;

        return $end && $end > $start ? $end : $this->expected_return_at->max($start);
    }

    /** Chefs ayant autorité sur ce départ : eux seuls voient les détails d'un départ personnel. */
    private function isSupervisedBy(User $viewer): bool
    {
        // Un intérimaire voit les motifs de son périmètre, pour la seule durée de l'intérim.
        foreach ($viewer->authorities() as $authority) {
            if ($authority['since'] && $this->isWithin($authority)) {
                return true;
            }
        }

        return match ($viewer->role) {
            Role::ChefDepartement => $this->service->department_id === $viewer->department_id,
            Role::ChefService, Role::Responsable => $this->service_id === $viewer->service_id,
            Role::ChefSection => $this->section_id === $viewer->section_id,
            default => false,
        };
    }

    public function detailsVisibleTo(User $viewer): bool
    {
        return $this->type === DepartureType::Professionnel
            || $this->user_id === $viewer->id
            || $this->isSupervisedBy($viewer);
    }

    public function canBeValidatedBy(User $viewer): bool
    {
        return $this->status === DepartureStatus::EnAttente && $this->isManagedBy($viewer);
    }

    public function scopeVisibleTo(Builder $query, User $viewer): Builder
    {
        $query->whereIn('service_id', $viewer->visibleServiceIds());

        // Chefs de département, de service et responsables voient tous les statuts de leur périmètre.
        if (in_array($viewer->role, [Role::ChefDepartement, Role::ChefService, Role::Responsable], true)) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($viewer) {
            $q->whereIn('status', DepartureStatus::publicOnes())
                ->orWhere('user_id', $viewer->id);

            if ($viewer->role === Role::ChefSection) {
                $q->orWhere('section_id', $viewer->section_id);
            }

            foreach ($viewer->authorities() as $authority) {
                if ($authority['since']) {
                    $q->orWhere(fn (Builder $own) => self::within($own, $authority));
                }
            }
        });
    }

    /** Demandes à traiter : nouveaux départs personnels et prolongations. */
    public function scopePendingFor(Builder $query, User $viewer): Builder
    {
        $query->where('user_id', '!=', $viewer->id)->where(fn (Builder $q) => $q
            ->where('status', DepartureStatus::EnAttente)
            ->orWhere(fn (Builder $e) => $e->where('status', DepartureStatus::EnCours)->whereNotNull('extension_requested')));

        $authorities = $viewer->authorities();

        return $authorities === []
            ? $query->whereRaw('1 = 0')
            : $query->where(function (Builder $q) use ($authorities) {
                foreach ($authorities as $authority) {
                    $q->orWhere(fn (Builder $own) => self::within($own, $authority));
                }
            });
    }

    public function isLate(): bool
    {
        return $this->status === DepartureStatus::EnCours && $this->lateMinutes() > 0;
    }

    /** Clôt un départ encore ouvert (compte désactivé ou changement d'affectation). */
    public function close(): void
    {
        $this->update($this->status === DepartureStatus::EnCours
            ? ['status' => DepartureStatus::Termine, 'returned_at' => now(), 'extension_requested' => null]
            : ['status' => DepartureStatus::Annule]);
    }
}
