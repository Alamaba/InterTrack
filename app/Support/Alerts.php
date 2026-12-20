<?php

namespace App\Support;

use App\Enums\DepartureStatus;
use App\Enums\Role;
use App\Models\Departure;
use App\Models\Interim;
use App\Models\LeaveRequest;
use App\Models\SessionRequest;
use App\Models\Service;
use App\Models\User;
use App\Notifications\DepartureAlert;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/** Qui prévenir, et avec quel message. Les motifs ne figurent jamais dans les alertes. */
class Alerts
{
    /** Chefs et intérimaires à prévenir pour ce départ (hors intéressé). $decision : une réponse est attendue. */
    public static function chiefs(Departure|LeaveRequest|SessionRequest $departure, bool $decision = false): Collection
    {
        $role = $departure->user->role;
        $deputies = Interim::inForce()
            ->filter(fn (Interim $i) => $i->section_id
                ? $role === Role::Agent && $i->section_id === $departure->section_id
                : $i->service_id === $departure->service_id)
            ->pluck('user')
            ->reject(fn (User $u) => $u->id === $departure->user_id);

        // Le chef de département n'est sollicité pour l'équipe d'un autre que lorsqu'il peut devoir trancher.
        $backup = $decision && (($role === Role::Agent && $departure->service->is_cell)
            || ($role === Role::ChefSection && in_array($departure->service_id, Service::uncoveredIds($departure->service->department_id), true)));

        $chiefs = User::where('is_active', true)
            ->whereKeyNot($departure->user_id)
            ->where(function ($query) use ($departure, $role, $backup) {
                $query->where(fn ($q) => $q->where('role', Role::ChefService)->where('service_id', $departure->service_id));

                // Un agent dépend de son chef de section, ou du responsable de sa cellule.
                if ($role === Role::Agent) {
                    $query->orWhere(fn ($q) => $departure->section_id
                        ? $q->where('role', Role::ChefSection)->where('section_id', $departure->section_id)
                        : $q->where('role', Role::Responsable)->where('service_id', $departure->service_id));
                }

                if ($role === Role::Responsable || $backup) {
                    $query->orWhere(fn ($q) => $q->where('role', Role::ChefDepartement)->where('department_id', $departure->service->department_id));
                }
            })->get();

        return $chiefs->concat($deputies)->unique('id')->values();
    }

    /** Une demande de congé arrive chez les chefs dont dépend l'agent. */
    public static function leaveSubmitted(LeaveRequest $leave): void
    {
        $chiefs = self::chiefs($leave, true);
        $period = 'du '.$leave->starts_on->format('d/m').' au '.$leave->ends_on->format('d/m');
        $body = "{$leave->name} : {$leave->working_days} jour".($leave->working_days > 1 ? 's' : '')." ouvrable".($leave->working_days > 1 ? 's' : '')." {$period}.";

        Notification::send($chiefs, new DepartureAlert('Demande de congé', $body, 'leaves.index', 'info'));
        Push::send($chiefs, 'Demande de congé', $body);
    }

    /** Une demande d'ouverture de session est déposée : les chefs en sont informés (aucune décision à prendre). */
    public static function sessionSubmitted(SessionRequest $request): void
    {
        $chiefs = self::chiefs($request);
        $body = "{$request->user->name} : le {$request->work_date->format('d/m')} de {$request->window()}, ".count($request->agents).' personne'.(count($request->agents) > 1 ? 's' : '').'.';

        Notification::send($chiefs, new DepartureAlert('Ouverture de session demandée', $body, 'sessions.index', 'info'));
        Push::send($chiefs, 'Ouverture de session demandée', $body);
    }

    /** Le courriel est parti : le demandeur sait que sa demande est chez l'équipe système. */
    public static function sessionSent(SessionRequest $request): void
    {
        $team = config('access.team');
        $body = "Votre demande du {$request->work_date->format('d/m')} ({$request->window()}) a été transmise à {$team}.";

        $request->user->notify(new DepartureAlert('Session transmise', $body, 'sessions.index', 'ok'));
        Push::send($request->user, 'Session transmise', $body);
    }

    public static function leaveSeen(LeaveRequest $leave, User $by): void
    {
        $leave->user->notify(new DepartureAlert('Demande de congé consultée', "{$by->name} a consulté votre demande.", 'leaves.index', 'ok'));
    }

    public static function toChiefs(Departure $departure, string $title, string $body, string $route = 'validations.index', string $tone = 'info', ?User $except = null): void
    {
        // Celui qui vient d'agir n'a pas besoin d'en être averti.
        $chiefs = self::chiefs($departure, $route === 'validations.index')->reject(fn (User $chief) => $except && $chief->is($except))->values();
        Notification::send($chiefs, new DepartureAlert($title, $body, $route, $tone));
        Push::send($chiefs, $title, $body);
    }

    public static function returned(Departure $departure, ?User $recordedBy = null): void
    {
        $time = $departure->returned_at->format('H:i');
        $body = $recordedBy
            ? "{$recordedBy->name} a noté le retour de {$departure->user->name} à {$time}."
            : "{$departure->user->name} est rentré(e) à {$time}.";

        self::toChiefs($departure, 'Retour au bureau', $body, 'dashboard', 'ok', $recordedBy);
    }

    public static function toOwner(Departure $departure, string $title, string $body, string $tone = 'info'): void
    {
        $departure->user->notify(new DepartureAlert($title, $body, 'dashboard', $tone));
        Push::send($departure->user, $title, $body);
    }

    /** Délai laissé après la fin de journée pour confirmer son retour. */
    private const GRACE_MINUTES = 30;

    /** Mise à jour des départs : clôture des oublis, puis signalement des retards. */
    public static function maintain(): void
    {
        self::closeForgotten();
        self::startDue();
        self::scanLate();
    }

    public static function closeForgotten(): void
    {
        foreach (Departure::with('user')->where('status', DepartureStatus::EnCours)->get() as $departure) {
            $end = $departure->closingTime();

            if (now() < $end->copy()->addMinutes(self::GRACE_MINUTES)) {
                continue;
            }

            $claimed = Departure::whereKey($departure->id)->where('status', DepartureStatus::EnCours)->update([
                'status' => DepartureStatus::Termine, 'returned_at' => $end,
                'return_unconfirmed' => true, 'extension_requested' => null,
            ]);

            if ($claimed) {
                $date = $end->format('d/m');
                self::toOwner($departure, 'Retour non confirmé', "Votre départ du {$date} a été clôturé à la fin de la journée.", 'late');
                self::toChiefs($departure, 'Retour non confirmé', "{$departure->user->name} n'a pas confirmé son retour le {$date}.", 'departures.index', 'late');
            }
        }

        // Un départ autorisé mais jamais commencé ne reste pas ouvert au-delà de sa journée.
        foreach (Departure::with('user')->where('status', DepartureStatus::Approuve)->get() as $departure) {
            if (now() >= $departure->closingTime() && Departure::whereKey($departure->id)->where('status', DepartureStatus::Approuve)->update(['status' => DepartureStatus::Annule])) {
                self::toOwner($departure, 'Départ expiré', 'Votre départ autorisé n\'a pas eu lieu avant la fin de la journée.', 'late');
            }
        }

        // Une demande restée sans réponse à la fin de sa journée n'a plus d'objet.
        foreach (Departure::with('user')->where('status', DepartureStatus::EnAttente)->get() as $departure) {
            if (now() < $departure->closingTime()) {
                continue;
            }

            if (Departure::whereKey($departure->id)->where('status', DepartureStatus::EnAttente)->update(['status' => DepartureStatus::Annule])) {
                self::toOwner($departure, 'Demande expirée', 'Votre demande n\'a pas été traitée avant la fin de la journée.', 'late');
            }
        }
    }

    /** Fait démarrer les départs autorisés dont l'heure de départ souhaitée est arrivée. */
    public static function startDue(): void
    {
        $due = Departure::with('user')->where('status', DepartureStatus::Approuve)->where('planned_start_at', '<=', now())->get();

        foreach ($due as $departure) {
            $claimed = Departure::whereKey($departure->id)->where('status', DepartureStatus::Approuve)
                ->update(['status' => DepartureStatus::EnCours, 'departed_at' => $departure->planned_start_at->max($departure->validated_at ?? $departure->planned_start_at)]);

            if ($claimed) {
                self::toOwner($departure, 'C\'est l\'heure', 'Votre départ autorisé commence : vous pouvez partir.', 'ok');
            }
        }
    }

    /** Signale une seule fois chaque départ dont l'heure de retour est dépassée. */
    public static function scanLate(): void
    {
        $late = Departure::with('user')->where('status', DepartureStatus::EnCours)
            ->whereNull('late_notified_at')->where('expected_return_at', '<', now())->get();

        foreach ($late as $departure) {
            // Pause, nuit ou repos : pas encore de retard.
            if (! $departure->isLate()) {
                continue;
            }

            // Mise à jour conditionnelle : deux requêtes simultanées ne doublent pas l'alerte.
            $claimed = Departure::whereKey($departure->id)->whereNull('late_notified_at')->update(['late_notified_at' => now()]);

            if (! $claimed) {
                continue;
            }

            $time = $departure->expected_return_at->format('H:i');
            self::toOwner($departure, 'Retour dépassé', "Vous deviez rentrer à {$time}. Prolongez ou signalez votre retour.", 'late');
            self::toChiefs($departure, $departure->user->name.' est en retard', "Retour prévu à {$time}.", 'dashboard', 'late');
        }
    }
}
