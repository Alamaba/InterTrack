<?php

namespace App\Enums;

enum DepartureStatus: string
{
    case EnAttente = 'en_attente';
    case EnCours = 'en_cours';
    case Termine = 'termine';
    case Refuse = 'refuse';
    case Annule = 'annule';

    public function label(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::EnCours => 'En cours',
            self::Termine => 'Terminé',
            self::Refuse => 'Refusé',
            self::Annule => 'Annulé',
        };
    }

    /** @return list<self> */
    public static function open(): array
    {
        return [self::EnAttente, self::EnCours];
    }

    /** Statuts visibles par tout le service (le reste ne concerne que l'intéressé et ses chefs). */
    public static function publicOnes(): array
    {
        return [self::EnCours, self::Termine];
    }
}
