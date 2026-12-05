<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/** Double authentification par code temporaire (TOTP), compatible avec les applications courantes. */
class Mfa
{
    public static function secret(): string
    {
        return (new Google2FA)->generateSecretKey(32);
    }

    public static function uri(User $user, string $secret): string
    {
        return (new Google2FA)->getQRCodeUrl(config('app.name'), $user->username, $secret);
    }

    /** Renvoie la période du code accepté, ou null. Un code déjà utilisé est refusé. */
    public static function matchingStep(string $secret, string $code, ?int $lastStep = null): ?int
    {
        $code = preg_replace('/\s+/', '', $code);

        if (! preg_match('/^\d{6}$/', $code)) {
            return null;
        }

        $step = (new Google2FA)->verifyKeyNewer($secret, $code, $lastStep ?? 0, 1);

        return $step === false ? null : (int) $step;
    }

    /** Vérifie un code d'application ou de secours et le consomme. Renvoie « app », « recovery » ou null. */
    public static function consume(User $user, string $code): ?string
    {
        return DB::transaction(function () use ($user, $code) {
            $fresh = User::lockForUpdate()->findOrFail($user->id);

            if (! $fresh->hasMfa()) {
                return null;
            }

            if (($step = self::matchingStep($fresh->mfa_secret, $code, $fresh->mfa_last_step)) !== null) {
                $fresh->forceFill(['mfa_last_step' => $step])->save();

                return 'app';
            }

            $normal = self::normalize($code);
            $codes = $fresh->mfa_recovery_codes ?? [];

            foreach ($codes as $index => $hash) {
                if (strlen($normal) === 10 && Hash::check($normal, $hash)) {
                    unset($codes[$index]);
                    $fresh->forceFill(['mfa_recovery_codes' => array_values($codes)])->save();

                    return 'recovery';
                }
            }

            return null;
        });
    }

    /** @return array{0: list<string>, 1: list<string>} codes à montrer une seule fois, et leurs empreintes */
    public static function recoveryCodes(): array
    {
        $plain = collect(range(1, 8))->map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)))->all();

        return [$plain, array_map(fn (string $code) => Hash::make(self::normalize($code)), $plain)];
    }

    private static function normalize(string $code): string
    {
        return Str::lower(preg_replace('/[^A-Za-z0-9]/', '', $code));
    }
}
