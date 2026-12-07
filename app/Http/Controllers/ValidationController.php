<?php

namespace App\Http\Controllers;

use App\Enums\DepartureStatus;
use App\Models\Departure;
use App\Support\Alerts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ValidationController extends Controller
{
    public function index(Request $request)
    {
        $me = $request->user();
        abort_unless($me->canValidate(), 403);

        return view('validations', [
            'pending' => Departure::pendingFor($me)->with(['user', 'service', 'section'])->oldest()->get(),
            'recent' => Departure::where('validated_by', $me->id)->with(['user', 'service'])
                ->latest('validated_at')->limit(8)->get(),
        ]);
    }

    public function approve(Request $request, Departure $departure)
    {
        $this->decide($request, $departure, [
            'status' => DepartureStatus::EnCours,
            'departed_at' => now(),
        ]);

        Alerts::toOwner($departure->fresh(), 'Départ approuvé', 'Vous pouvez partir.', 'ok');

        return back()->with('success', 'Départ approuvé.')->with('fx', 'approve');
    }

    public function refuse(Request $request, Departure $departure)
    {
        $data = $request->validate(['refusal_reason' => ['nullable', 'string', 'max:200']]);

        $this->decide($request, $departure, [
            'status' => DepartureStatus::Refuse,
            'refusal_reason' => $data['refusal_reason'] ?? null,
        ]);

        Alerts::toOwner($departure->fresh(), 'Demande refusée', $data['refusal_reason'] ?? 'Voyez votre chef pour plus de détails.', 'late');

        return back()->with('success', 'Demande refusée.');
    }

    private function decide(Request $request, Departure $departure, array $changes): void
    {
        DB::transaction(function () use ($request, $departure, $changes) {
            $fresh = Departure::lockForUpdate()->findOrFail($departure->id);
            abort_unless($fresh->canBeValidatedBy($request->user()), 403);

            $fresh->update($changes + ['validated_by' => $request->user()->id, 'validated_at' => now()]);
        });
    }
}
