<?php

namespace App\Models;

use App\Support\WorkCalendar;
use Illuminate\Database\Eloquent\Model;

class WorkPeriod extends Model
{
    protected $fillable = ['name', 'starts_on', 'ends_on', 'opens', 'closes', 'break_starts', 'break_ends'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'is_default' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => app()->forgetInstance(WorkCalendar::class));
        static::deleted(fn () => app()->forgetInstance(WorkCalendar::class));
    }

    public function summary(): string
    {
        $text = self::label($this->opens).' à '.self::label($this->closes);

        return $this->break_starts
            ? $text.', pause de '.self::label($this->break_starts).' à '.self::label($this->break_ends)
            : $text.', sans pause';
    }

    public static function label(string $time): string
    {
        return ltrim(str_replace(':', 'h', $time), '0');
    }
}
