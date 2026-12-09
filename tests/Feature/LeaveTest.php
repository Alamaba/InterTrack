<?php

namespace Tests\Feature;

use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaveTest extends TestCase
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

    /** Une signature : un trait bleu sur fond transparent. */
    private function signature(bool $ink = true): string
    {
        $image = imagecreatetruecolor(300, 120);
        imagesavealpha($image, true);
        imagealphablending($image, false);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 255, 255, 255, 127));

        if ($ink) {
            imagesetthickness($image, 4);
            imageline($image, 20, 90, 150, 20, imagecolorallocate($image, 20, 30, 120));
            imageline($image, 150, 20, 280, 100, imagecolorallocate($image, 20, 30, 120));
        }

        ob_start();
        imagepng($image);

        return 'data:image/png;base64,'.base64_encode(ob_get_clean());
    }

    /** Du dimanche prochain au lundi suivant : 7 jours ouvrables et 2 jours de repos. */
    private function payload(array $override = []): array
    {
        $sunday = Carbon::parse('next sunday');

        return $override + [
            'civility' => 'Mme', 'employee' => 'Établissement', 'unit' => 'Service Informatique / Section Réseaux',
            'starts_on' => $sunday->format('Y-m-d'), 'ends_on' => $sunday->copy()->addDays(8)->format('Y-m-d'),
            'unpaid_days' => '', 'signature' => $this->signature(),
        ];
    }

    private function submit(string $username, array $override = [])
    {
        return $this->actingAs($this->user($username))->post(route('leaves.store'), $this->payload($override));
    }

    private function leave(string $username = 'fatouma'): LeaveRequest
    {
        $this->submit($username)->assertSessionHasNoErrors();

        return LeaveRequest::where('user_id', $this->user($username)->id)->latest('id')->firstOrFail();
    }

    private function unreadFor(string $username, string $title = 'Demande de congé'): int
    {
        return $this->user($username)->unreadNotifications->filter(fn ($n) => $n->data['title'] === $title)->count();
    }

    public function test_an_agent_files_a_request_and_the_days_are_worked_out_by_the_server(): void
    {
        $this->submit('fatouma')->assertRedirect()->assertSessionHasNoErrors();
        $leave = LeaveRequest::firstOrFail();

        $this->assertSame([7, 2], [$leave->working_days, $leave->days_off]);
        $this->assertSame('Tuesday', $leave->resumes_on->englishDayOfWeek);
        $this->assertSame('Fatouma Ahmed', $leave->name);
        $this->assertSame($this->user('fatouma')->section_id, $leave->section_id);

        // Sa hiérarchie est prévenue, pas ses collègues.
        $this->assertSame(1, $this->unreadFor('chef.reseau'));
        $this->assertSame(1, $this->unreadFor('chef.info'));
        $this->assertSame(0, $this->unreadFor('idris'));
        $this->assertSame(0, $this->unreadFor('chef.support'));
    }

    public function test_holidays_are_left_out_of_the_working_days(): void
    {
        $sunday = Carbon::parse('next sunday');
        \App\Models\Holiday::create(['day' => $sunday->copy()->addDay(), 'name' => 'Fête']);

        $leave = $this->leave();
        $this->assertSame([6, 3], [$leave->working_days, $leave->days_off]);
    }

    public function test_invalid_requests_are_refused(): void
    {
        $sunday = Carbon::parse('next sunday');

        $this->submit('fatouma', ['starts_on' => today()->subDay()->format('Y-m-d')])->assertSessionHasErrors('starts_on');
        $this->submit('fatouma', ['ends_on' => $sunday->copy()->subDay()->format('Y-m-d')])->assertSessionHasErrors('ends_on');
        $this->submit('fatouma', ['ends_on' => $sunday->copy()->addDays(200)->format('Y-m-d')])->assertSessionHasErrors('ends_on');
        $this->submit('fatouma', ['civility' => 'Dr'])->assertSessionHasErrors('civility');

        // Vendredi et samedi seulement : aucun jour ouvrable.
        $friday = Carbon::parse('next friday');
        $this->submit('fatouma', ['starts_on' => $friday->format('Y-m-d'), 'ends_on' => $friday->copy()->addDay()->format('Y-m-d')])
            ->assertSessionHasErrors('ends_on');

        $this->assertSame(0, LeaveRequest::count());
    }

    public function test_only_a_real_signed_image_is_accepted(): void
    {
        foreach ([
            '', 'texte', 'data:image/png;base64,'.base64_encode('<script>alert(1)</script>'),
            'data:text/html;base64,'.base64_encode('<b>x</b>'), $this->signature(false),
        ] as $bad) {
            $this->submit('fatouma', ['signature' => $bad])->assertSessionHasErrors('signature');
        }

        $this->assertSame(0, LeaveRequest::count());
    }

    public function test_only_the_hierarchy_can_open_a_request(): void
    {
        $leave = $this->leave('fatouma');

        foreach (['fatouma', 'chef.reseau', 'chef.info'] as $allowed) {
            $this->actingAs($this->user($allowed))->get(route('leaves.show', $leave))->assertOk()->assertSee('Fatouma Ahmed');
            $this->actingAs($this->user($allowed))->get(route('leaves.pdf', $leave))->assertOk();
        }

        foreach (['idris', 'ali', 'chef.support', 'chef.dep', 'admin'] as $denied) {
            $this->actingAs($this->user($denied))->get(route('leaves.show', $leave))->assertForbidden();
            $this->actingAs($this->user($denied))->get(route('leaves.pdf', $leave))->assertForbidden();
        }
    }

    public function test_the_pdf_is_a_single_a4_page(): void
    {
        $leave = $this->leave('fatouma');
        $response = $this->actingAs($this->user('chef.reseau'))->get(route('leaves.pdf', $leave));

        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment; filename="demande-conge-', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('fatouma-ahmed.pdf', $response->headers->get('Content-Disposition'));

        $pdf = $response->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame(1, preg_match_all('#/Type\s*/Page\b#', $pdf));
        $this->assertStringContainsString('595.28', $pdf);

        $this->actingAs($this->user('chef.reseau'))->get(route('leaves.pdf', [$leave, 'ouvrir' => 1]))
            ->assertHeader('Content-Disposition', 'inline; filename="'.$leave->fileName().'"');
    }

    public function test_the_first_look_by_a_chief_is_recorded_and_reported(): void
    {
        $leave = $this->leave('fatouma');

        $this->actingAs($this->user('fatouma'))->get(route('leaves.show', $leave));
        $this->assertNull($leave->fresh()->seen_at);

        $this->actingAs($this->user('chef.reseau'))->get(route('leaves.show', $leave));
        $this->assertSame($this->user('chef.reseau')->id, $leave->fresh()->seen_by);
        $this->assertSame(1, $this->unreadFor('fatouma', 'Demande de congé consultée'));

        // Une seconde consultation ne change rien.
        $this->actingAs($this->user('chef.info'))->get(route('leaves.show', $leave));
        $this->assertSame($this->user('chef.reseau')->id, $leave->fresh()->seen_by);
        $this->assertSame(1, $this->unreadFor('fatouma', 'Demande de congé consultée'));
    }

    public function test_a_request_can_be_withdrawn_until_a_chief_has_looked_at_it(): void
    {
        $leave = $this->leave('fatouma');

        $this->actingAs($this->user('chef.reseau'))->delete(route('leaves.destroy', $leave))->assertForbidden();
        $this->actingAs($this->user('fatouma'))->delete(route('leaves.destroy', $leave))->assertRedirect(route('leaves.index'));
        $this->assertSame(0, LeaveRequest::count());

        $seen = $this->leave('fatouma');
        $this->actingAs($this->user('chef.reseau'))->get(route('leaves.show', $seen));
        $this->actingAs($this->user('fatouma'))->delete(route('leaves.destroy', $seen))->assertStatus(409);
        $this->assertSame(1, LeaveRequest::count());
    }

    public function test_the_list_shows_received_and_own_requests(): void
    {
        $this->leave('fatouma');

        // Le chef de service ne dépose pas de demande : il ne voit que celles qu'il reçoit.
        $this->actingAs($this->user('chef.info'))->get(route('leaves.index'))
            ->assertOk()->assertSee('Demandes reçues')->assertSee('Fatouma Ahmed')->assertSee('Nouvelle')->assertDontSee('Mes demandes');
        $this->actingAs($this->user('chef.reseau'))->get(route('leaves.index'))->assertOk()->assertSee('Demandes reçues')->assertSee('Mes demandes');
        $this->actingAs($this->user('fatouma'))->get(route('leaves.index'))
            ->assertOk()->assertSee('Mes demandes')->assertDontSee('Demandes reçues');
        $this->actingAs($this->user('chef.support'))->get(route('leaves.index'))->assertOk()->assertDontSee('Fatouma Ahmed');
        $this->actingAs($this->user('admin'))->get(route('leaves.index'))->assertForbidden();
    }

    public function test_a_section_chief_files_for_the_service_chief(): void
    {
        $leave = $this->leave('chef.reseau');

        $this->assertSame(1, $this->unreadFor('chef.info'));
        $this->assertSame(0, $this->unreadFor('chef.reseau'));
        $this->actingAs($this->user('chef.info'))->get(route('leaves.show', $leave))->assertOk();
        $this->actingAs($this->user('fatouma'))->get(route('leaves.show', $leave))->assertForbidden();
        $this->actingAs($this->user('chef.info'))->get(route('leaves.create'))->assertForbidden();
    }

    public function test_a_deputy_receives_the_requests_filed_during_the_interim(): void
    {
        $this->actingAs($this->user('chef.reseau'))->post(route('interim.store'), [
            'user_id' => $this->user('ali')->id, 'starts_on' => today()->format('Y-m-d'), 'ends_on' => today()->addDays(3)->format('Y-m-d'),
        ])->assertSessionHasNoErrors();

        $leave = $this->leave('fatouma');

        $this->assertSame(1, $this->unreadFor('ali'));
        $this->actingAs($this->user('ali'))->get(route('leaves.show', $leave))->assertOk();
        $this->actingAs($this->user('ali'))->get(route('leaves.index'))->assertSee('Fatouma Ahmed');
    }

    public function test_the_form_is_prefilled(): void
    {
        config(['leave.employer' => 'Caisse d\'exemple']);

        $this->actingAs($this->user('fatouma'))->get(route('leaves.create'))
            ->assertOk()->assertSee('Fatouma Ahmed')->assertSee('Service Informatique / Section Réseaux')->assertSee('Caisse d&#039;exemple', false);
    }

    public function test_exceptional_leave_is_highlighted_on_the_sheet(): void
    {
        $sunday = Carbon::parse('next sunday');
        $this->submit('fatouma', ['exceptional' => 'paternity', 'starts_on' => $sunday->format('Y-m-d'), 'ends_on' => $sunday->copy()->addDays(2)->format('Y-m-d')])->assertSessionHasNoErrors();
        $this->submit('fatouma', ['exceptional' => 'paternity', 'starts_on' => $sunday->format('Y-m-d'), 'ends_on' => $sunday->copy()->addDays(3)->format('Y-m-d')])->assertSessionHasErrors('ends_on');
        $this->submit('fatouma', ['exceptional' => 'child_marriage', 'starts_on' => $sunday->format('Y-m-d'), 'ends_on' => $sunday->copy()->addDay()->format('Y-m-d')])->assertSessionHasErrors('ends_on');
        $leave = LeaveRequest::latest('id')->firstOrFail();
        $this->assertSame('paternity', $leave->exceptional);
        $this->actingAs($this->user('fatouma'))->get(route('leaves.show', $leave))->assertSee('Demandé')->assertDontSee('non concerné');

        $other = $this->leave('fatouma');
        $this->assertNull($other->exceptional);
        $this->actingAs($this->user('fatouma'))->get(route('leaves.show', $other))->assertSee('non concerné');

        $this->submit('fatouma', ['exceptional' => 'nope'])->assertSessionHasErrors('exceptional');
    }
}
