<?php

namespace App\Http\Controllers;

use App\Support\Push;
use Closure;
use Illuminate\Http\Request;

/** Abonnement des appareils aux notifications push. */
class PushController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:500', function (string $attribute, mixed $value, Closure $fail) {
                if (! Push::allowedEndpoint((string) $value)) {
                    $fail('Service de notification non reconnu.');
                }
            }],
            'keys.p256dh' => ['required', 'string', 'max:200'],
            'keys.auth' => ['required', 'string', 'max:100'],
        ]);

        $request->user()->updatePushSubscription($data['endpoint'], $data['keys']['p256dh'], $data['keys']['auth'], 'aes128gcm');

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request)
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:500']]);
        $request->user()->deletePushSubscription($data['endpoint']);

        return response()->json(['ok' => true]);
    }

    public function test(Request $request)
    {
        abort_unless($request->user()->pushSubscriptions()->exists(), 409, 'Aucun appareil abonné.');
        Push::send($request->user(), 'Test réussi', 'Les notifications arrivent sur cet appareil.');

        return response()->json(['ok' => true]);
    }
}
