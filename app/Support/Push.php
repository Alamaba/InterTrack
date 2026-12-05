<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\PushAlert;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Throwable;

class Push
{
    /** Services de push des navigateurs : aucune autre adresse n'est acceptée ni contactée. */
    private const HOSTS = ['fcm.googleapis.com', '.push.services.mozilla.com', '.push.apple.com', '.notify.windows.com'];

    public static function configured(): bool
    {
        return filled(config('webpush.vapid.public_key')) && filled(config('webpush.vapid.private_key'));
    }

    public static function allowedEndpoint(string $endpoint): bool
    {
        $parts = parse_url($endpoint);

        if (($parts['scheme'] ?? '') !== 'https' || isset($parts['port']) || isset($parts['user'])) {
            return false;
        }

        $host = strtolower($parts['host'] ?? '');

        return collect(self::HOSTS)->contains(
            fn (string $allowed) => str_starts_with($allowed, '.') ? str_ends_with($host, $allowed) : $host === $allowed
        );
    }

    /** Envoi après la réponse : un service de push lent ou en panne ne bloque ni n'annule l'action. */
    public static function send(User|Collection $users, string $title, string $body): void
    {
        $targets = collect($users instanceof User ? [$users] : $users->all())->filter(fn (User $u) => $u->is_active);

        if (! self::configured() || $targets->isEmpty()) {
            return;
        }

        defer(function () use ($targets, $title, $body) {
            try {
                Notification::send($targets, new PushAlert($title, $body));
            } catch (Throwable $e) {
                report($e);
            }
        });
    }
}
