<?php

namespace App\Support;

use App\Models\LeaveRequest;
use Dompdf\Dompdf;
use Dompdf\Options;

/** La demande de congé sur feuille A4 : même modèle à l'écran et dans le fichier PDF. */
class LeavePdf
{
    /** En-tête de l'établissement, intégré à la page (image PNG), ou null s'il n'est pas fourni. */
    public static function header(?string $path = null): ?string
    {
        $path ??= (string) config('leave.header');

        if (! is_file($path) || filesize($path) >= 2_000_000) {
            return null;
        }

        $png = file_get_contents($path);

        return 'data:image/png;base64,'.base64_encode(self::trimEdges($png));
    }

    /** Enlève le filet gris d'1 px que certaines images d'en-tête portent sur leurs bords. */
    private static function trimEdges(string $png): string
    {
        if (! function_exists('imagecreatefromstring') || ! ($img = @imagecreatefromstring($png))) {
            return $png;
        }

        $w = imagesx($img);
        $h = imagesy($img);
        $line = fn (int $fixed, bool $column) => (function () use ($img, $fixed, $column, $w, $h) {
            $len = $column ? $h : $w;
            $dark = 0;
            for ($i = 0; $i < $len; $i++) {
                $c = imagecolorat($img, $column ? $fixed : $i, $column ? $i : $fixed);
                $dark += (($c >> 16 & 255) < 235 || ($c >> 8 & 255) < 235 || ($c & 255) < 235) ? 1 : 0;
            }

            return $dark >= $len * 0.9;
        })();

        $cropW = $w - ($line($w - 1, true) ? 1 : 0) - ($line(0, true) ? 1 : 0);
        $cropH = $h - ($line($h - 1, false) ? 1 : 0) - ($line(0, false) ? 1 : 0);
        $x = $line(0, true) ? 1 : 0;
        $y = $line(0, false) ? 1 : 0;

        if ($cropW === $w && $cropH === $h) {
            return $png;
        }

        $out = imagecrop($img, ['x' => $x, 'y' => $y, 'width' => $cropW, 'height' => $cropH]);
        if (! $out) {
            return $png;
        }

        imagesavealpha($out, true);
        ob_start();
        imagepng($out);

        return (string) ob_get_clean();
    }

    public static function render(LeaveRequest $leave): string
    {
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('defaultFont', 'Helvetica');

        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('leaves.document', ['leave' => $leave->loadMissing('user')])->render());
        $pdf->setPaper('A4');
        $pdf->render();

        return $pdf->output();
    }

    /** La fiche d'autorisation d'absence d'un départ approuvé : deux exemplaires sur une page A4. */
    public static function renderAuthorization(\App\Models\Departure $departure): string
    {
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('defaultFont', 'Helvetica');

        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('departures.authorization', [
            'departure' => $departure->loadMissing(['user', 'service', 'section', 'validator']),
            'header' => self::header((string) config('leave.absence_header')) ?? self::header(),
            'sig' => $departure->authorizationSignature(),
        ])->render());
        $pdf->setPaper('A4');
        $pdf->render();

        return $pdf->output();
    }
}
