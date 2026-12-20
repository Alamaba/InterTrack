<?php

namespace App\Providers;

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(\App\Support\WorkCalendar::class);

        \Illuminate\Database\Connection::resolverFor('sqlsrv', fn ($pdo, $database, $prefix, $config) => new \App\Database\SqlServerConnection($pdo, $database, $prefix, $config));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Y compris les reconnexions par « Rester connecté ».
        Event::listen(Login::class, function (Login $event) {
            if (request()->hasSession()) {
                request()->session()->put('session_version', (int) $event->user->session_version);
            }
        });
    }
}
