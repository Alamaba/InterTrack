<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case ChefDepartement = 'chef_departement';
    case ChefService = 'chef_service';
    case ChefSection = 'chef_section';
    case Responsable = 'responsable';
    case Agent = 'agent';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrateur',
            self::ChefDepartement => 'Chef de département',
            self::ChefService => 'Chef de service',
            self::ChefSection => 'Chef de section',
            self::Responsable => 'Responsable de cellule',
            self::Agent => 'Agent',
        };
    }

    /** Les agents, les chefs de section et les responsables de cellule signalent leurs départs. */
    public function canDeclare(): bool
    {
        return in_array($this, [self::Agent, self::ChefSection, self::Responsable], true);
    }
}
