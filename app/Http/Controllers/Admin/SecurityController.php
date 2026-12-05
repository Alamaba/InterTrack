<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\DepartureAlert;
use App\Support\Audit;
use App\Support\Push;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SecurityController extends Controller
{
    public function journal(Request $request)
    {
        $filters = $request->validate([
            'action' => ['nullable', Rule::in(array_keys(Audit::ACTIONS))],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $entries = AuditLog::query()
            ->when($filters['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
            ->when($filters['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('actor', 'like', "%{$v}%")->orWhere('details', 'like', "%{$v}%")))
            ->latest('created_at')->latest('id')->paginate(30)->withQueryString();

        return view('admin.journal', compact('entries', 'filters'));
    }

    /** L'utilisateur a changé ou perdu son téléphone : il pourra configurer à nouveau son application. */
    public function resetMfa(Request $request, User $user)
    {
        abort_if($user->is($request->user()), 403, 'Utilisez votre profil pour votre propre compte.');
        abort_unless($user->hasMfa(), 409, 'La double authentification n\'est pas active sur ce compte.');

        $user->disableMfa();
        $user->revokeSessions();
        Audit::log('mfa_reset', "Compte {$user->username}");

        $title = 'Double authentification réinitialisée';
        $body = 'Reconfigurez votre application depuis votre profil.';
        $user->notify(new DepartureAlert($title, $body, 'profile.edit', 'info'));
        Push::send($user, $title, $body);

        return back()->with('success', "Double authentification réinitialisée pour {$user->name}.");
    }
}
