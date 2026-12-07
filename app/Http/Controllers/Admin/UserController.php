<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Section;
use App\Models\Service;
use App\Models\User;
use App\Support\Audit;
use App\Support\StrongPassword;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $users = User::with(['department', 'service', 'section'])
            ->when($request->string('q')->toString(), fn ($q, $v) => $q->where(
                fn ($w) => $w->where('name', 'like', "%{$v}%")->orWhere('username', 'like', "%{$v}%")
            ))
            ->when($request->string('role')->toString(), fn ($q, $v) => $q->where('role', $v))
            ->orderBy('name')->paginate(20)->withQueryString();

        return view('admin.users.index', compact('users'));
    }

    public function create()
    {
        return $this->form(new User(['role' => Role::Agent, 'is_active' => true]));
    }

    public function store(Request $request)
    {
        $user = User::create($this->validated($request, new User) + ['must_change_password' => true]);
        Audit::log('user_created', "{$user->username} ({$user->role->label()})");

        return redirect()->route('admin.users.index')->with('success', 'Compte créé.');
    }

    public function edit(User $user)
    {
        return $this->form($user);
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validated($request, $user);

        if ($user->is($request->user()) && ($data['role'] !== Role::Admin->value || ! $data['is_active'])) {
            return back()->withInput()->with('error', 'Vous ne pouvez pas retirer vos propres droits d\'administrateur.');
        }

        $user->fill($data);
        $mustClose = $user->isDirty(['role', 'service_id', 'section_id']) || ! $user->is_active;
        $reset = isset($data['password']) && ! $user->is($request->user());

        // Mot de passe attribué par l'administrateur : il devra être remplacé à la prochaine connexion.
        if ($reset) {
            $user->must_change_password = true;
        }

        $changes = array_keys(array_diff_key($user->getDirty(), ['password' => 1, 'must_change_password' => 1]));
        $user->save();

        if (isset($data['password']) || ! $user->is_active) {
            $user->revokeSessions();

            if ($user->is($request->user())) {
                $request->session()->put('session_version', (int) $user->session_version);
            }
        }

        Audit::log('user_updated', $user->username.' : '.implode(', ', array_merge($changes, isset($data['password']) ? ['mot de passe'] : []) ?: ['aucun changement']));

        if ($mustClose) {
            $user->openDeparture()->first()?->close();
        }

        return redirect()->route('admin.users.index')->with('success', 'Compte mis à jour.');
    }

    private function form(User $user)
    {
        return view('admin.users.form', [
            'user' => $user,
            'departments' => Department::orderBy('name')->get(),
            'services' => Service::with('department')->where('is_cell', false)->orderBy('name')->get(),
            'cells' => Service::with('department')->where('is_cell', true)->orderBy('name')->get(),
            'sections' => Section::with('service')->orderBy('name')->get(),
        ]);
    }

    private function validated(Request $request, User $user): array
    {
        $role = Role::tryFrom((string) $request->input('role'));
        // Un agent se rattache à une section ou à une cellule, choisie dans une seule liste.
        if ($role === Role::Agent && $request->has('unit')) {
            [$kind, $id] = array_pad(explode(':', (string) $request->input('unit'), 2), 2, null);
            $request->merge(['section_id' => $kind === 'section' ? $id : null, 'cell_id' => $kind === 'cell' ? $id : null]);
        }

        $inCell = $role === Role::Responsable || ($role === Role::Agent && $request->filled('cell_id'));
        $needsSection = $role === Role::ChefSection || ($role === Role::Agent && ! $inCell);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('users')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', Rule::enum(Role::class)],
            'department_id' => [Rule::requiredIf($role === Role::ChefDepartement), 'nullable', 'exists:departments,id'],
            'service_id' => [Rule::requiredIf($role === Role::ChefService), 'nullable', Rule::exists('services', 'id')->where('is_cell', false)],
            'cell_id' => [Rule::requiredIf($inCell), 'nullable', Rule::exists('services', 'id')->where('is_cell', true)],
            'section_id' => [Rule::requiredIf($needsSection), 'nullable', 'exists:sections,id'],
            'password' => [$user->exists ? 'nullable' : 'required', ...StrongPassword::rules($request->input('username'), $request->input('name'))],
        ]);

        $data['is_active'] = $request->boolean('is_active');

        if (empty($data['password'])) {
            unset($data['password']);
        }

        // L'affectation complète découle du niveau choisi pour le rôle.
        $affectation = ['department_id' => null, 'service_id' => null, 'section_id' => null];

        if ($inCell) {
            $cell = Service::findOrFail($data['cell_id']);
            $affectation = ['department_id' => $cell->department_id, 'service_id' => $cell->id, 'section_id' => null];
        } elseif ($needsSection) {
            $section = Section::with('service')->findOrFail($data['section_id']);
            $affectation = [
                'department_id' => $section->service->department_id,
                'service_id' => $section->service_id,
                'section_id' => $section->id,
            ];
        } elseif ($role === Role::ChefService) {
            $service = Service::findOrFail($data['service_id']);
            $affectation = ['department_id' => $service->department_id, 'service_id' => $service->id, 'section_id' => null];
        } elseif ($role === Role::ChefDepartement) {
            $affectation['department_id'] = (int) $data['department_id'];
        }

        unset($data['cell_id']);

        $this->ensureSingleChief($role, $affectation, $data['is_active'], $user);

        return array_merge($data, $affectation);
    }

    private function ensureSingleChief(Role $role, array $affectation, bool $active, User $user): void
    {
        $column = match ($role) {
            Role::ChefDepartement => 'department_id',
            Role::ChefService => 'service_id',
            Role::ChefSection => 'section_id',
            Role::Responsable => 'service_id',
            default => null,
        };

        if (! $column || ! $active) {
            return;
        }

        $other = User::where('role', $role)->where($column, $affectation[$column])
            ->where('is_active', true)->whereKeyNot($user->id ?? 0)->first();

        if ($other) {
            throw ValidationException::withMessages([
                'role' => "Ce poste est déjà occupé par {$other->name}. Désactivez ou réaffectez ce compte d'abord.",
            ]);
        }
    }
}
