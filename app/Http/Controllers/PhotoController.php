<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Photos de profil, stockées hors du dossier public et servies aux seuls utilisateurs autorisés. */
class PhotoController extends Controller
{
    public function show(Request $request, User $user)
    {
        $viewer = $request->user();

        abort_unless($viewer->isAdmin() || $viewer->is($user) || ($user->department_id && $viewer->department_id === $user->department_id), 403);
        abort_unless($user->photo_path && Storage::disk('local')->exists($user->photo_path), 404);

        return Storage::disk('local')->response($user->photo_path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    public function store(Request $request)
    {
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=6000,max_height=6000']]);

        $source = @imagecreatefromstring($request->file('photo')->get());

        if (! $source) {
            throw ValidationException::withMessages(['photo' => 'Cette image ne peut pas être lue.']);
        }

        // Recadrage carré et réencodage : taille réduite, métadonnées supprimées.
        $side = min(imagesx($source), imagesy($source));
        $square = imagecreatetruecolor(256, 256);
        imagefill($square, 0, 0, imagecolorallocate($square, 255, 255, 255));
        imagecopyresampled($square, $source, 0, 0, intdiv(imagesx($source) - $side, 2), intdiv(imagesy($source) - $side, 2), 256, 256, $side, $side);

        ob_start();
        imagejpeg($square, null, 86);
        $path = 'photos/'.Str::random(32).'.jpg';
        Storage::disk('local')->put($path, ob_get_clean());

        $this->forget($request->user());
        $request->user()->forceFill(['photo_path' => $path])->save();

        return back()->with('success', 'Photo mise à jour.');
    }

    public function destroy(Request $request)
    {
        $this->forget($request->user());
        $request->user()->forceFill(['photo_path' => null])->save();

        return back()->with('success', 'Photo retirée.');
    }

    private function forget(User $user): void
    {
        if ($user->photo_path) {
            Storage::disk('local')->delete($user->photo_path);
        }
    }
}
