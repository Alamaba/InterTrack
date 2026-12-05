<?php

namespace App\Models;

use App\Support\WorkCalendar;
use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    protected $fillable = ['day', 'name'];

    protected function casts(): array
    {
        return ['day' => 'date'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => app()->forgetInstance(WorkCalendar::class));
        static::deleted(fn () => app()->forgetInstance(WorkCalendar::class));
    }
}
