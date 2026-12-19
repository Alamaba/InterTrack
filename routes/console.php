<?php

use Illuminate\Foundation\Inspiring;
use App\Support\Alerts;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Le journal d'audit est conservé un an.
Schedule::command('model:prune', ['--model' => [\App\Models\AuditLog::class]])->daily();

// Détection des retards même quand personne n'a l'application ouverte (php artisan schedule:work).
Schedule::call(fn () => Alerts::maintain())->name('retards')->everyMinute()->withoutOverlapping();

// Ouvertures de session hors des heures : le courriel part tout seul à l'heure limite (15 h), regroupé par jour.
Schedule::call(fn () => \App\Support\SessionDigest::send())->name('sessions')->everyMinute()->withoutOverlapping();

Artisan::command('sessions:send {--force : ignorer l\'heure limite}', function () {
    $sent = \App\Support\SessionDigest::send((bool) $this->option('force'));
    $this->info($sent ? "{$sent} demande(s) transmise(s)." : 'Rien à envoyer.');
})->purpose('Envoie le courriel des demandes d\'ouverture de session arrivées à l\'heure limite');
