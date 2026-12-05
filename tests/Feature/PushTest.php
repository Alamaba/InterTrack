<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\DepartureAlert;
use App\Notifications\PushAlert;
use App\Support\Push;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PushTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/appareil-1';

    protected function setUp(): void
    {
        parent::setUp();
        config(['webpush.vapid.public_key' => 'publique', 'webpush.vapid.private_key' => 'privee']);
        $this->seed(DemoSeeder::class);
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    private function subscription(string $endpoint = self::ENDPOINT): array
    {
        return ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'cle', 'auth' => 'jeton']];
    }

    public function test_only_known_push_services_are_accepted(): void
    {
        foreach (['http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://fcm.googleapis.com.pirate.test/x', 'https://fcm.googleapis.com:8080/x'] as $bad) {
            $this->assertFalse(Push::allowedEndpoint($bad), $bad);
            $this->actingAs($this->user('ali'))->postJson(route('push.store'), $this->subscription($bad))->assertUnprocessable();
        }

        foreach ([self::ENDPOINT, 'https://wns2-par02p.notify.windows.com/w/?t=1', 'https://web.push.apple.com/abc', 'https://updates.push.services.mozilla.com/wpush/v2/x'] as $good) {
            $this->assertTrue(Push::allowedEndpoint($good), $good);
        }
    }

    public function test_a_device_belongs_to_one_account_and_is_forgotten_on_logout(): void
    {
        $this->actingAs($this->user('ali'))->postJson(route('push.store'), $this->subscription())->assertOk();
        $this->actingAs($this->user('fatouma'))->postJson(route('push.store'), $this->subscription())->assertOk();

        $this->assertSame(0, $this->user('ali')->pushSubscriptions()->count());
        $this->assertSame(1, $this->user('fatouma')->pushSubscriptions()->count());

        // Un autre compte ne peut pas désabonner cet appareil.
        $this->actingAs($this->user('ali'))->deleteJson(route('push.destroy'), ['endpoint' => self::ENDPOINT]);
        $this->assertSame(1, $this->user('fatouma')->pushSubscriptions()->count());

        $this->actingAs($this->user('fatouma'))->post(route('logout'), ['push_endpoint' => self::ENDPOINT]);
        $this->assertSame(0, $this->user('fatouma')->pushSubscriptions()->count());
    }

    public function test_alerts_are_also_pushed(): void
    {
        Notification::fake();

        $this->actingAs($this->user('fatouma'))->post(route('departures.store'), [
            'type' => 'professionnel', 'destination' => 'Mairie', 'reason' => 'Dépannage',
            'expected_return_at' => now()->addHour()->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();

        Notification::assertSentTo($this->user('chef.reseau'), DepartureAlert::class);
        Notification::assertSentTo($this->user('chef.reseau'), PushAlert::class);
        Notification::assertNotSentTo($this->user('ali'), PushAlert::class);
    }
}
