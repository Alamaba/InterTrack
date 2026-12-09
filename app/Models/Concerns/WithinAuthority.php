<?php

namespace App\Models\Concerns;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Qui dépend de qui. Pour les modèles dotés de user_id, service_id, section_id et created_at,
 * les périmètres d'un chef ou d'un intérimaire (User::authorities()) disent ce qu'il peut traiter.
 */
trait WithinAuthority
{
    /** Chef ou intérimaire dont dépend l'auteur (jamais l'auteur lui-même). */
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
}
