<?php

namespace App\Http\Controllers;

use App\Enums\DepartureStatus;
use App\Enums\DepartureType;
use App\Models\Departure;
use App\Support\Alerts;
use App\Support\LeavePdf;
use App\Support\SignatureImage;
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

    /** Visualiser la demande sous forme de fiche, la signer et l'approuver sur une seule page. */
    public function review(Request $request, Departure $departure)
    {
        $me = $request->user();
        abort_unless($departure->canBeValidatedBy($me) && $departure->type === DepartureType::Personnel, 403);

        $departure->load(['user', 'service', 'section']);
        $departure->setRelation('validator', $me);

        return view('validations.review', [
            'departure' => $departure,
            'header' => LeavePdf::header((string) config('leave.absence_header')) ?? LeavePdf::header(),
            'sig' => null,
            'default' => $departure->defaultSignaturePosition(),
            'last' => $me->signature,
        ]);
    }

    public function approve(Request $request, Departure $departure)
    {
        // Avec la page de signature, la signature et sa position sont enregistrées en même temps que l'approbation.
        $signed = $request->filled('signature') ? $request->validate([
            'signature' => ['required', 'string', 'max:400000'],
            'x' => ['required', 'numeric', 'between:0,100'],
            'y' => ['required', 'numeric', 'between:0,100'],
            'w' => ['required', 'numeric', 'between:8,60'],
        ]) : null;

        // Heure de départ souhaitée pas encore arrivée : le départ ne démarre qu'à cette heure (voir Alerts::startDue).
        $later = $departure->planned_start_at && $departure->planned_start_at->isFuture();
        $changes = $later
            ? ['status' => DepartureStatus::Approuve, 'departed_at' => null]
            : ['status' => DepartureStatus::EnCours, 'departed_at' => now()];
        $image = null;

        if ($signed) {
            $image = SignatureImage::clean($signed['signature']);
            $changes += [
                'authorization_signature' => $image,
                'authorization_x' => $signed['x'],
                'authorization_y' => $signed['y'],
                'authorization_w' => $signed['w'],
                'authorization_signed_at' => now(),
            ];
        }

        $this->decide($request, $departure, $changes);


        Alerts::toOwner($departure->fresh(), 'Départ approuvé', $later ? 'Vous pouvez partir à '.$departure->planned_start_at->format('H:i').'.' : 'Vous pouvez partir.', 'ok');

        return ($signed ? redirect()->route('validations.index') : back())
            ->with('success', $signed ? 'Départ approuvé et fiche signée.' : 'Départ approuvé.')->with('fx', 'approve')
            ->with('authorization', $signed ? route('departures.authorization', $departure) : route('departures.authorization.sign', $departure))
            ->with('authorization_label', $signed ? 'Télécharger la fiche signée' : 'Signer et télécharger la fiche d\'autorisation');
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

            $fresh->forceFill($changes + ['validated_by' => $request->user()->id, 'validated_at' => now()])->save();
        });
    }
}
