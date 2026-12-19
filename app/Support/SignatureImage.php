<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/** Une signature dessinée à l'écran : on n'accepte qu'une vraie image PNG, de taille raisonnable. */
class SignatureImage
{
    private const MAX_BYTES = 200_000;

    /** @throws ValidationException */
    public static function clean(string $dataUrl, string $field = 'signature'): string
    {
        $fail = fn () => throw ValidationException::withMessages([$field => 'Signez dans le cadre prévu avant de continuer.']);

        if (! str_starts_with($dataUrl, 'data:image/png;base64,')) {
            $fail();
        }

        $binary = base64_decode(substr($dataUrl, 22), true);
        $info = $binary === false || strlen($binary) > self::MAX_BYTES ? false : @getimagesizefromstring($binary);

        if (! $info || $info[2] !== IMAGETYPE_PNG || $info[0] > 1200 || $info[1] > 600) {
            $fail();
        }

        $image = @imagecreatefromstring($binary);

        if (! $image) {
            $fail();
        }

        // Un cadre resté vide n'est pas une signature.
        $inked = false;

        for ($x = 0; $x < $info[0] && ! $inked; $x += 3) {
            for ($y = 0; $y < $info[1]; $y += 3) {
                $pixel = imagecolorsforindex($image, imagecolorat($image, $x, $y));

                if ($pixel['alpha'] < 100 && ($pixel['red'] + $pixel['green'] + $pixel['blue']) < 700) {
                    $inked = true;
                    break;
                }
            }
        }

        if (! $inked) {
            $fail();
        }

        // Réencodée : ce qui est stocké est exactement une image PNG, rien d'autre.
        imagesavealpha($image, true);
        ob_start();
        imagepng($image, null, 9);

        return 'data:image/png;base64,'.base64_encode(ob_get_clean());
    }

    /**
     * Une signature scannée ou photographiée (PNG ou JPG) : fond blanc rendu transparent, marges retirées,
     * taille ramenée à celle du cadre de signature.
     *
     * @throws ValidationException
     */
    public static function fromUpload(string $binary, string $field = 'image'): string
    {
        $fail = fn () => throw ValidationException::withMessages([$field => 'Cette image ne peut pas être lue : envoyez un PNG ou un JPG de votre signature.']);

        $info = @getimagesizefromstring($binary);

        if (! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true) || $info[0] * $info[1] > 16_000_000) {
            $fail();
        }

        $source = @imagecreatefromstring($binary);

        if (! $source) {
            $fail();
        }

        // Réduite d'abord : le traitement pixel par pixel reste léger.
        $scale = min(1, 900 / max($info[0], $info[1]));
        $w = max(1, (int) round($info[0] * $scale));
        $h = max(1, (int) round($info[1] * $scale));
        $work = imagecreatetruecolor($w, $h);
        imagealphablending($work, false);
        imagesavealpha($work, true);
        imagefill($work, 0, 0, imagecolorallocatealpha($work, 255, 255, 255, 127));
        imagealphablending($work, true);
        imagecopyresampled($work, $source, 0, 0, 0, 0, $w, $h, $info[0], $info[1]);
        imagealphablending($work, false);

        // Le blanc devient transparent ; le trait garde sa couleur. Boîte englobante du trait au passage.
        [$minX, $minY, $maxX, $maxY] = [$w, $h, -1, -1];

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($work, $x, $y);
                $a = ($c >> 24) & 127;
                $lum = 0.299 * (($c >> 16) & 255) + 0.587 * (($c >> 8) & 255) + 0.114 * ($c & 255);
                $paper = max(0.0, min(1.0, ($lum - 150) / 85));
                $opacity = (1 - $a / 127) * (1 - $paper);

                if ($opacity < 0.04) {
                    imagesetpixel($work, $x, $y, imagecolorallocatealpha($work, 255, 255, 255, 127));

                    continue;
                }

                imagesetpixel($work, $x, $y, imagecolorallocatealpha($work, ($c >> 16) & 255, ($c >> 8) & 255, $c & 255, (int) round(127 * (1 - $opacity))));
                [$minX, $minY, $maxX, $maxY] = [min($minX, $x), min($minY, $y), max($maxX, $x), max($maxY, $y)];
            }
        }

        if ($maxX < 0) {
            $fail();
        }

        $pad = 6;
        $srcX = max(0, $minX - $pad);
        $srcY = max(0, $minY - $pad);
        $cropW = min($w, $maxX + $pad + 1) - $srcX;
        $cropH = min($h, $maxY + $pad + 1) - $srcY;
        $fit = min(1, 600 / $cropW, 240 / $cropH);
        $outW = max(1, (int) round($cropW * $fit));
        $outH = max(1, (int) round($cropH * $fit));
        $out = imagecreatetruecolor($outW, $outH);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 255, 255, 255, 127));
        imagecopyresampled($out, $work, 0, 0, $srcX, $srcY, $outW, $outH, $cropW, $cropH);

        ob_start();
        imagepng($out, null, 9);

        return self::clean('data:image/png;base64,'.base64_encode(ob_get_clean()), $field);
    }
}
