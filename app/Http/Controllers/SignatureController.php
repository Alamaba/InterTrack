<?php

namespace App\Http\Controllers;

use App\Support\SignatureImage;
use Illuminate\Http\Request;

/** La signature enregistrée dans le profil : importée (PNG, JPG) ou dessinée une fois pour toutes. */
class SignatureController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'image' => ['nullable', 'file', 'mimes:png,jpg,jpeg', 'max:2048'],
            'drawing' => ['nullable', 'string', 'max:400000'],
        ]);

        if ($request->hasFile('image')) {
            $signature = SignatureImage::fromUpload($request->file('image')->get());
        } elseif ($request->filled('drawing')) {
            $signature = SignatureImage::clean($request->input('drawing'), 'drawing');
        } else {
            return back()->withErrors(['image' => 'Importez une image ou dessinez votre signature.']);
        }

        $request->user()->forceFill(['signature' => $signature])->save();

        return back()->with('success', 'Signature enregistrée : elle sera proposée pour signer vos fiches.');
    }

    public function destroy(Request $request)
    {
        $request->user()->forceFill(['signature' => null])->save();

        return back()->with('success', 'Signature supprimée.');
    }
}
