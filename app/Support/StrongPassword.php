<?php

namespace App\Support;

use Closure;
use Illuminate\Validation\Rules\Password;

/** Politique de mot de passe, vérifiée sur le serveur sans appel à un service extérieur. */
class StrongPassword
{
    public const HINT = '10 caractères minimum, avec des lettres et des chiffres.';

    private const COMMON = ['password', 'motdepasse', 'azerty', 'qwerty', '123456', 'admin', 'demo', 'intertrack', 'djibouti', 'bonjour', 'welcome', 'soleil'];

    public static function rules(?string $username = null, ?string $name = null): array
    {
        return [Password::min(10)->letters()->numbers(), function (string $attribute, mixed $value, Closure $fail) use ($username, $name) {
            $plain = mb_strtolower((string) $value);
            // Ce qui reste une fois retirés les chiffres et signes ajoutés pour « faire fort ».
            $letters = preg_replace('/[^\p{L}]/u', '', $plain);

            if (in_array($letters, self::COMMON, true) || preg_match('/^(.)\1+$/u', $letters) || str_contains($plain, '123456')) {
                $fail('Ce mot de passe est trop courant.');

                return;
            }

            $own = array_filter([$username, ...preg_split('/\s+/', (string) $name)], fn ($part) => mb_strlen((string) $part) >= 4);

            foreach ($own as $part) {
                if (str_contains($plain, mb_strtolower($part))) {
                    $fail('Le mot de passe ne doit pas contenir votre nom ou votre identifiant.');

                    return;
                }
            }
        }];
    }
}
