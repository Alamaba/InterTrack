<?php

namespace App\Models;

use App\Enums\DepartureStatus;
use App\Enums\Role;
use App\Support\Directory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\HasPushSubscriptions;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable;

    protected $fillable = ['name', 'username', 'phone', 'job_title', 'role', 'department_id', 'service_id', 'section_id', 'is_active', 'password', 'must_change_password', 'directory_login'];

    protected $hidden = ['password', 'remember_token', 'mfa_secret', 'mfa_recovery_codes', 'signature'];

    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'directory_login' => 'boolean',
            'mfa_secret' => 'encrypted',
            'mfa_recovery_codes' => 'encrypted:array',
            'mfa_enabled_at' => 'datetime',
            'mfa_last_step' => 'integer',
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

    /** Le mot de passe est celui de l'annuaire, sauf compte créé avec un mot de passe propre. Les administrateurs gardent un accès local. */
    public function usesDirectory(): bool
    {
        return Directory::enabled() && $this->directory_login !== false && ! $this->isAdmin();
    }

    private ?array $authorities = null;

    public function canValidate(): bool
    {
        return $this->authorities() !== [];
    }

    /** Intérim que l'utilisateur assure aujourd'hui, s'il y en a un. */
    public function interim(): ?Interim
    {
        return Interim::current()->with(['user', 'service', 'section'])->where('user_id', $this->id)->get()->first->holds();
    }

    /**
     * Périmètres sur lesquels l'utilisateur peut décider, à titre de chef ou d'intérimaire.
     * Chaque entrée : colonne du départ, identifiants, rôle requis du demandeur, date de début.
     */
    public function authorities(): array
    {
        if ($this->authorities !== null) {
            return $this->authorities;
        }

        $scope = fn (string $column, array $ids, ?Role $role = null, $since = null) => compact('column', 'ids', 'role', 'since');

        $list = match ($this->role) {
            Role::ChefService => [$scope('service_id', [$this->service_id])],
            Role::ChefSection => [$scope('section_id', [$this->section_id], Role::Agent)],
            Role::Responsable => [$scope('service_id', [$this->service_id], Role::Agent)],
            // Il valide les responsables, supplée ceux-ci auprès de leurs agents,
            // et décide pour les chefs de section quand le chef de service n'est pas là.
            Role::ChefDepartement => [
                $scope('service_id', $cells = Service::where('department_id', $this->department_id)->where('is_cell', true)->pluck('id')->all(), Role::Responsable),
                $scope('service_id', $cells, Role::Agent),
                $scope('service_id', Service::uncoveredIds($this->department_id), Role::ChefSection),
            ],
            default => [],
        };

        if ($interim = $this->interim()) {
            $list[] = $interim->section_id
                ? $scope('section_id', [$interim->section_id], Role::Agent, $interim->starts_on)
                : $scope('service_id', [$interim->service_id], null, $interim->starts_on);
        }

        return $this->authorities = array_values(array_filter($list, fn (array $a) => array_filter($a['ids']) !== []));
    }

    /** Identifiants des services et cellules dont l'utilisateur voit l'activité. */
    public function visibleServiceIds(): array
    {
        return match ($this->role) {
            Role::Admin => [],
            Role::ChefDepartement => Service::where('department_id', $this->department_id)->pluck('id')->all(),
            default => $this->service_id ? [$this->service_id] : [],
        };
    }

    public function hasMfa(): bool
    {
        return $this->mfa_enabled_at !== null;
    }

    public function disableMfa(): void
    {
        $this->forceFill(['mfa_secret' => null, 'mfa_recovery_codes' => null, 'mfa_enabled_at' => null, 'mfa_last_step' => null])->save();
    }

    /** Ferme toutes les sessions ouvertes et annule les « Rester connecté ». */
    public function revokeSessions(): void
    {
        $this->forceFill(['session_version' => $this->session_version + 1, 'remember_token' => Str::random(60)])->save();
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
