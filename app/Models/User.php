<?php

namespace App\Models;

use App\Enums\DepartureStatus;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use NotificationChannels\WebPush\HasPushSubscriptions;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable;

    protected $fillable = ['name', 'username', 'phone', 'role', 'department_id', 'service_id', 'section_id', 'is_active', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function departures(): HasMany
    {
        return $this->hasMany(Departure::class);
    }

    /** Départ non clôturé (en attente ou en cours). */
    public function openDeparture(): HasOne
    {
        return $this->hasOne(Departure::class)
            ->ofMany(['id' => 'max'], fn ($q) => $q->whereIn('status', DepartureStatus::open()));
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    /** Identifiants des services dont l'utilisateur voit l'activité. */
    public function visibleServiceIds(): array
    {
        return match ($this->role) {
            Role::Admin => [],
            Role::ChefDepartement => Service::where('department_id', $this->department_id)->pluck('id')->all(),
            default => $this->service_id ? [$this->service_id] : [],
        };
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? route('photos.show', [$this, 'v' => substr(md5($this->photo_path), 0, 8)]) : null;
    }

    public function initials(): string
    {
        return collect(preg_split('/\s+/', trim($this->name)))
            ->take(2)
            ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');
    }

    public function affectation(): string
    {
        return $this->section?->name ?? $this->service?->name ?? $this->department?->name ?? 'Administration';
    }
}
