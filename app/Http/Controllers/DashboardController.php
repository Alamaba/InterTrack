<?php

namespace App\Http\Controllers;

use App\Enums\DepartureStatus;
use App\Enums\Role;
use App\Models\Departure;
use App\Models\Service;
use App\Models\User;
use App\Support\Alerts;
use App\Support\WorkCalendar;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $me = $request->user();

        if ($me->isAdmin()) {
            return redirect()->route('admin.overview');
        }

        Alerts::maintain();
        $serviceIds = $me->visibleServiceIds();

        $members = User::with(['section', 'openDeparture.service', 'openDeparture.user'])
            ->whereIn('service_id', $serviceIds)
            ->whereIn('role', [Role::ChefSection, Role::Responsable, Role::Agent])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        // Une demande en attente ne compte pas comme une absence.
        $out = $members->filter(fn (User $u) => $u->openDeparture?->status === DepartureStatus::EnCours)
            ->sortBy(fn (User $u) => $u->openDeparture->expected_return_at?->timestamp ?? PHP_INT_MAX)
            ->values();

        $services = Service::with(['department', 'sections' => fn ($q) => $q->orderBy('name')])
            ->whereIn('id', $serviceIds)->orderBy('is_cell')->orderBy('name')->get();

        return view('dashboard', [
            'me' => $me,
            'calendar' => WorkCalendar::get(),
            'interim' => $me->interim(),
            'deputies' => \App\Models\Interim::inForce()->pluck('user_id')->all(),
            'mine' => $me->role->canDeclare() ? $me->openDeparture()->first() : null,
            'members' => $members,
            'out' => $out,
            'services' => $services,
            'pendingCount' => Departure::pendingFor($me)->count(),
            'requests' => Departure::pendingFor($me)->with(['user', 'section'])->oldest()->limit(3)->get(),
            'late' => $out->filter(fn (User $u) => $u->openDeparture->isLate())->count(),
        ]);
    }
}
