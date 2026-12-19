<?php

namespace Tests\Feature;

use App\Mail\SessionOpening;
use App\Support\SessionDigest;
use App\Models\SessionRequest;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SessionRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        config(['access.mail_to' => ['support@exemple.test'], 'access.cutoff' => '15:00']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    private function submit(string $username, string $date, array $override = [])
    {
        $me = $this->user($username);

        $agents = $override['agents'] ?? [$me->id];

        return $this->actingAs($me)->post(route('sessions.store'), $override + [
            'work_date' => $date, 'reason' => 'Migration de la base', 'agents' => $agents,
            'hours' => collect($agents)->mapWithKeys(fn ($id) => [$id => ['starts_at' => '17:00', 'ends_at' => '20:00']])->all(),
        ]);
    }

    public function test_a_weekend_request_must_be_filed_by_thursday_at_three(): void
    {
        // Jeudi 17 décembre 2026 : le week-end est vendredi et samedi.
        Carbon::setTestNow('2026-12-17 14:30');
        $this->submit('fatouma', '2026-12-18')->assertSessionHasNoErrors();
        $this->submit('fatouma', '2026-12-19')->assertSessionHasNoErrors();

        Carbon::setTestNow('2026-12-17 15:01');
        $this->submit('fatouma', '2026-12-18')->assertSessionHasErrors('work_date');
        $this->assertSame(2, SessionRequest::count());
    }

    public function test_an_evening_request_must_be_filed_the_same_day_before_three(): void
    {
        Carbon::setTestNow('2026-12-16 14:59');
        $this->submit('fatouma', '2026-12-16')->assertSessionHasNoErrors();
        // Le lendemain, il reste du temps jusqu'à 15 h du jour visé.
        $this->submit('fatouma', '2026-12-17')->assertSessionHasNoErrors();

        Carbon::setTestNow('2026-12-16 15:00:01');
        $this->submit('fatouma', '2026-12-16')->assertSessionHasErrors('work_date');
    }

    public function test_the_window_is_validated(): void
    {
        Carbon::setTestNow('2026-12-16 10:00');
        $this->submit('fatouma', '2026-12-16', ['hours' => [$this->user('fatouma')->id => ['starts_at' => '17:00', 'ends_at' => '16:00']]])->assertSessionHasErrors('hours');
        $this->submit('fatouma', '2026-12-16', ['reason' => ''])->assertSessionHasErrors('reason');
        $this->submit('fatouma', '2026-12-15')->assertSessionHasErrors('work_date');
    }

    public function test_a_section_chief_requests_for_the_team_only(): void
    {
        Carbon::setTestNow('2026-12-16 10:00');
        $chief = $this->user('chef.reseau');

        $this->submit('chef.reseau', '2026-12-16', ['agents' => [$chief->id, $this->user('ali')->id, $this->user('fatouma')->id]])->assertSessionHasNoErrors();
        $this->assertCount(3, SessionRequest::firstOrFail()->agents);

        // Un agent d'une autre section, ou un agent qui ajoute un collègue : refusé.
        $this->submit('chef.reseau', '2026-12-16', ['agents' => [$this->user('idris')->id]])->assertSessionHasErrors('agents');
        $this->submit('fatouma', '2026-12-16', ['agents' => [$this->user('ali')->id]])->assertSessionHasErrors('agents');
    }

    public function test_the_requester_can_withdraw_a_pending_request_only(): void
    {
        Carbon::setTestNow('2026-12-16 10:00');
        $this->submit('fatouma', '2026-12-16');
        $request = SessionRequest::firstOrFail();

        $this->actingAs($this->user('ali'))->delete(route('sessions.cancel', $request))->assertForbidden();
        $this->actingAs($this->user('fatouma'))->delete(route('sessions.cancel', $request))->assertRedirect(route('sessions.index'));
        $this->assertSame('cancelled', $request->fresh()->status);
        $this->actingAs($this->user('fatouma'))->delete(route('sessions.cancel', $request))->assertStatus(409);
    }

    public function test_the_pages_render(): void
    {
        Carbon::setTestNow('2026-12-16 10:00');
        $this->actingAs($this->user('chef.reseau'))->get(route('sessions.create'))->assertOk()->assertSee('Ali Moussa')->assertDontSee('Idris Aden');
        $this->submit('fatouma', '2026-12-16');
        $request = SessionRequest::firstOrFail();

        $this->actingAs($this->user('chef.reseau'))->get(route('sessions.index'))->assertOk()->assertSee('Voir le détail')->assertDontSee('Autoriser');
                $this->actingAs($this->user('fatouma'))->get(route('sessions.index'))->assertOk()->assertSee('Mes demandes')->assertSee('Voir le détail');
    }

    public function test_each_person_has_their_own_hours(): void
    {
        Carbon::setTestNow('2026-12-16 10:00');
        $chief = $this->user('chef.reseau');
        [$ali, $fatouma] = [$this->user('ali')->id, $this->user('fatouma')->id];

        $this->submit('chef.reseau', '2026-12-16', ['agents' => [$ali, $fatouma], 'hours' => [
            $ali => ['starts_at' => '17:00', 'ends_at' => '19:00'],
            $fatouma => ['starts_at' => '18:00', 'ends_at' => '22:00'],
        ]])->assertSessionHasNoErrors();

        $request = SessionRequest::firstOrFail();
        $this->assertSame('17:00 – 22:00', $request->window());
        $this->assertSame(['17:00', '19:00'], [$request->agents[0]['starts_at'], $request->agents[0]['ends_at']]);
        $this->assertSame(['18:00', '22:00'], [$request->agents[1]['starts_at'], $request->agents[1]['ends_at']]);

        // Les heures d'une personne cochée sont obligatoires.
        $this->submit('chef.reseau', '2026-12-16', ['agents' => [$ali, $fatouma], 'hours' => [$ali => ['starts_at' => '17:00', 'ends_at' => '19:00']]])->assertSessionHasErrors('hours');
    }

    public function test_an_evening_session_cannot_start_during_working_hours(): void
    {
        Carbon::setTestNow('2026-12-16 08:00');
        $me = $this->user('fatouma')->id;
        $close = \App\Support\WorkCalendar::get()->day(Carbon::parse('2026-12-16'))[1];

        $early = $close->copy()->subHour()->format('H:i');
        $this->submit('fatouma', '2026-12-16', ['hours' => [$me => ['starts_at' => $early, 'ends_at' => '23:00']]])->assertSessionHasErrors('hours');
        $this->submit('fatouma', '2026-12-16', ['hours' => [$me => ['starts_at' => $close->format('H:i'), 'ends_at' => '23:00']]])->assertSessionHasNoErrors();

        // Vendredi (repos) : pas d'horaire de travail, toute heure convient.
        $this->submit('fatouma', '2026-12-18', ['hours' => [$me => ['starts_at' => '08:00', 'ends_at' => '12:00']]])->assertSessionHasNoErrors();
        $this->assertSame(2, SessionRequest::count());
    }

    public function test_a_request_made_before_per_person_hours_still_opens(): void
    {
        $old = SessionRequest::create([
            'user_id' => $this->user('fatouma')->id, 'service_id' => $this->user('fatouma')->service_id, 'section_id' => $this->user('fatouma')->section_id,
            'work_date' => '2026-12-16', 'starts_at' => '17:00', 'ends_at' => '20:00', 'reason' => 'Ancienne',
            'agents' => [['id' => $this->user('fatouma')->id, 'name' => 'Fatouma Ahmed', 'username' => 'fatouma']],
        ]);

        $this->actingAs($this->user('chef.reseau'))->get(route('sessions.day', '2026-12-16'))->assertOk()->assertSee('17:00 – 20:00');
    }

    public function test_chiefs_only_see_the_requests_and_cannot_decide(): void
    {
        Carbon::setTestNow('2026-12-16 10:00');
        $this->submit('fatouma', '2026-12-16');
        $request = SessionRequest::firstOrFail();

        $this->assertSame(1, $this->user('chef.reseau')->unreadNotifications->filter(fn ($n) => $n->data['title'] === 'Ouverture de session demandée')->count());
        $this->assertSame(1, $this->user('chef.info')->unreadNotifications->filter(fn ($n) => $n->data['title'] === 'Ouverture de session demandée')->count());
        $this->assertSame(404, $this->actingAs($this->user('chef.reseau'))->post('/sessions/'.$request->id.'/decision', ['decision' => 'approve'])->status());
        $this->actingAs($this->user('idris'))->get(route('sessions.index'))->assertOk()->assertDontSee('Fatouma Ahmed');
    }

    public function test_the_mail_leaves_by_itself_at_the_cutoff_and_groups_the_days(): void
    {
        Mail::fake();
        // Mercredi 16 : deux demandes pour le même soir, plus le week-end qui suit (vendredi et samedi).
        Carbon::setTestNow('2026-12-16 09:00');
        $this->submit('fatouma', '2026-12-16');
        $ali = $this->user('ali')->id;
        $this->submit('chef.reseau', '2026-12-16', ['agents' => [$ali], 'hours' => [$ali => ['starts_at' => '18:00', 'ends_at' => '21:00']]]);
        $this->submit('fatouma', '2026-12-18', ['hours' => [$this->user('fatouma')->id => ['starts_at' => '08:00', 'ends_at' => '12:00']]]);
        $this->submit('fatouma', '2026-12-19', ['hours' => [$this->user('fatouma')->id => ['starts_at' => '09:00', 'ends_at' => '11:00']]]);
        $this->assertSame(4, SessionRequest::count());

        // Avant 15 h rien ne part.
        Carbon::setTestNow('2026-12-16 14:59');
        $this->assertSame(0, SessionDigest::send());
        Mail::assertNothingSent();

        // À 15 h mercredi : le soir du 16 seulement, en un seul courriel.
        Carbon::setTestNow('2026-12-16 15:00');
        $this->assertSame(2, SessionDigest::send());
        Mail::assertSent(SessionOpening::class, 1);
        Mail::assertSent(SessionOpening::class, fn (SessionOpening $m) => $m->hasTo('support@exemple.test')
            && str_contains($m->render(), 'fatouma') && str_contains($m->render(), 'ali')
            && str_contains($m->render(), '17:00 – 20:00') && str_contains($m->render(), '18:00 – 21:00')
            && ! str_contains($m->render(), 'Migration de la base') && ! str_contains($m->render(), '09:00 – 11:00'));
        $this->assertSame(2, SessionRequest::where('status', 'sent')->count());
        $this->assertSame(1, $this->user('fatouma')->unreadNotifications->filter(fn ($n) => $n->data['title'] === 'Session transmise')->count());

        // Rien de plus à envoyer tant que l'échéance suivante n'est pas atteinte.
        $this->assertSame(0, SessionDigest::send());

        // Jeudi 17 à 15 h : vendredi et samedi partent ensemble.
        Carbon::setTestNow('2026-12-17 15:00');
        $this->assertSame(2, SessionDigest::send());
        Mail::assertSent(SessionOpening::class, 2);
        $this->assertSame(0, SessionRequest::where('status', 'pending')->count());
    }

    public function test_a_withdrawn_request_is_not_mailed_and_a_missing_address_waits(): void
    {
        Mail::fake();
        Carbon::setTestNow('2026-12-16 09:00');
        $this->submit('fatouma', '2026-12-16');
        $this->submit('ali', '2026-12-16');
        $this->actingAs($this->user('ali'))->delete(route('sessions.cancel', SessionRequest::where('user_id', $this->user('ali')->id)->firstOrFail()));

        config(['access.mail_to' => []]);
        Carbon::setTestNow('2026-12-16 15:05');
        $this->assertSame(0, SessionDigest::send());
        $this->assertSame(1, SessionRequest::where('status', 'pending')->count());

        config(['access.mail_to' => ['support@exemple.test']]);
        $this->assertSame(1, SessionDigest::send());
        Mail::assertSent(SessionOpening::class, fn (SessionOpening $m) => str_contains($m->render(), 'fatouma') && ! str_contains($m->render(), '(ali)'));
    }

    public function test_a_day_already_over_is_not_mailed(): void
    {
        Mail::fake();
        Carbon::setTestNow('2026-12-16 09:00');
        $this->submit('fatouma', '2026-12-16');

        Carbon::setTestNow('2026-12-18 09:00');
        $this->assertSame(0, SessionDigest::send());
        Mail::assertNothingSent();
        $this->assertSame('expired', SessionRequest::firstOrFail()->status);
    }

    public function test_the_list_groups_the_team_requests_by_day(): void
    {
        Carbon::setTestNow('2026-12-16 09:00');
        $this->submit('fatouma', '2026-12-16');
        $this->submit('ali', '2026-12-16');
        $this->submit('fatouma', '2026-12-18', ['hours' => [$this->user('fatouma')->id => ['starts_at' => '08:00', 'ends_at' => '12:00']]]);

        $page = $this->actingAs($this->user('chef.reseau'))->get(route('sessions.index'))->assertOk();
        $page->assertSee('Mercredi 16/12/2026')->assertSee('Vendredi 18/12/2026')->assertSee('<strong>2</strong> personnes', false);
        $this->assertSame(2, substr_count($page->getContent(), 'Voir le détail'));
    }

    public function test_the_day_detail_opens_in_a_single_page(): void
    {
        Carbon::setTestNow('2026-12-16 09:00');
        $this->submit('fatouma', '2026-12-16');
        $this->submit('ali', '2026-12-16');
        $this->submit('idris', '2026-12-16');

        // Le chef de section voit les deux demandes de son équipe, pas celle d'une autre section.
        $page = $this->actingAs($this->user('chef.reseau'))->get(route('sessions.day', '2026-12-16'))->assertOk();
        $page->assertSee('Fatouma Ahmed')->assertSee('Ali Moussa')->assertSee('Migration de la base')->assertSee('17:00 – 20:00')->assertDontSee('Idris Aden');

        // Le chef de service voit tout le service ; l'agent seulement la sienne, avec le bouton pour la retirer.
        $this->actingAs($this->user('chef.info'))->get(route('sessions.day', '2026-12-16'))->assertSee('Idris Aden')->assertSee('Ali Moussa');
        $this->actingAs($this->user('fatouma'))->get(route('sessions.day', '2026-12-16'))->assertOk()->assertSee('Retirer ma demande')->assertDontSee('Ali Moussa');

        // Rien à voir : 404 ; date impossible : 404.
        $this->actingAs($this->user('hodan'))->get(route('sessions.day', '2026-12-16'))->assertNotFound();
        $this->actingAs($this->user('fatouma'))->get(route('sessions.day', '2026-13-45'))->assertNotFound();
    }
}
