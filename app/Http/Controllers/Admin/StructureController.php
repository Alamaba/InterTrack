<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Section;
use App\Models\Service;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Gestion des départements, services, sections et cellules (même formulaire : un nom et un parent). */
class StructureController extends Controller
{
    private const KINDS = [
        'departements' => [
            'model' => Department::class, 'table' => 'departments', 'title' => 'Départements', 'one' => 'département',
            'parent' => null, 'children' => ['services', 'users'],
        ],
        'services' => [
            'model' => Service::class, 'table' => 'services', 'title' => 'Services', 'one' => 'service', 'where' => ['is_cell' => false],
            'parent' => ['key' => 'department_id', 'model' => Department::class, 'relation' => 'department', 'label' => 'Département'],
            'children' => ['sections', 'users', 'departures'],
        ],
        'sections' => [
            'model' => Section::class, 'table' => 'sections', 'title' => 'Sections', 'one' => 'section',
            'parent' => ['key' => 'service_id', 'model' => Service::class, 'relation' => 'service', 'label' => 'Service', 'where' => ['is_cell' => false]],
            'children' => ['users', 'departures'],
        ],
        'cellules' => [
            'model' => Service::class, 'table' => 'services', 'title' => 'Cellules', 'one' => 'cellule', 'where' => ['is_cell' => true],
            'parent' => ['key' => 'department_id', 'model' => Department::class, 'relation' => 'department', 'label' => 'Département'],
            'children' => ['users', 'departures'],
        ],
    ];

    public function index(string $kind)
    {
        $config = self::KINDS[$kind];

        $items = $this->query($config)
            ->when($config['parent'], fn ($q, $p) => $q->with($p['relation']))
            // Les cellules sont comptées à part des services d'un département.
            ->withCount($kind === 'departements'
                ? ['services' => fn ($q) => $q->where('is_cell', false), 'services as cells_count' => fn ($q) => $q->where('is_cell', true), 'users']
                : $config['children'])
            ->orderBy('name')->get();

        $parents = $this->parents($config);

        return view('admin.structure', compact('kind', 'config', 'items', 'parents'));
    }

    public function store(Request $request, string $kind)
    {
        $config = self::KINDS[$kind];
        $item = $config['model']::create($this->validated($request, $config) + ($config['where'] ?? []));
        Audit::log('structure', "Ajout : {$config['one']} « {$item->name} »");

        return back()->with('success', "« {$item->name} » a été ".(in_array($config['one'], ['section', 'cellule'], true) ? 'créée.' : 'créé.'));
    }

    public function edit(string $kind, int $id)
    {
        $config = self::KINDS[$kind];
        $item = $this->query($config)->findOrFail($id);
        $parents = $this->parents($config);

        return view('admin.structure-edit', compact('kind', 'config', 'item', 'parents'));
    }

    public function update(Request $request, string $kind, int $id)
    {
        $config = self::KINDS[$kind];
        $item = $this->query($config)->findOrFail($id);
        $data = $this->validated($request, $config, $item->id);

        // Déplacer un élément occupé désynchroniserait les affectations et l'historique.
        if ($config['parent']) {
            $key = $config['parent']['key'];

            if ((int) $data[$key] !== (int) $item->{$key} && $this->isUsed($item, $config)) {
                return back()->withInput()->with('error', 'Impossible de changer le rattachement : cet élément contient déjà des données.');
            }
        }

        $item->update($data);
        Audit::log('structure', "Modification : {$config['one']} « {$item->name} »");

        return redirect()->route('admin.structure.index', $kind)->with('success', 'Modification enregistrée.');
    }

    public function destroy(string $kind, int $id)
    {
        $config = self::KINDS[$kind];
        $item = $this->query($config)->findOrFail($id);

        if ($this->isUsed($item, $config)) {
            return back()->with('error', 'Suppression impossible : des éléments, comptes ou départs y sont rattachés.');
        }

        $item->delete();
        Audit::log('structure', "Suppression : {$config['one']} « {$item->name} »");

        return back()->with('success', 'Élément supprimé.');
    }

    private function isUsed($item, array $config): bool
    {
        return collect($config['children'])->contains(fn (string $relation) => $item->{$relation}()->exists());
    }

    private function validated(Request $request, array $config, ?int $ignore = null): array
    {
        $unique = Rule::unique($config['table'], 'name')->ignore($ignore);
        $rules = [];

        if ($parent = $config['parent']) {
            $unique->where($parent['key'], (int) $request->input($parent['key']));
            $exists = Rule::exists((new $parent['model'])->getTable(), 'id');

            foreach ($parent['where'] ?? [] as $column => $value) {
                $exists->where($column, $value);
            }

            $rules[$parent['key']] = ['required', $exists];
        }

        $rules['name'] = ['required', 'string', 'max:120', $unique];

        return $request->validate($rules);
    }

    /** Services et cellules partagent la même table : chaque écran n'agit que sur les siens. */
    private function query(array $config)
    {
        return $config['model']::query()->where($config['where'] ?? []);
    }

    private function parents(array $config)
    {
        return $config['parent']
            ? $config['parent']['model']::where($config['parent']['where'] ?? [])->orderBy('name')->get()
            : collect();
    }
}
