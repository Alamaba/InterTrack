<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Service extends Model
{
    protected $fillable = ['name', 'department_id', 'is_cell'];

    protected $attributes = ['is_cell' => false];

    /** Une cellule est une équipe rattachée au département, sans sections. */
    protected function casts(): array
    {
        return ['is_cell' => 'boolean'];
    }

    /** Services sans chef en poste, ou dont le chef est remplacé par un intérimaire. */
    public static function uncoveredIds(?int $departmentId = null): array
    {
        $replaced = Interim::inForce()->whereNull('section_id')->pluck('service_id');

        return static::where('is_cell', false)
            ->when($departmentId, fn ($q, $id) => $q->where('department_id', $id))
            ->where(fn ($q) => $q->whereIn('id', $replaced)->orWhereDoesntHave('users', fn ($u) => $u
                ->where('role', Role::ChefService)->where('is_active', true)))
            ->pluck('id')->all();
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function departures(): HasMany
    {
        return $this->hasMany(Departure::class);
    }
}
