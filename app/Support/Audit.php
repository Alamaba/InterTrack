<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Str;

/** Aucun mot de passe, code ou secret ne doit être passé ici. */
class Audit
{
    public const ACTIONS = [
        'login' => 'Connexion',
        'login_failed' => 'Échec de connexion',
        'logout' => 'Déconnexion',
        'password_changed' => 'Mot de passe changé',
        'mfa_enabled' => 'Double authentification activée',
        'mfa_disabled' => 'Double authentification désactivée',
        'mfa_failed' => 'Code de vérification refusé',
        'mfa_recovery_used' => 'Code de secours utilisé',
        'mfa_codes' => 'Codes de secours renouvelés',
        'mfa_reset' => 'Double authentification réinitialisée',
        'user_created' => 'Compte créé',
        'user_updated' => 'Compte modifié',
        'structure' => 'Organisation modifiée',
        'schedule' => 'Horaires modifiés',
        'interim' => 'Intérim',
        'leave' => 'Demande de congé',
        'session' => 'Ouverture de session',
        'departure' => 'Fiche d\'autorisation',
    ];

    public static function log(string $action, ?string $details = null, ?User $actor = null, ?string $name = null): void
    {
        $actor ??= request()->user();

        AuditLog::create([
            'user_id' => $actor?->id,
            'actor' => Str::limit($actor?->username ?? $name ?? 'système', 110),
            'action' => $action,
            'details' => $details ? Str::limit($details, 250) : null,
            'ip' => request()->ip(),
        ]);
    }
}
