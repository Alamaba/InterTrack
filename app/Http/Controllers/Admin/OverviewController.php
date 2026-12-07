<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Section;
use App\Models\Service;
use App\Models\User;

class OverviewController extends Controller
{
    public function __invoke()
    {
        return view('admin.overview', [
            'counts' => [
                'Départements' => [Department::count(), route('admin.structure.index', 'departements')],
                'Services' => [Service::where('is_cell', false)->count(), route('admin.structure.index', 'services')],
                'Sections' => [Section::count(), route('admin.structure.index', 'sections')],
                'Cellules' => [Service::where('is_cell', true)->count(), route('admin.structure.index', 'cellules')],
                'Comptes' => [User::count(), route('admin.users.index')],
            ],
            'departments' => Department::with([
                'services' => fn ($q) => $q->withCount('users')->orderBy('is_cell')->orderBy('name'),
                'services.sections' => fn ($q) => $q->withCount('users'),
            ])->orderBy('name')->get(),
            'chiefs' => User::where('is_active', true)
                ->whereIn('role', ['chef_departement', 'chef_service', 'chef_section', 'responsable'])->get(),
        ]);
    }
}
