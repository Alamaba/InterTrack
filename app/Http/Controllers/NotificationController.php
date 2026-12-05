<?php

namespace App\Http\Controllers;

use App\Support\Alerts;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        Alerts::maintain();

        return view('notifications', ['items' => $request->user()->notifications()->limit(50)->get()]);
    }

    public function poll(Request $request)
    {
        Alerts::maintain();
        $unread = $request->user()->unreadNotifications();

        return response()->json([
            'unread' => (clone $unread)->count(),
            'items' => $unread->limit(10)->get()->map(fn ($n) => [
                'id' => $n->id, 'title' => $n->data['title'], 'body' => $n->data['body'], 'tone' => $n->data['tone'],
            ]),
        ]);
    }

    public function open(Request $request, string $id)
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();
        $route = $notification->data['route'];

        // Le rôle a pu changer depuis l'envoi : on évite une page interdite.
        if ($route === 'validations.index' && ! $request->user()->role->canValidate()) {
            $route = 'dashboard';
        }

        return redirect()->route($route);
    }

    public function readAll(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('success', 'Notifications marquées comme lues.');
    }
}
