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
