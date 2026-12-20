<?php

namespace Database\Seeders;

use App\Models\Departure;
use App\Models\User;
use App\Support\WorkCalendar;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Historique fictif (85 jours avant aujourd'hui, selon les horaires de travail) pour remplir les graphiques.
 * Concerne uniquement les comptes d'exemple ; chaque motif commence par « [Exemple] ».
 * Pour le retirer : php artisan db:seed --class=HistoryCleanupSeeder
 */
class HistorySeeder extends Seeder
{
    public const MARK = '[Exemple]';

    /** Motif LIKE du préfixe : sous SQL Server, « [ » ouvre une classe de caractères et doit être protégé. */
    public static function pattern(): string
    {
        return (\Illuminate\Support\Facades\DB::getDriverName() === 'sqlsrv' ? '[[]Exemple]' : self::MARK).'%';
    }

    private const ACCOUNTS = ['chef.reseau', 'ali', 'fatouma', 'chef.support', 'idris', 'hodan'];

    public function run(): void
    {
        if (Departure::where('reason', 'like', self::pattern())->exists()) {
            $this->command?->warn('L\'historique d\'exemple est déjà présent : rien n\'a été ajouté.');

            return;
        }

        $people = User::whereIn('username', self::ACCOUNTS)->whereNotNull('section_id')->orderBy('id')->get()->values();

        if ($people->isEmpty()) {
            $this->command?->warn('Aucun compte d\'exemple trouvé. Lancez d\'abord DemoSeeder.');

            return;
        }

        mt_srand(7);

        DB::transaction(function () use ($people) {
            foreach (range(1, 85) as $ago) {
                $day = now()->subDays($ago)->startOfDay();

                // Aucun départ les jours de repos et les jours fériés.
                if (! WorkCalendar::get()->isWorkday($day)) {
                    continue;
                }

                $total = mt_rand(1, 4);
                $used = [];

                for ($n = 0; $n < $total; $n++) {
                    $person = $people[mt_rand(0, $people->count() - 1)];

                    // Au plus un départ par personne et par jour, pour éviter les chevauchements.
                    if (isset($used[$person->id])) {
                        continue;
                    }

                    $used[$person->id] = true;
                    $this->departure($person, $day);
                }
            }
        });

        $this->command?->info(Departure::where('reason', 'like', self::pattern())->count().' départs d\'exemple ajoutés.');
    }

    private function departure(User $person, $day): void
    {
        $personal = mt_rand(1, 10) > 7;
        $refused = $personal && mt_rand(1, 10) === 1;
        $calendar = WorkCalendar::get();
        $slots = $calendar->slots($day);
        $end = $calendar->day($day)[1];

        // Le matin est plus chargé que l'après-midi ; le départ a lieu dans une plage travaillée.
        [$from, $to] = $slots[count($slots) > 1 && mt_rand(1, 10) > 7 ? 1 : 0];
        $start = $from->copy()->addMinutes(mt_rand(0, max(0, (int) $from->diffInMinutes($to) - 40)));
        $expected = $calendar->addMinutes($start, [30, 60, 90, 120][mt_rand(0, 3)]);

        // Quelques oublis, clôturés à la fin de la journée.
        $forgotten = ! $refused && mt_rand(1, 25) === 1;
        $offset = mt_rand(-20, 20);
        $returned = match (true) {
            $forgotten => $end->copy(),
            $offset > 0 => $calendar->addMinutes($expected, $offset),
            default => $expected->copy()->addMinutes($offset)->max($start->copy()->addMinutes(10)),
        };

        $reasons = $personal
            ? ['Consultation médicale', 'Démarche administrative', 'Urgence familiale', 'Course personnelle']
            : ['Dépannage', 'Maintenance', 'Installation', 'Réunion extérieure', 'Livraison de matériel'];
        $places = ['Agence centrale', 'Annexe du port', 'Direction générale', 'Entrepôt', 'Antenne régionale'];

        // Validateur : le chef de service pour un chef de section, sinon le chef de section.
        $validator = $personal ? User::where('is_active', true)
            ->when($person->role->value === 'chef_section',
                fn ($q) => $q->where('role', 'chef_service')->where('service_id', $person->service_id),
                fn ($q) => $q->where('role', 'chef_section')->where('section_id', $person->section_id))
            ->value('id') : null;

        $departure = new Departure([
            'user_id' => $person->id,
            'service_id' => $person->service_id,
            'section_id' => $person->section_id,
            'type' => $personal ? 'personnel' : 'professionnel',
            'status' => $refused ? 'refuse' : 'termine',
            'destination' => $personal ? null : $places[mt_rand(0, count($places) - 1)],
            'reason' => self::MARK.' '.$reasons[mt_rand(0, count($reasons) - 1)],
            'departed_at' => $refused ? null : $start,
            'expected_return_at' => $expected,
            'returned_at' => $refused ? null : $returned,
            'return_unconfirmed' => $forgotten,
            'validated_by' => $validator,
            'validated_at' => $personal ? $start : null,
        ]);

        $departure->created_at = $start;
        $departure->updated_at = $refused ? $start : $returned;
        $departure->save();
    }
}
