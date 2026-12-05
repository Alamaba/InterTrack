<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Models\WorkPeriod;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ScheduleController extends Controller
{
    public function index()
    {
        return view('admin.schedule', [
            'periods' => WorkPeriod::orderByDesc('is_default')->orderBy('starts_on')->get(),
            'holidays' => Holiday::where('day', '>=', now()->startOfYear())->orderBy('day')->get(),
        ]);
    }

    public function store(Request $request)
    {
        WorkPeriod::create($this->validated($request, new WorkPeriod));

        return back()->with('success', 'Période ajoutée.');
    }

    public function update(Request $request, WorkPeriod $period)
    {
        $period->update($this->validated($request, $period));

        return back()->with('success', 'Horaires mis à jour.');
    }

    public function destroy(WorkPeriod $period)
    {
        abort_if($period->is_default, 403, 'L\'horaire normal ne peut pas être supprimé.');
        $period->delete();

        return back()->with('success', 'Période supprimée.');
    }

    public function storeHoliday(Request $request)
    {
        $data = $request->validate([
            'day' => ['required', 'date_format:Y-m-d'],
            'holiday_name' => ['required', 'string', 'max:80'],
        ]);

        if (Holiday::whereDate('day', $data['day'])->exists()) {
            throw ValidationException::withMessages(['day' => 'Ce jour est déjà enregistré.']);
        }

        Holiday::create(['day' => $data['day'], 'name' => $data['holiday_name']]);

        return back()->with('success', 'Jour férié ajouté.');
    }

    public function destroyHoliday(Holiday $holiday)
    {
        $holiday->delete();

        return back()->with('success', 'Jour férié retiré.');
    }

    private function validated(Request $request, WorkPeriod $period): array
    {
        $special = ! $period->is_default;
        $time = ['date_format:H:i'];

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'starts_on' => $special ? ['required', 'date_format:Y-m-d'] : ['exclude'],
            'ends_on' => $special ? ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'] : ['exclude'],
            'opens' => ['required', ...$time],
            'closes' => ['required', ...$time, 'after:opens'],
            'break_starts' => ['nullable', 'required_with:break_ends', ...$time, 'after:opens', 'before:closes'],
            'break_ends' => ['nullable', 'required_with:break_starts', ...$time, 'after:break_starts', 'before:closes'],
        ]);

        $data += ['break_starts' => null, 'break_ends' => null];

        if ($special) {
            $overlap = WorkPeriod::where('is_default', false)->whereKeyNot($period->id ?? 0)
                ->whereDate('starts_on', '<=', $data['ends_on'])->whereDate('ends_on', '>=', $data['starts_on'])->first();

            if ($overlap) {
                throw ValidationException::withMessages(['starts_on' => "Ces dates chevauchent la période « {$overlap->name} »."]);
            }
        }

        return $data;
    }
}
