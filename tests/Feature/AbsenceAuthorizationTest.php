<?php

namespace Tests\Feature;

use App\Enums\DepartureStatus;
use App\Enums\DepartureType;
use App\Models\Departure;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AbsenceAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    private function pending(string $username = 'fatouma'): Departure
    {
        $user = $this->user($username);

        return Departure::create([
            'user_id' => $user->id, 'service_id' => $user->service_id, 'section_id' => $user->section_id,
            'type' => DepartureType::Personnel, 'status' => DepartureStatus::EnAttente,
            'reason' => 'Rendez-vous médical', 'expected_return_at' => now()->addHour(),
        ]);
    }

    public function test_a_personal_request_can_ask_for_a_later_start(): void
    {
        $this->travelTo(now()->setTime(9, 0));
        $agent = $this->user('fatouma');

        $this->actingAs($agent)->post(route('departures.store'), [
            'type' => 'personnel', 'reason' => 'Rendez-vous', 'planned_start_at' => now()->setTime(10, 0)->format('Y-m-d\TH:i'),
            'expected_return_at' => now()->setTime(12, 0)->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();
        $departure = $agent->openDeparture()->firstOrFail();
        $this->assertSame('10:00', $departure->planned_start_at->format('H:i'));

        $this->actingAs($this->user('chef.reseau'))->get(route('validations.index'))->assertSee('Départ à');

        // Un départ après le retour est refusé.
        $this->actingAs($this->user('hodan'))->post(route('departures.store'), [
            'type' => 'personnel', 'reason' => 'Autre', 'planned_start_at' => now()->setTime(13, 0)->format('Y-m-d\TH:i'),
            'expected_return_at' => now()->setTime(12, 0)->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('planned_start_at');
    }

    public function test_an_approved_departure_starts_only_at_the_planned_time(): void
    {
        $this->travelTo(now()->setTime(9, 0));
        $departure = $this->pending();
        $departure->update(['planned_start_at' => now()->setTime(10, 0), 'expected_return_at' => now()->setTime(12, 0)]);

        $this->actingAs($this->user('chef.reseau'))->post(route('validations.approve', $departure));
        $departure->refresh();
        $this->assertSame(DepartureStatus::Approuve, $departure->status);
        $this->assertNull($departure->departed_at);
        $this->assertTrue($departure->hasAuthorization());

        // Le chef ne voit pas encore ce collègue dehors.
        \App\Support\Alerts::startDue();
        $this->assertSame(DepartureStatus::Approuve, $departure->fresh()->status);

        $this->actingAs($this->user('fatouma'))->get(route('dashboard'))->assertSee('Départ autorisé à 10:00');

        $this->travelTo(now()->setTime(10, 1));
        \App\Support\Alerts::startDue();
        $departure->refresh();
        $this->assertSame(DepartureStatus::EnCours, $departure->status);
        $this->assertSame('10:00', $departure->departed_at->format('H:i'));
    }

    public function test_a_professional_departure_has_no_return_time_until_the_agent_is_back(): void
    {
        $this->travelTo(now()->setTime(9, 0));
        $agent = $this->user('fatouma');

        $this->actingAs($agent)->post(route('departures.store'), ['type' => 'professionnel', 'destination' => 'Mairie', 'reason' => 'Dépannage'])
            ->assertSessionHasNoErrors();
        $departure = $agent->openDeparture()->firstOrFail();
        $this->assertNull($departure->expected_return_at);
        $this->assertSame(DepartureStatus::EnCours, $departure->status);

        $this->get(route('dashboard'))->assertOk()->assertSee('Je suis rentré');
        $this->actingAs($this->user('chef.reseau'))->get(route('dashboard'))->assertOk();
        $this->travelTo(now()->setTime(13, 0));
        \App\Support\Alerts::maintain();
        $this->assertFalse($departure->fresh()->isLate());

        $this->actingAs($agent)->post(route('departures.return', $departure))->assertRedirect();
        $this->assertSame(DepartureStatus::Termine, $departure->fresh()->status);

        // Une demande personnelle garde l'heure de retour obligatoire.
        $this->post(route('departures.store'), ['type' => 'personnel', 'reason' => 'Rendez-vous'])->assertSessionHasErrors('expected_return_at');
    }

    public function test_the_sheet_exists_only_once_the_departure_is_approved(): void
    {
        $departure = $this->pending();
        $this->actingAs($this->user('chef.reseau'))->get(route('departures.authorization', $departure))->assertForbidden();

        $this->actingAs($this->user('chef.reseau'))->post(route('validations.approve', $departure))
            ->assertSessionHas('authorization', route('departures.authorization.sign', $departure));

        $response = $this->get(route('departures.authorization', $departure))->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename="autorisation-absence-', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        // Une page A4 : les deux exemplaires tiennent dessus.
        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page\b/', $response->getContent()));
    }

    public function test_who_can_download_it(): void
    {
        $departure = $this->pending();
        $this->actingAs($this->user('chef.reseau'))->post(route('validations.approve', $departure));

        foreach (['fatouma', 'chef.reseau', 'chef.info'] as $allowed) {
            $this->actingAs($this->user($allowed))->get(route('departures.authorization', $departure))->assertOk();
        }

        foreach (['idris', 'chef.support', 'hodan'] as $denied) {
            $this->actingAs($this->user($denied))->get(route('departures.authorization', $departure))->assertForbidden();
        }
    }

    public function test_a_refused_or_professional_departure_has_no_sheet(): void
    {
        $refused = $this->pending();
        $this->actingAs($this->user('chef.reseau'))->post(route('validations.refuse', $refused), ['refusal_reason' => 'Non']);
        $this->get(route('departures.authorization', $refused))->assertForbidden();

        $pro = $this->pending('ali');
        $pro->forceFill(['type' => DepartureType::Professionnel, 'destination' => 'Mairie', 'status' => DepartureStatus::EnCours, 'validated_by' => $this->user('chef.reseau')->id, 'validated_at' => now()])->save();
        $this->actingAs($this->user('ali'))->get(route('departures.authorization', $pro))->assertForbidden();
    }

    public function test_the_download_buttons_are_offered(): void
    {
        $departure = $this->pending();
        $this->actingAs($this->user('chef.reseau'))->post(route('validations.approve', $departure));

        $this->get(route('validations.index'))->assertOk()->assertSee("Fiche d'autorisation", false);
        $this->actingAs($this->user('fatouma'))->get('/')->assertOk()->assertSee("Fiche d'autorisation", false);
        $this->get(route('departures.index'))->assertOk()->assertSee("Fiche d'autorisation", false);
    }

    private function signature(): string
    {
        $image = imagecreatetruecolor(300, 120);
        imagesavealpha($image, true);
        imagealphablending($image, false);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 255, 255, 255, 127));
        imagesetthickness($image, 4);
        imageline($image, 20, 90, 150, 20, imagecolorallocate($image, 20, 30, 120));
        imageline($image, 150, 20, 280, 100, imagecolorallocate($image, 20, 30, 120));
        ob_start();
        imagepng($image);

        return 'data:image/png;base64,'.base64_encode(ob_get_clean());
    }

    public function test_the_approver_signs_and_places_the_signature(): void
    {
        $departure = $this->pending();
        $this->actingAs($this->user('chef.reseau'))->post(route('validations.approve', $departure));

        $this->get(route('departures.authorization.sign', $departure))->assertOk()->assertSee('Signer')->assertSee('data-absence-sign', false);
        // Seul celui qui a approuvé signe ; le chef du dessus télécharge seulement.
        $this->actingAs($this->user('chef.info'))->get(route('departures.authorization.sign', $departure))->assertForbidden();
        $this->actingAs($this->user('fatouma'))->get(route('departures.authorization.sign', $departure))->assertForbidden();

        $unsigned = $this->actingAs($this->user('chef.reseau'))->get(route('departures.authorization', $departure))->getContent();

        $this->post(route('departures.authorization.sign.store', $departure), ['signature' => $this->signature(), 'raw' => $this->signature(), 'x' => 41.5, 'y' => 66, 'w' => 25, 'then' => 'download'])
            ->assertRedirect(route('departures.authorization', $departure));

        $departure->refresh();
        $this->assertNotNull($departure->authorization_signature);
        $this->assertEquals(41.5, (float) $departure->authorization_x);
        $this->assertEquals(25, (float) $departure->authorization_w);

        // Le PDF contient maintenant la signature (une image de plus) et reste sur une page ; tous ceux qui ont droit à la fiche la reçoivent signée.
        $images = fn (string $pdf) => preg_match_all('/\/Subtype\s*\/Image/', $pdf);
        foreach (['chef.reseau', 'chef.info', 'fatouma'] as $who) {
            $signed = $this->actingAs($this->user($who))->get(route('departures.authorization', $departure))->getContent();
            $this->assertGreaterThan($images($unsigned), $images($signed));
            $this->assertSame(1, preg_match_all('/\/Type\s*\/Page\b/', $signed));
        }

        // La page reprend la signature et sa position.
        $this->actingAs($this->user('chef.reseau'))->get(route('departures.authorization.sign', $departure))->assertSee('left:41.5%', false);

        $this->post(route('departures.authorization.sign.store', $departure), ['remove' => 1])->assertRedirect();
        $this->assertNull($departure->fresh()->authorization_signature);
    }

    public function test_the_signature_is_checked(): void
    {
        $departure = $this->pending();
        $this->actingAs($this->user('chef.reseau'))->post(route('validations.approve', $departure));
        $url = route('departures.authorization.sign.store', $departure);

        $this->post($url, ['x' => 10, 'y' => 10, 'w' => 20])->assertSessionHasErrors('signature');
        $this->post($url, ['signature' => 'data:image/png;base64,AAAA', 'x' => 10, 'y' => 10, 'w' => 20])->assertSessionHasErrors('signature');
        $this->post($url, ['signature' => '<script>', 'x' => 10, 'y' => 10, 'w' => 20])->assertSessionHasErrors('signature');
        $this->post($url, ['signature' => $this->signature(), 'x' => 140, 'y' => 10, 'w' => 20])->assertSessionHasErrors('x');
        $this->post($url, ['signature' => $this->signature(), 'x' => 10, 'y' => 10, 'w' => 90])->assertSessionHasErrors('w');
        $this->assertNull($departure->fresh()->authorization_signature);

        // Un autre chef ne peut pas signer à sa place.
        $this->actingAs($this->user('chef.info'))->post($url, ['signature' => $this->signature(), 'x' => 10, 'y' => 10, 'w' => 20])->assertForbidden();
    }

    public function test_the_chief_reviews_signs_and_approves_on_one_page(): void
    {
        $departure = $this->pending();

        // La carte de la demande renvoie vers la page ; seuls les chefs concernés l'ouvrent.
        $this->actingAs($this->user('chef.reseau'))->get(route('validations.index'))->assertOk()->assertSee('Voir la fiche et signer');
        $this->get(route('validations.review', $departure))->assertOk()->assertSee('Approuver et signer')->assertSee('Rendez-vous médical')->assertSee('AUTORISATION', false);
        foreach (['fatouma', 'idris', 'chef.support'] as $denied) {
            $this->actingAs($this->user($denied))->get(route('validations.review', $departure))->assertForbidden();
        }

        // Une signature invalide n'approuve rien.
        $this->actingAs($this->user('chef.reseau'))->post(route('validations.approve', $departure), ['signature' => 'data:image/png;base64,AAAA', 'x' => 40, 'y' => 70, 'w' => 22])->assertSessionHasErrors('signature');
        $this->assertSame(DepartureStatus::EnAttente, $departure->fresh()->status);

        $this->post(route('validations.approve', $departure), ['signature' => $this->signature(), 'raw' => $this->signature(), 'x' => 40.25, 'y' => 72, 'w' => 24])
            ->assertRedirect(route('validations.index'))->assertSessionHas('authorization', route('departures.authorization', $departure));

        $departure->refresh();
        $this->assertSame(DepartureStatus::EnCours, $departure->status);
        $this->assertSame($this->user('chef.reseau')->id, $departure->validated_by);
        $this->assertNotNull($departure->authorization_signature);
        $this->assertEquals(40.25, (float) $departure->authorization_x);

        // Déjà traité : la page n'est plus ouverte.
        $this->get(route('validations.review', $departure))->assertForbidden();

        // L'agent reçoit la fiche signée.
        $pdf = $this->actingAs($this->user('fatouma'))->get(route('departures.authorization', $departure))->getContent();
        $this->assertGreaterThan(1, preg_match_all('/\/Subtype\s*\/Image/', $pdf));
    }

    public function test_quick_approval_without_signature_still_works(): void
    {
        $departure = $this->pending();
        $this->actingAs($this->user('chef.reseau'))->post(route('validations.approve', $departure))->assertSessionHas('authorization', route('departures.authorization.sign', $departure));
        $this->assertSame(DepartureStatus::EnCours, $departure->fresh()->status);
        $this->assertNull($departure->fresh()->authorization_signature);
    }

    private function scan(string $format = 'png'): \Illuminate\Http\UploadedFile
    {
        // Une signature à l'encre sur fond blanc, avec des marges.
        $image = imagecreatetruecolor(800, 400);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagesetthickness($image, 8);
        imageline($image, 200, 300, 400, 120, imagecolorallocate($image, 10, 20, 110));
        imageline($image, 400, 120, 620, 280, imagecolorallocate($image, 10, 20, 110));
        $file = tempnam(sys_get_temp_dir(), 'sig').'.'.$format;
        $format === 'png' ? imagepng($image, $file) : imagejpeg($image, $file, 90);

        return new \Illuminate\Http\UploadedFile($file, 'signature.'.$format, $format === 'png' ? 'image/png' : 'image/jpeg', null, true);
    }

    public function test_a_signature_is_saved_once_in_the_profile(): void
    {
        $chief = $this->user('chef.reseau');
        $this->actingAs($chief)->get(route('profile.edit'))->assertOk()->assertSee('Ma signature')->assertSee('Dessiner ma signature');

        // Importée : le fond blanc devient transparent, les marges disparaissent.
        foreach (['png', 'jpg'] as $format) {
            $chief->forceFill(['signature' => null])->save();
            $this->post(route('signature.store'), ['image' => $this->scan($format)])->assertSessionHasNoErrors();
            $stored = $chief->fresh()->signature;
            $this->assertStringStartsWith('data:image/png;base64,', $stored);
            [$w, $h] = getimagesizefromstring(base64_decode(substr($stored, 22)));
            $this->assertLessThan(800, $w);
            $this->assertLessThan(400, $h);
            $corner = imagecolorsforindex($img = imagecreatefromstring(base64_decode(substr($stored, 22))), imagecolorat($img, 1, 1));
            $this->assertGreaterThan(100, $corner['alpha']);
        }

        // Dessinée.
        $this->post(route('signature.store'), ['drawing' => $this->signature()])->assertSessionHasNoErrors();
        $this->assertNotNull($chief->fresh()->signature);

        // Refusée : rien, texte, image illisible.
        $before = $chief->fresh()->signature;
        $this->post(route('signature.store'), [])->assertSessionHasErrors('image');
        $this->post(route('signature.store'), ['drawing' => 'nimporte quoi'])->assertSessionHasErrors('drawing');
        $this->post(route('signature.store'), ['image' => \Illuminate\Http\UploadedFile::fake()->createWithContent('x.png', 'pas une image')])->assertSessionHasErrors('image');
        $this->assertSame($before, $chief->fresh()->signature);

        // Proposée sur la page d'approbation.
        $departure = $this->pending();
        $this->get(route('validations.review', $departure))->assertSee('Signer avec ma signature');

        $this->delete(route('signature.destroy'))->assertRedirect();
        $this->assertNull($chief->fresh()->signature);
        $this->get(route('validations.review', $departure))->assertDontSee('Signer avec ma signature')->assertSee('Enregistrer ma signature dans mon profil');
    }

    public function test_the_job_title_given_by_the_admin_appears_on_the_sheet(): void
    {
        $admin = $this->user('admin');
        $agent = $this->user('fatouma');

        $this->actingAs($admin)->put(route('admin.users.update', $agent), [
            'name' => $agent->name, 'username' => $agent->username, 'role' => 'agent', 'is_active' => '1',
            'unit' => 'section:'.$agent->section_id, 'job_title' => 'Admin DB', 'password' => '',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Admin DB', $agent->fresh()->job_title);
        $this->get(route('admin.users.edit', $agent))->assertSee('Admin DB')->assertSee('Titre ou fonction');

        $departure = $this->pending();
        $this->actingAs($this->user('chef.reseau'))->post(route('validations.approve', $departure), ['signature' => $this->signature(), 'x' => 40, 'y' => 70, 'w' => 30]);

        $html = view('departures._authorization', ['departure' => $departure->fresh()->load(['user', 'service', 'section', 'validator']), 'header' => null, 'sig' => null])->render();
        $this->assertStringContainsString('Admin DB', $html);
        $this->assertStringNotContainsString('Agent, ', $html);

        // Sans titre : le rôle et l'unité.
        $agent->fresh()->forceFill(['job_title' => null])->save();
        $html = view('departures._authorization', ['departure' => $departure->fresh()->load(['user', 'service', 'section', 'validator']), 'header' => null, 'sig' => null])->render();
        $this->assertStringContainsString('Agent, ', $html);
    }
}
