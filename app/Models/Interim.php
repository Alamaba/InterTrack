<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** Remplacement d'un chef absent : un agent pour le chef de section, un chef de section pour le chef de service. */
class Interim extends Model
{
    protected $fillable = ['user_id', 'service_id', 'section_id', 'starts_on', 'ends_on', 'ended_at', 'created_by'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'ended_at' => 'datetime'];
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** En cours aujourd'hui (non terminé avant l'heure). */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNull('ended_at')->whereDate('starts_on', '<=', today())->whereDate('ends_on', '>=', today());
    }

    /** Intérims en cours dont l'intérimaire occupe toujours le poste qui le rend éligible. */
    public static function inForce(): Collection
    {
        return static::current()->with(['user', 'service', 'section'])->get()->filter->holds()->values();
    }

    /** Un compte désactivé ou réaffecté perd son intérim. */
    public function holds(): bool
    {
        $user = $this->user;

        return $user->is_active && ($this->section_id
            ? $user->role === Role::Agent && $user->section_id === $this->section_id
            : $user->role === Role::ChefSection && $user->service_id === $this->service_id);
    }

    public function state(): string
    {
        return match (true) {
            $this->ended_at !== null || $this->ends_on->lt(today()) => 'termine',
            $this->starts_on->gt(today()) => 'prevu',
            default => $this->holds() ? 'en_cours' : 'sans_effet',
        };
    }

    public function position(): string
    {
        return $this->section_id ? 'chef de section · '.$this->section->name : 'chef de service · '.$this->service->name;
    }
}
