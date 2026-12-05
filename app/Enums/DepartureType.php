<?php

namespace App\Enums;

enum DepartureType: string
{
    case Professionnel = 'professionnel';
    case Personnel = 'personnel';

    public function label(): string
    {
        return match ($this) {
            self::Professionnel => 'Professionnel',
            self::Personnel => 'Personnel',
        };
    }
}
