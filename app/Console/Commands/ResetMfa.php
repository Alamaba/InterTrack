<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Console\Command;

class ResetMfa extends Command
{
    protected $signature = 'mfa:reset {username : Identifiant du compte}';

    protected $description = 'Réinitialise la double authentification d\'un compte (secours si l\'administrateur a perdu son téléphone)';

    public function handle(): int
    {
        $user = User::where('username', $this->argument('username'))->first();

        if (! $user) {
            $this->error('Compte introuvable.');

            return self::FAILURE;
        }

        $user->disableMfa();
        $user->revokeSessions();
        Audit::log('mfa_reset', "Compte {$user->username}, depuis la ligne de commande");
        $this->info("Double authentification réinitialisée pour {$user->username}.");

        return self::SUCCESS;
    }
}
