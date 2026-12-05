<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Données d'exemple pour essayer l'application. Mot de passe des comptes d'exemple : demo12345 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DatabaseSeeder::class);
        // Données d'essai uniquement ; à la connexion, ces mots de passe faibles devront être remplacés.
        User::where('username', 'admin')->update(['must_change_password' => false]);

        $department = Department::firstOrCreate(['name' => 'Département Technique']);
        $this->user('chef.dep', 'Hassan Ali', Role::ChefDepartement, ['department_id' => $department->id]);

        $it = $department->services()->firstOrCreate(['name' => 'Service Informatique']);
        $this->user('chef.info', 'Amina Youssouf', Role::ChefService, ['department_id' => $department->id, 'service_id' => $it->id]);

        $teams = [
            'Section Réseaux' => [['chef.reseau', 'Omar Farah'], ['ali', 'Ali Moussa'], ['fatouma', 'Fatouma Ahmed']],
            'Section Support' => [['chef.support', 'Sagal Ibrahim'], ['idris', 'Idris Aden'], ['hodan', 'Hodan Said']],
        ];

        $people = [];

        foreach ($teams as $name => $members) {
            $section = $it->sections()->firstOrCreate(['name' => $name]);

            foreach ($members as $i => [$username, $fullName]) {
                $people[$username] = $this->user($username, $fullName, $i === 0 ? Role::ChefSection : Role::Agent, [
                    'department_id' => $department->id, 'service_id' => $it->id, 'section_id' => $section->id,
                ]);
            }
        }

        $this->departure($people['ali'], 'professionnel', 'en_cours', 'Agence centrale', 'Panne du commutateur principal', now()->subMinutes(50), now()->addHour());
        $this->departure($people['idris'], 'professionnel', 'en_cours', 'Annexe du port', 'Installation de postes', now()->subHours(3), now()->subMinutes(20));
        $this->departure($people['hodan'], 'personnel', 'en_attente', null, 'Rendez-vous médical', null, now()->addMinutes(45));
    }

    private function user(string $username, string $name, Role $role, array $affectation): User
    {
        return User::firstOrCreate(['username' => $username], $affectation + [
            'name' => $name, 'role' => $role, 'password' => 'demo12345',
        ]);
    }

    private function departure(User $user, string $type, string $status, ?string $destination, string $reason, $from, $until): void
    {
        if ($user->departures()->exists()) {
            return;
        }

        $user->departures()->create([
            'service_id' => $user->service_id, 'section_id' => $user->section_id,
            'type' => $type, 'status' => $status, 'destination' => $destination, 'reason' => $reason,
            'departed_at' => $from, 'expected_return_at' => $until,
        ]);
    }
}
