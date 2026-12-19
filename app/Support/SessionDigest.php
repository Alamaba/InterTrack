<?php

namespace App\Support;

use App\Mail\SessionOpening;
use App\Models\SessionRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Envoi automatique, à l'heure limite, des demandes d'ouverture de session : un seul courriel regroupe
 * tous les jours dont l'échéance est atteinte (le jeudi à 15 h : vendredi et samedi ensemble).
 */
class SessionDigest
{
    /** Retourne le nombre de demandes transmises. $force ignore l'heure limite (essais). */
    public static function send(bool $force = false): int
    {
        $due = SessionRequest::where('status', SessionRequest::PENDING)->with(['user', 'section', 'service'])->get()
            ->filter(fn (SessionRequest $r) => $force || now() >= $r->sendsAt());

        // Un jour déjà passé n'a plus rien à ouvrir.
        [$late, $due] = $due->partition(fn (SessionRequest $r) => $r->work_date < today());
        $late->each->forceFill(['status' => SessionRequest::EXPIRED])->each->save();

        if ($due->isEmpty()) {
            return 0;
        }

        $to = config('access.mail_to');

        if ($to === []) {
            // Une seule alerte par heure dans le journal : la tâche passe chaque minute.
            Cache::add('sessions-no-recipient', 1, 3600) && Log::warning('Ouvertures de session en attente : aucune adresse (ACCESS_MAIL_TO) pour le courriel.');

            return 0;
        }

        $days = $due->sortBy(fn (SessionRequest $r) => $r->work_date->format('Y-m-d').$r->starts_at)
            ->groupBy(fn (SessionRequest $r) => $r->work_date->format('Y-m-d'));

        try {
            Mail::to($to)->send(new SessionOpening($days));
        } catch (\Throwable $e) {
            // Réessayé à la minute suivante ; le journal ne reçoit l'erreur qu'une fois par heure.
            Cache::add('sessions-mail-failed', 1, 3600) && report($e);

            return 0;
        }

        $due->each(function (SessionRequest $r) {
            $r->forceFill(['status' => SessionRequest::SENT, 'mailed_at' => now()])->save();
            Alerts::sessionSent($r);
        });

        Audit::log('session', 'Courriel envoyé : '.$due->count().' demande'.($due->count() > 1 ? 's' : '').' pour '.$days->count().' jour'.($days->count() > 1 ? 's' : ''));

        return $due->count();
    }
}
