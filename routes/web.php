<?php

use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Admin\ScheduleController;
use App\Http\Controllers\Admin\SecurityController as AdminSecurityController;
use App\Http\Controllers\Admin\StructureController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartureController;
use App\Http\Controllers\FollowUpController;
use App\Http\Controllers\InterimController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\MfaChallengeController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PushController;
use App\Http\Controllers\SecurityController;
use App\Http\Controllers\StatisticsController;
use App\Http\Controllers\ValidationController;
use Illuminate\Support\Facades\Route;

// Adresses habituelles de Laravel, redirigées vers leurs équivalents français
Route::redirect('/login', '/connexion');
Route::redirect('/dashboard', '/');

Route::middleware('guest')->group(function () {
    Route::get('/connexion', [AuthController::class, 'create'])->name('login');
    Route::post('/connexion', [AuthController::class, 'store']);
    Route::get('/connexion/verification', [MfaChallengeController::class, 'create'])->name('mfa.challenge');
    Route::post('/connexion/verification', [MfaChallengeController::class, 'store'])->middleware('throttle:20,1');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/deconnexion', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('/profil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::controller(SecurityController::class)->middleware('throttle:30,1')->group(function () {
        Route::get('/mot-de-passe', 'forced')->name('password.forced');
        Route::put('/mot-de-passe', 'updatePassword')->name('password.update');
        Route::post('/profil/double-authentification', 'start')->name('mfa.start');
        Route::get('/profil/double-authentification', 'setup')->name('mfa.setup');
        Route::put('/profil/double-authentification', 'enable')->name('mfa.enable');
        Route::delete('/profil/double-authentification', 'disable')->name('mfa.disable');
        Route::post('/profil/codes-de-secours', 'renewCodes')->name('mfa.codes');
    });

    Route::get('/photos/{user}', [PhotoController::class, 'show'])->name('photos.show');
    Route::post('/profil/photo', [PhotoController::class, 'store'])->name('photos.store');
    Route::delete('/profil/photo', [PhotoController::class, 'destroy'])->name('photos.destroy');
    Route::post('/profil/signature', [\App\Http\Controllers\SignatureController::class, 'store'])->middleware('throttle:20,1')->name('signature.store');
    Route::delete('/profil/signature', [\App\Http\Controllers\SignatureController::class, 'destroy'])->name('signature.destroy');

    Route::middleware('role:chef_departement,chef_service,chef_section,responsable,agent')->controller(NotificationController::class)
        ->prefix('notifications')->name('notifications.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/nouvelles', 'poll')->name('poll');
            Route::post('/tout-lire', 'readAll')->name('read-all');
            Route::post('/{id}', 'open')->whereUuid('id')->name('open');
        });

    Route::middleware(['role:chef_departement,chef_service,chef_section,responsable,agent', 'throttle:30,1'])
        ->controller(PushController::class)->prefix('push')->name('push.')->group(function () {
            Route::post('/abonnement', 'store')->name('store');
            Route::delete('/abonnement', 'destroy')->name('destroy');
            Route::post('/test', 'test')->name('test');
        });

    Route::get('/historique', [DepartureController::class, 'index'])
        ->middleware('role:chef_departement,chef_service,chef_section,responsable,agent')->name('departures.index');
    Route::get('/departs/{departure}/autorisation', [DepartureController::class, 'authorization'])->whereNumber('departure')
        ->middleware(['role:chef_departement,chef_service,chef_section,responsable,agent', 'throttle:60,1'])->name('departures.authorization');
    Route::get('/departs/{departure}/autorisation/signer', [DepartureController::class, 'signForm'])->whereNumber('departure')
        ->middleware('role:chef_departement,chef_service,chef_section,responsable')->name('departures.authorization.sign');
    Route::post('/departs/{departure}/autorisation/signer', [DepartureController::class, 'sign'])->whereNumber('departure')
        ->middleware(['role:chef_departement,chef_service,chef_section,responsable', 'throttle:20,1'])->name('departures.authorization.sign.store');

    Route::get('/statistiques', StatisticsController::class)
        ->middleware('role:chef_departement,chef_service,chef_section,responsable')->name('statistics');

    Route::middleware('role:agent,chef_section,responsable')->group(function () {
        Route::get('/departs/nouveau', [DepartureController::class, 'create'])->name('departures.create');
        Route::post('/departs', [DepartureController::class, 'store'])->name('departures.store');
        Route::post('/departs/{departure}/retour', [DepartureController::class, 'comeBack'])->name('departures.return');
        Route::post('/departs/{departure}/annuler', [DepartureController::class, 'cancel'])->name('departures.cancel');
        Route::post('/departs/{departure}/prolonger', [FollowUpController::class, 'extend'])->name('departures.extend');
    });

    // Un agent peut assurer un intérim : les droits sur chaque départ sont vérifiés par Departure::isManagedBy().
    Route::middleware('role:chef_departement,chef_service,chef_section,responsable,agent')->group(function () {
        Route::get('/validations', [ValidationController::class, 'index'])->name('validations.index');
        Route::post('/departs/{departure}/corriger-retour', [FollowUpController::class, 'correct'])->name('departures.correct');
        Route::post('/departs/{departure}/retour-chef', [FollowUpController::class, 'markReturned'])->name('departures.mark-returned');
        Route::post('/validations/{departure}/prolongation', [FollowUpController::class, 'decide'])->name('validations.extension');
        Route::get('/validations/{departure}/fiche', [ValidationController::class, 'review'])->whereNumber('departure')->name('validations.review');
        Route::post('/validations/{departure}/approuver', [ValidationController::class, 'approve'])->name('validations.approve');
        Route::post('/validations/{departure}/refuser', [ValidationController::class, 'refuse'])->name('validations.refuse');
    });

    Route::middleware('role:chef_departement,chef_service,chef_section,responsable,agent')->controller(LeaveController::class)
        ->prefix('conges')->name('leaves.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/nouvelle', 'create')->middleware('role:chef_section,responsable,agent')->name('create');
            Route::post('/', 'store')->middleware(['role:chef_section,responsable,agent', 'throttle:20,1'])->name('store');
            Route::get('/{leave}', 'show')->whereNumber('leave')->name('show');
            Route::get('/{leave}/pdf', 'pdf')->whereNumber('leave')->middleware('throttle:60,1')->name('pdf');
            Route::delete('/{leave}', 'destroy')->whereNumber('leave')->name('destroy');
        });

    Route::middleware('role:chef_departement,chef_service,chef_section,responsable,agent')->controller(\App\Http\Controllers\SessionRequestController::class)
        ->prefix('sessions')->name('sessions.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/nouvelle', 'create')->middleware('role:chef_section,responsable,agent')->name('create');
            Route::post('/', 'store')->middleware(['role:chef_section,responsable,agent', 'throttle:20,1'])->name('store');
            Route::get('/jour/{date}', 'day')->where('date', '\d{4}-\d{2}-\d{2}')->name('day');
            Route::delete('/{sessionRequest}', 'cancel')->whereNumber('sessionRequest')->name('cancel');
        });

    Route::middleware('role:chef_departement,chef_service,chef_section')->controller(InterimController::class)
        ->prefix('interim')->name('interim.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::delete('/{interim}', 'destroy')->name('destroy');
        });

    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', OverviewController::class)->name('overview');
        Route::get('/journal', [AdminSecurityController::class, 'journal'])->name('journal');
        Route::delete('/utilisateurs/{user}/double-authentification', [AdminSecurityController::class, 'resetMfa'])->name('users.reset-mfa');

        Route::controller(ScheduleController::class)->group(function () {
            Route::get('/horaires', 'index')->name('schedule.index');
            Route::post('/horaires', 'store')->name('schedule.store');
            Route::put('/horaires/{period}', 'update')->name('schedule.update');
            Route::delete('/horaires/{period}', 'destroy')->name('schedule.destroy');
            Route::post('/jours-feries', 'storeHoliday')->name('holidays.store');
            Route::delete('/jours-feries/{holiday}', 'destroyHoliday')->name('holidays.destroy');
        });

        Route::controller(StructureController::class)->prefix('structure/{kind}')->name('structure.')
            ->where(['kind' => 'departements|services|sections|cellules'])->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::get('/{id}', 'edit')->whereNumber('id')->name('edit');
                Route::put('/{id}', 'update')->whereNumber('id')->name('update');
                Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
            });

        Route::get('/annuaire', [UserController::class, 'directory'])->middleware('throttle:60,1')->name('directory');

        Route::resource('utilisateurs', UserController::class)
            ->parameters(['utilisateurs' => 'user'])->names('users')->except(['show', 'destroy']);
    });
});
