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
use App\Support\Audit;
use App\Support\LeavePdf;
use App\Support\SignatureImage;
use App\Support\WorkCalendar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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

        // Jour de repos (mode essai) : pas d'heure de fermeture, la journée finit à minuit.
        $closes = $calendar->day(now())[1] ?? now()->endOfDay();

        $data = $request->validate([
            'type' => ['required', Rule::enum(DepartureType::class)],
            'destination' => ['nullable', 'required_if:type,professionnel', 'string', 'max:150'],
            'reason' => ['required', 'string', 'max:500'],
            'planned_start_at' => ['nullable', 'date', 'after_or_equal:'.now()->subMinutes(5)->format('Y-m-d H:i:s'), 'before:expected_return_at'],
            'expected_return_at' => ['nullable', 'required_if:type,personnel', 'date', 'after:now', 'before_or_equal:'.$closes->format('Y-m-d H:i:s')],
        ], [
            'destination.required_if' => 'Le lieu est obligatoire pour une intervention professionnelle.',
            'planned_start_at.after_or_equal' => 'L\'heure de départ ne peut pas être passée.',
            'planned_start_at.before' => 'Le départ doit précéder l\'heure de retour.',
            'expected_return_at.before_or_equal' => 'Le retour doit avoir lieu aujourd\'hui, au plus tard à '.$closes->format('H:i').'.',
        ]);

        $personal = $data['type'] === DepartureType::Personnel->value;
        // L'heure de départ souhaitée n'a de sens que pour une demande à valider.
        // Une sortie professionnelle n'a pas d'heure de retour : elle se clôt au « Je suis rentré(e) ».
        if (! $personal) {
            $data['planned_start_at'] = null;
            $data['expected_return_at'] = null;
        }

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
                Alerts::toChiefs($departure, 'Départ en intervention', "{$me->name} est parti(e) : {$departure->destination}.", 'dashboard');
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

    /** Fiche d'autorisation d'absence (PDF) d'un départ personnel approuvé. */
    public function authorization(Request $request, Departure $departure)
    {
        abort_unless($departure->canGetAuthorizationBy($request->user()), 403);

        return response(LeavePdf::renderAuthorization($departure), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('ouvrir') ? 'inline' : 'attachment').'; filename="'.$departure->authorizationFileName().'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Page de signature : le chef qui a approuvé place sa signature où il veut sur la fiche. */
    public function signForm(Request $request, Departure $departure)
    {
        $me = $request->user();
        abort_unless($departure->hasAuthorization() && $departure->validated_by === $me->id, 403);

        return view('departures.sign', [
            'departure' => $departure->load(['user', 'service', 'section', 'validator']),
            'header' => LeavePdf::header((string) config('leave.absence_header')) ?? LeavePdf::header(),
            'sig' => $departure->authorizationSignature(),
            'default' => $departure->defaultSignaturePosition(),
            'last' => $me->signature,
        ]);
    }

    public function sign(Request $request, Departure $departure)
    {
        $me = $request->user();
        abort_unless($departure->hasAuthorization() && $departure->validated_by === $me->id, 403);

        if ($request->boolean('remove')) {
            $departure->forceFill(['authorization_signature' => null, 'authorization_x' => null, 'authorization_y' => null, 'authorization_w' => null, 'authorization_signed_at' => null])->save();

            return redirect()->route('departures.authorization.sign', $departure)->with('success', 'Signature retirée de la fiche.');
        }

        $data = $request->validate([
            'signature' => ['nullable', 'string', 'max:400000'],
            'x' => ['required', 'numeric', 'between:0,100'],
            'y' => ['required', 'numeric', 'between:0,100'],
            'w' => ['required', 'numeric', 'between:8,60'],
        ]);

        $image = $data['signature'] ?? '' ? SignatureImage::clean($data['signature']) : $departure->authorization_signature;

        if (! $image) {
            throw ValidationException::withMessages(['signature' => 'Signez dans le cadre prévu avant de continuer.']);
        }

        $departure->forceFill([
            'authorization_signature' => $image,
            'authorization_x' => $data['x'],
            'authorization_y' => $data['y'],
            'authorization_w' => $data['w'],
            'authorization_signed_at' => now(),
        ])->save();
        Audit::log('departure', 'Fiche d\'autorisation signée');

        return $request->input('then') === 'download'
            ? redirect()->route('departures.authorization', $departure)
            : redirect()->route('departures.authorization.sign', $departure)->with('success', 'Signature enregistrée sur la fiche.');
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
        abort_unless(in_array($departure->status, [DepartureStatus::EnAttente, DepartureStatus::Approuve], true), 409, 'Seule une demande en attente peut être annulée.');

        $departure->update(['status' => DepartureStatus::Annule]);

        return redirect()->route('dashboard')->with('success', 'Demande annulée.');
    }
}
