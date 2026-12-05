<?php

namespace App\Http\Controllers;

use App\Enums\DepartureStatus;
use App\Enums\DepartureType;
use App\Models\Departure;
use App\Support\Alerts;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Vie d'un départ en cours : prolongation et retour saisi par un chef. */
class FollowUpController extends Controller
{
    private const EXTENSIONS = [30, 60, 120];

    public function extend(Request $request, Departure $departure)
    {
        $data = $request->validate([
            'minutes' => ['required', 'integer', Rule::in(self::EXTENSIONS)],
            'extension_note' => ['nullable', 'string', 'max:150'],
        ]);

        $personal = $this->locked($departure, function (Departure $fresh) use ($request, $data) {
            abort_unless($fresh->user_id === $request->user()->id, 403);
            abort_unless($fresh->status === DepartureStatus::EnCours, 409, 'Ce départ n\'est pas en cours.');

            abort_unless($fresh->canBeExtended(), 409, 'Le retour est déjà prévu à la fin de la journée.');

            $fresh->extension_note = $data['extension_note'] ?? null;
            $duration = Departure::duration((int) $data['minutes']);

            // Un départ personnel ne se prolonge pas sans l'accord d'un chef.
            if ($fresh->type === DepartureType::Personnel) {
                $fresh->extension_requested = (int) $data['minutes'];
                $fresh->save();
                Alerts::toChiefs($fresh, 'Prolongation à valider', "{$fresh->user->name} demande {$duration} de plus.");

                return true;
            }

            $fresh->extendBy((int) $data['minutes']);
            Alerts::toChiefs($fresh, 'Départ prolongé', "{$fresh->user->name} prolonge de {$duration}, retour à {$fresh->expected_return_at->format('H:i')}.", 'dashboard');

            return false;
        });

        return redirect()->route('dashboard')->with('success', $personal ? 'Demande de prolongation envoyée.' : 'Retour repoussé.');
    }

    public function decide(Request $request, Departure $departure)
    {
        $accept = $request->validate(['decision' => ['required', 'in:accept,refuse']])['decision'] === 'accept';

        $this->locked($departure, function (Departure $fresh) use ($request, $accept) {
            abort_unless($fresh->canDecideExtension($request->user()), 403);

            if ($accept) {
                $fresh->extendBy($fresh->extension_requested);
                Alerts::toOwner($fresh, 'Prolongation accordée', "Nouveau retour prévu à {$fresh->expected_return_at->format('H:i')}.", 'ok');
            } else {
                $fresh->update(['extension_requested' => null]);
                Alerts::toOwner($fresh, 'Prolongation refusée', "Le retour reste prévu à {$fresh->expected_return_at->format('H:i')}.", 'late');
            }
        });

        return back()->with('success', $accept ? 'Prolongation accordée.' : 'Prolongation refusée.')->with('fx', $accept ? 'approve' : null);
    }

    public function markReturned(Request $request, Departure $departure)
    {
        $ago = (int) $request->validate(['minutes_ago' => ['required', 'integer', Rule::in([0, 15, 30, 60, 120])]])['minutes_ago'];

        $this->locked($departure, function (Departure $fresh) use ($request, $ago) {
            abort_unless($fresh->isManagedBy($request->user()), 403);
            abort_unless($fresh->status === DepartureStatus::EnCours, 409, 'Ce départ n\'est pas en cours.');

            // L'heure saisie ne peut pas précéder le départ.
            $returned = now()->subMinutes($ago)->min($fresh->closingTime())->max($fresh->departed_at);

            $fresh->update([
                'status' => DepartureStatus::Termine, 'returned_at' => $returned,
                'closed_by' => $request->user()->id, 'extension_requested' => null,
            ]);

            Alerts::returned($fresh, $request->user());
            Alerts::toOwner($fresh, 'Retour enregistré par votre chef', "{$request->user()->name} a noté votre retour à {$returned->format('H:i')}.");
        });

        return back()->with('success', 'Retour de '.$departure->user->name.' enregistré.')->with('fx', 'return');
    }

    /** Heure réelle d'un retour clôturé automatiquement. */
    public function correct(Request $request, Departure $departure)
    {
        $time = $request->validate(['time' => ['required', 'date_format:H:i']])['time'];

        $this->locked($departure, function (Departure $fresh) use ($request, $time) {
            abort_unless($fresh->isManagedBy($request->user()), 403);
            abort_unless($fresh->return_unconfirmed, 409, 'Ce retour n\'a pas à être corrigé.');

            $returned = $fresh->departed_at->copy()->setTimeFromTimeString($time);

            if ($returned < $fresh->departed_at || $returned > $fresh->closingTime()) {
                throw ValidationException::withMessages(['time' => 'L\'heure doit être comprise entre '.$fresh->departed_at->format('H:i').' et '.$fresh->closingTime()->format('H:i').'.']);
            }

            $fresh->update(['returned_at' => $returned, 'return_unconfirmed' => false, 'closed_by' => $request->user()->id]);
            Alerts::toOwner($fresh, 'Retour corrigé', "{$request->user()->name} a noté votre retour à {$time}.");
        });

        return back()->with('success', 'Heure de retour enregistrée.');
    }

    private function locked(Departure $departure, Closure $action): mixed
    {
        return DB::transaction(fn () => $action(Departure::lockForUpdate()->findOrFail($departure->id)));
    }
}
