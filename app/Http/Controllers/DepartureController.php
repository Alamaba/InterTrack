<?php

namespace App\Http\Controllers;

use App\Enums\DepartureStatus;
use App\Enums\DepartureType;
use App\Enums\Role;
use App\Models\Departure;
use App\Models\Section;
use App\Models\Service;
use App\Models\User;
use App\Support\Alerts;
use App\Support\WorkCalendar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DepartureController extends Controller
{
    public function index(Request $request)
    {
        Alerts::maintain();
        $me = $request->user();

        $filters = $request->validate([
            'type' => ['nullable', Rule::enum(DepartureType::class)],
            'status' => ['nullable', Rule::enum(DepartureStatus::class)],
            'service' => ['nullable', 'integer', Rule::in($me->visibleServiceIds())],
            'section' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $departures = Departure::visibleTo($me)
            ->with(['user', 'service', 'section', 'validator', 'closer'])
            ->when($filters['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['service'] ?? null, fn ($q, $v) => $q->where('service_id', $v))
            ->when($filters['section'] ?? null, fn ($q, $v) => $q->where('section_id', $v))
            // La recherche porte sur le nom uniquement : chercher dans les motifs les divulguerait.
            ->when($filters['q'] ?? null, fn ($q, $v) => $q->whereHas('user', fn ($u) => $u->where('name', 'like', "%{$v}%")))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->latest()->latest('id')
            ->paginate(15)->withQueryString();

        return view('departures.index', [
            'departures' => $departures,
            'filters' => $filters,
            'services' => $me->role === Role::ChefDepartement ? Service::whereIn('id', $me->visibleServiceIds())->orderBy('name')->get() : collect(),
            // Chef de département : les sections n'apparaissent qu'une fois le service choisi.
            'sections' => $me->role === Role::ChefDepartement && empty($filters['service'])
                ? collect()
                : Section::whereIn('service_id', $filters['service'] ?? null ? [$filters['service']] : $me->visibleServiceIds())->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request)
    {
        Alerts::maintain();

        if (! WorkCalendar::get()->isOpen()) {
            return redirect()->route('dashboard')->with('error', self::closedMessage());
        }

        if ($request->user()->openDeparture()->exists()) {
            return redirect()->route('dashboard')->with('error', 'Vous avez déjà un départ ouvert.');
        }

        return view('departures.create');
    }

    public function store(Request $request)
    {
        Alerts::maintain();
        $calendar = WorkCalendar::get();

        if (! $calendar->isOpen()) {
            return redirect()->route('dashboard')->with('error', self::closedMessage());
        }

        $closes = $calendar->day(now())[1];

        $data = $request->validate([
            'type' => ['required', Rule::enum(DepartureType::class)],
            'destination' => ['nullable', 'required_if:type,professionnel', 'string', 'max:150'],
            'reason' => ['required', 'string', 'max:500'],
            'expected_return_at' => ['required', 'date', 'after:now', 'before_or_equal:'.$closes->format('Y-m-d H:i:s')],
        ], [
            'destination.required_if' => 'Le lieu est obligatoire pour une intervention professionnelle.',
            'expected_return_at.before_or_equal' => 'Le retour doit avoir lieu aujourd\'hui, au plus tard à '.$closes->format('H:i').'.',
        ]);

        $personal = $data['type'] === DepartureType::Personnel->value;

        $created = DB::transaction(function () use ($request, $data, $personal) {
            // Verrou sur l'utilisateur : un double clic ne doit pas créer deux départs.
            $me = User::lockForUpdate()->findOrFail($request->user()->id);

            if ($me->openDeparture()->exists()) {
                return false;
            }

            $departure = $me->departures()->create($data + [
                'service_id' => $me->service_id,
                'section_id' => $me->section_id,
                'status' => $personal ? DepartureStatus::EnAttente : DepartureStatus::EnCours,
                'departed_at' => $personal ? null : now(),
            ]);

            if ($personal) {
                Alerts::toChiefs($departure, 'Nouvelle demande personnelle', "{$me->name} attend votre validation.");
            } else {
                $back = $departure->expected_return_at->format('H:i');
                Alerts::toChiefs($departure, 'Départ en intervention', "{$me->name} est parti(e) : {$departure->destination}, retour prévu à {$back}.", 'dashboard');
            }

            return true;
        });

        if (! $created) {
            return redirect()->route('dashboard')->with('error', 'Vous avez déjà un départ ouvert.');
        }

        return redirect()->route('dashboard')->with('success', $personal
            ? 'Demande envoyée. Attendez la validation de votre chef avant de partir.'
            : 'Départ signalé. Bonne intervention !');
    }

    public function comeBack(Request $request, Departure $departure)
    {
        abort_unless($departure->user_id === $request->user()->id, 403);
        abort_unless($departure->status === DepartureStatus::EnCours, 409, 'Ce départ n\'est pas en cours.');

        // Un clic juste après la fermeture ne compte pas au-delà de la journée.
        $departure->update(['status' => DepartureStatus::Termine, 'returned_at' => now()->min($departure->closingTime()), 'extension_requested' => null]);
        Alerts::returned($departure);

        return redirect()->route('dashboard')->with('success', 'Retour enregistré. Bon retour !')->with('fx', 'return');
    }

    private static function closedMessage(): string
    {
        $next = WorkCalendar::get()->nextOpening();

        return 'Hors des heures de travail.'.($next ? ' Reprise '.$next->translatedFormat('l j F \à H:i').'.' : '');
    }

    public function cancel(Request $request, Departure $departure)
    {
        abort_unless($departure->user_id === $request->user()->id, 403);
        abort_unless($departure->status === DepartureStatus::EnAttente, 409, 'Seule une demande en attente peut être annulée.');

        $departure->update(['status' => DepartureStatus::Annule]);

        return redirect()->route('dashboard')->with('success', 'Demande annulée.');
    }
}
