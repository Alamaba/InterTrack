<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/** QR code aux couleurs d'InterTrack, généré sur le serveur : le secret ne sort pas de l'application. */
class QrSvg
{
    public static function render(string $text): string
    {
        // Correction d'erreur maximale : le logo central masque une partie des points.
        $matrix = Encoder::encode($text, ErrorCorrectionLevel::H(), 'UTF-8')->getMatrix();
        $size = $matrix->getWidth();
        $quiet = 4;
        $total = $size + 2 * $quiet;
        $centre = $size / 2;
        $hole = $size * 0.1;

        $dots = '';

        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $finder = ($x < 7 && ($y < 7 || $y >= $size - 7)) || ($x >= $size - 7 && $y < 7);
                $logo = hypot($x + 0.5 - $centre, $y + 0.5 - $centre) < $hole + 0.6;

                if ($matrix->get($x, $y) === 1 && ! $finder && ! $logo) {
                    $dots .= sprintf('<circle cx="%.1f" cy="%.1f" r="0.5"/>', $x + $quiet + 0.5, $y + $quiet + 0.5);
                }
            }
        }

        $eyes = '';

        foreach ([[0, 0], [$size - 7, 0], [0, $size - 7]] as [$x, $y]) {
            $x += $quiet;
            $y += $quiet;
            $eyes .= sprintf('<rect x="%.1f" y="%.1f" width="6" height="6" rx="1.4" fill="none" stroke="#10192b" stroke-width="1"/>', $x + 0.5, $y + 0.5);
            $eyes .= sprintf('<rect x="%d" y="%d" width="3" height="3" rx="0.6" fill="#c8431a"/>', $x + 2, $y + 2);
        }

        $c = $quiet + $centre;

        return sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %1$d" role="img" aria-label="QR code de configuration">', $total)
            .'<defs><linearGradient id="qr" gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="'.$total.'" y2="'.$total.'">'
            .'<stop offset="0" stop-color="#10192b"/><stop offset="0.55" stop-color="#27306b"/><stop offset="1" stop-color="#0a5f53"/></linearGradient></defs>'
            .'<rect width="100%" height="100%" rx="3" fill="#ffffff"/>'
            .'<g fill="url(#qr)">'.$dots.'</g>'.$eyes
            .sprintf('<circle cx="%.2f" cy="%.2f" r="%.2f" fill="#ff6a3d"/><circle cx="%.2f" cy="%.2f" r="%.2f" fill="#10192b"/>', $c, $c, $hole * 0.86, $c, $c, $hole * 0.36)
            .'</svg>';
    }
}
