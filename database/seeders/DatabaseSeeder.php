<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Crée uniquement le compte administrateur. */
    public function run(): void
    {
        User::firstOrCreate(['username' => 'admin'], [
            'name' => 'Administrateur',
            'role' => Role::Admin,
            'password' => 'admin12345',
            'must_change_password' => true,
        ]);
    }
}
