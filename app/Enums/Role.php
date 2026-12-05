<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case ChefDepartement = 'chef_departement';
    case ChefService = 'chef_service';
    case ChefSection = 'chef_section';
    case Agent = 'agent';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrateur',
            self::ChefDepartement => 'Chef de département',
            self::ChefService => 'Chef de service',
            self::ChefSection => 'Chef de section',
            self::Agent => 'Agent',
        };
    }

    /** Seuls les agents et les chefs de section signalent leurs départs. */
    public function canDeclare(): bool
    {
        return in_array($this, [self::Agent, self::ChefSection], true);
    }

    public function canValidate(): bool
    {
        return in_array($this, [self::ChefService, self::ChefSection], true);
    }
}
