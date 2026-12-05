<?php

namespace Tests\Feature;

use App\Enums\DepartureStatus;
use App\Models\User;
use App\Support\Alerts;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FollowUpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setTime(15, 0));
        $this->seed(DemoSeeder::class);
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    private function titles(string $username): array
    {
        return $this->user($username)->notifications()->get()->pluck('data.title')->all();
    }

    public function test_requests_and_answers_notify_the_right_people(): void
    {
        // Le retard des données d'exemple est déjà signalé : il ne concerne pas ce test.
        \App\Models\Departure::query()->update(['late_notified_at' => now()]);

        $this->actingAs($this->user('fatouma'))->post(route('departures.store'), [
            'type' => 'personnel', 'reason' => 'Secret médical', 'expected_return_at' => now()->addHour()->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();

        $this->assertContains('Nouvelle demande personnelle', $this->titles('chef.reseau'));
        $this->assertContains('Nouvelle demande personnelle', $this->titles('chef.info'));
        $this->assertSame([], $this->titles('chef.support'));
        $this->assertSame([], $this->titles('ali'));
        $this->assertStringNotContainsString('Secret', $this->user('chef.info')->notifications()->first()->toJson());

        $departure = $this->user('fatouma')->openDeparture()->first();
        $this->actingAs($this->user('chef.reseau'))->post(route('validations.approve', $departure))->assertSessionHas('fx', 'approve');
        $this->assertContains('Départ approuvé', $this->titles('fatouma'));

        $this->actingAs($this->user('fatouma'))->getJson(route('notifications.poll'))->assertOk()->assertJsonPath('unread', 1);
        $id = $this->user('fatouma')->notifications()->first()->id;
        $this->actingAs($this->user('ali'))->post(route('notifications.open', $id))->assertNotFound();
        $this->actingAs($this->user('fatouma'))->post(route('notifications.open', $id))->assertRedirect(route('dashboard'));
        $this->get(route('notifications.index'))->assertOk()->assertSee('Départ approuvé');
    }

    public function test_professional_departures_alert_the_chiefs(): void
    {
        // Le retard des données d'exemple est déjà signalé : il ne concerne pas ce test.
        \App\Models\Departure::query()->update(['late_notified_at' => now()]);

        $payload = ['type' => 'professionnel', 'destination' => 'Mairie', 'reason' => 'Dépannage', 'expected_return_at' => now()->addHour()->format('Y-m-d\TH:i')];

        $this->actingAs($this->user('fatouma'))->post(route('departures.store'), $payload)->assertSessionHasNoErrors();

        foreach (['chef.reseau', 'chef.info'] as $chief) {
            $this->assertSame(['Départ en intervention'], $this->titles($chief));
        }

        foreach (['fatouma', 'ali', 'chef.support', 'chef.dep'] as $other) {
            $this->assertSame([], $this->titles($other));
        }

        // Le départ d'un chef de section n'alerte que le chef de service.
        $this->actingAs($this->user('chef.support'))->post(route('departures.store'), $payload)->assertSessionHasNoErrors();
        $this->assertCount(2, $this->titles('chef.info'));
        $this->assertSame([], $this->titles('chef.support'));
    }

    public function test_returns_alert_the_chiefs(): void
    {
        $departure = $this->user('ali')->openDeparture()->first();
        $this->actingAs($this->user('ali'))->post(route('departures.return', $departure))->assertRedirect();

        foreach (['chef.reseau', 'chef.info'] as $chief) {
            $this->assertSame(['Retour au bureau'], $this->titles($chief));
        }

        $this->assertSame([], $this->titles('ali'));
        $this->assertSame([], $this->titles('chef.support'));

        // Retour saisi par le chef de section : le chef de service et l'agent sont prévenus, pas son auteur.
        $other = $this->user('idris')->openDeparture()->first();
        $this->actingAs($this->user('chef.support'))->post(route('departures.mark-returned', $other), ['minutes_ago' => 0]);

        $this->assertSame([], $this->titles('chef.support'));
        $this->assertCount(2, $this->titles('chef.info'));
        $this->assertSame(['Retour enregistré par votre chef'], $this->titles('idris'));
    }

    public function test_professional_extension_is_immediate(): void
    {
        $departure = $this->user('idris')->openDeparture()->first();

        $this->actingAs($this->user('ali'))->post(route('departures.extend', $departure), ['minutes' => 30])->assertForbidden();
        $this->actingAs($this->user('idris'))->post(route('departures.extend', $departure), ['minutes' => 30])->assertSessionHasNoErrors();

        // Il était en retard : la prolongation repart de maintenant.
        $this->assertSame('15:30', $departure->fresh()->expected_return_at->format('H:i'));
        $this->assertContains('Départ prolongé', $this->titles('chef.support'));
    }

    public function test_personal_extension_needs_a_chief(): void
    {
        $departure = $this->user('hodan')->openDeparture()->first();
        $this->actingAs($this->user('chef.support'))->post(route('validations.approve', $departure));
        $before = $departure->fresh()->expected_return_at;

        $this->actingAs($this->user('hodan'))->post(route('departures.extend', $departure), ['minutes' => 60, 'extension_note' => 'Attente']);
        $this->assertTrue($departure->fresh()->expected_return_at->equalTo($before));

        $this->actingAs($this->user('chef.reseau'))->post(route('validations.extension', $departure), ['decision' => 'accept'])->assertForbidden();
        $this->actingAs($this->user('chef.support'))->get(route('validations.index'))->assertSee('Prolongation');
        $this->get('/')->assertOk()->assertSee('Accorder');
        $this->post(route('validations.extension', $departure), ['decision' => 'accept'])->assertRedirect();

        $this->assertTrue($departure->fresh()->expected_return_at->equalTo($before->copy()->addHour()));
        $this->assertNull($departure->fresh()->extension_requested);
    }

    public function test_only_the_responsible_chief_can_record_a_return(): void
    {
        $departure = $this->user('ali')->openDeparture()->first();

        foreach (['fatouma', 'chef.support', 'chef.dep'] as $name) {
            $this->actingAs($this->user($name))->post(route('departures.mark-returned', $departure), ['minutes_ago' => 0])->assertForbidden();
        }

        $this->actingAs($this->user('chef.reseau'))->get('/')->assertSee('Marquer rentré');
        // Parti il y a 50 minutes : « il y a 2 h » est ramené à l'heure du départ.
        $this->post(route('departures.mark-returned', $departure), ['minutes_ago' => 120])->assertSessionHas('fx', 'return');

        $departure->refresh();
        $this->assertSame(DepartureStatus::Termine, $departure->status);
        $this->assertTrue($departure->returned_at->equalTo($departure->departed_at));
        $this->assertSame($this->user('chef.reseau')->id, $departure->closed_by);
        $this->get(route('departures.index'))->assertSee('retour saisi par Omar Farah');
    }

    public function test_late_departures_are_notified_once(): void
    {
        Alerts::scanLate();
        Alerts::scanLate();

        $this->assertSame(['Retour dépassé'], $this->titles('idris'));
        $this->assertSame(['Idris Aden est en retard'], $this->titles('chef.support'));
        $this->assertSame([], $this->titles('ali'));
    }

    public function test_form_offers_the_last_departure_without_the_sample_mark(): void
    {
        $agent = $this->user('fatouma');
        $agent->departures()->create([
            'service_id' => $agent->service_id, 'section_id' => $agent->section_id, 'type' => 'professionnel', 'status' => 'termine',
            'destination' => 'Capitainerie', 'reason' => '[Exemple] Maintenance', 'departed_at' => now()->subDay(),
            'expected_return_at' => now()->subDay()->addHour(), 'returned_at' => now()->subDay()->addHour(),
        ]);

        $this->actingAs($agent)->get(route('departures.create'))
            ->assertSee('Refaire mon dernier départ')->assertSee('data-motive="Maintenance"', false)
            ->assertSee('data-length="60"', false)->assertSee('data-place="Capitainerie"', false);
    }

    public function test_profile_photo_is_resized_and_restricted(): void
    {
        Storage::fake('local');
        $agent = $this->user('ali');

        $this->actingAs($agent)->post(route('photos.store'), ['photo' => UploadedFile::fake()->create('note.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('photo');
        $this->post(route('photos.store'), ['photo' => UploadedFile::fake()->image('moi.png', 800, 500)])->assertSessionHasNoErrors();

        $path = $agent->fresh()->photo_path;
        $this->assertSame([256, 256], array_slice(getimagesizefromstring(Storage::disk('local')->get($path)), 0, 2));
        $this->actingAs($this->user('fatouma'))->get(route('photos.show', $agent))->assertOk();
        $this->get('/')->assertSee('/photos/'.$agent->id, false);

        $outsider = User::factory()->create();
        $this->actingAs($outsider)->get(route('photos.show', $agent))->assertForbidden();

        $this->actingAs($agent->fresh())->delete(route('photos.destroy'));
        Storage::disk('local')->assertMissing($path);
    }
}
