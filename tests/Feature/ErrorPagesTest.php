<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_common_errors_show_the_application_pages(): void
    {
        $this->seed(DemoSeeder::class);
        $this->get('/page-inexistante')->assertNotFound()->assertSee('Page introuvable')->assertSee('Retour à l\'accueil', false);

        $this->actingAs(User::where('username', 'ali')->firstOrFail());
        $this->get(route('admin.overview'))->assertForbidden()->assertSee('Accès refusé');
        $this->get('/deconnexion')->assertStatus(405)->assertSee('Action impossible');

        $departure = User::where('username', 'ali')->first()->openDeparture()->first();
        $this->post(route('departures.cancel', $departure))->assertStatus(409)->assertSee('Seule une demande en attente peut être annulée.');
    }

    public function test_usual_addresses_are_redirected(): void
    {
        $this->get('/login')->assertRedirect('/connexion');
        $this->get('/dashboard')->assertRedirect('/');
    }

    public function test_technical_errors_reveal_nothing(): void
    {
        config(['app.debug' => false]);

        foreach ([419 => 'Session expirée', 429 => 'Trop de demandes', 500 => 'Un problème est survenu', 502 => 'Un problème est survenu', 503 => 'Maintenance en cours', 418 => 'Demande impossible'] as $code => $heading) {
            Route::get("/essai-{$code}", fn () => abort($code, 'detail interne'));
            $this->get("/essai-{$code}")->assertStatus($code)->assertSee($heading)->assertDontSee('detail interne');
        }

        Route::get('/essai-panne', fn () => throw new \RuntimeException('mot de passe de la base'));
        $this->get('/essai-panne')->assertStatus(500)->assertSee('Un problème est survenu')->assertDontSee('mot de passe de la base');
    }
}
