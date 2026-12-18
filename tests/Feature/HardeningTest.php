<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Support\BookingHolds;
use App\Support\PaymentGateway;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class HardeningTest extends TestCase
{
    use RefreshDatabase;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        PaymentGateway::reset();
        PaymentGateway::$apiResolver = null;
        config(['services.razorpay.key' => 'rzp_test_FAKE', 'services.razorpay.secret' => 'fake-secret']);
        $this->service = Service::create(['name' => 'Startup Stories', 'price' => 80000, 'duration' => 45]);
    }

    protected function tearDown(): void
    {
        PaymentGateway::$apiResolver = null;
        parent::tearDown();
    }

    private function booking(array $attrs = []): Appointment
    {
        $hold = $attrs['hold_expires_at'] ?? null;
        unset($attrs['hold_expires_at']);
        $a = Appointment::create(array_merge([
            'service_id' => $this->service->id, 'customer_name' => 'Guest Person', 'customer_email' => 'guest@example.com',
            'customer_phone' => '9800000000', 'appointment_date' => now()->addDays(2)->toDateString(),
            'appointment_time' => '10:00 AM', 'status' => 'pending',
        ], $attrs));
        if ($hold) {
            $a->forceFill(['hold_expires_at' => $hold])->save(); // not mass-assignable on purpose
        }

        return $a;
    }

    private function fakeOrders(array $items): void
    {
        PaymentGateway::$apiResolver = fn () => (object) [
            'order' => new class($items) {
                public function __construct(private array $items) {}
                public function all($q) { return ['items' => $this->items]; }
                public function fetch($id) { return $this->items[0] ?? []; }
            },
        ];
    }

    // ------------------------------------------------------------------ weak passwords

    public function test_weak_password_login_is_locked_to_account_page_until_changed(): void
    {
        User::factory()->create(['email' => 'admin@gmail.com', 'password' => 'password']);

        $this->post('/login', ['email' => 'admin@gmail.com', 'password' => 'password'])->assertRedirect(route('admin.account'));
        $this->get('/admin/dashboard')->assertRedirect(route('admin.account'));
        $this->get('/admin/settings')->assertRedirect(route('admin.account'));
        $this->get('/admin/account')->assertOk()->assertSee('Please choose a stronger password', false);

        $this->put('/admin/account/password', [
            'current_password' => 'password', 'password' => 'StrongerPass2027', 'password_confirmation' => 'StrongerPass2027',
        ])->assertSessionHasNoErrors();
        $this->get('/admin/dashboard')->assertOk();
    }

    public function test_strong_password_login_goes_straight_in(): void
    {
        User::factory()->create(['email' => 'a@example.com', 'password' => 'StrongerPass2027']);
        $this->post('/login', ['email' => 'a@example.com', 'password' => 'StrongerPass2027'])->assertRedirect(route('admin.dashboard'));
        $this->get('/admin/dashboard')->assertOk();
    }

    // ------------------------------------------------------------------ two-factor

    public function test_totp_matches_rfc6238_vector(): void
    {
        // RFC 6238 SHA-1 vector: secret "12345678901234567890", T=59s → 94287082 → last 6 digits.
        $this->assertSame('287082', Totp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 1));
    }

    public function test_two_factor_setup_and_sign_in(): void
    {
        $user = User::factory()->create(['email' => 'a@example.com', 'password' => 'StrongerPass2027']);
        $this->actingAs($user);

        $this->post('/admin/account/two-factor')->assertRedirect();
        $secret = session('two_factor.pending');
        $this->assertNotEmpty($secret);
        $this->post('/admin/account/two-factor/confirm', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/admin/account/two-factor/confirm', ['code' => Totp::code($secret)])->assertSessionHas('recovery_codes');
        $user->refresh();
        $this->assertTrue($user->hasTwoFactor());
        $this->assertStringNotContainsString($secret, (string) \DB::table('users')->where('id', $user->id)->value('two_factor_secret')); // encrypted
        $codes = $user->two_factor_recovery_codes;

        // Sign out, then sign in: password alone is not enough.
        $this->post('/logout');
        $this->post('/login', ['email' => 'a@example.com', 'password' => 'StrongerPass2027'])->assertRedirect(route('login.two-factor'));
        $this->assertGuest();
        $this->get('/admin/dashboard')->assertRedirect('/login');
        $this->post('/login/two-factor', ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post('/login/two-factor', ['code' => Totp::code($secret)])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($user);

        // A recovery code works once.
        $this->post('/logout');
        $this->post('/login', ['email' => 'a@example.com', 'password' => 'StrongerPass2027']);
        $this->post('/login/two-factor', ['code' => $codes[0]])->assertRedirect(route('admin.dashboard'));
        $this->post('/logout');
        $this->post('/login', ['email' => 'a@example.com', 'password' => 'StrongerPass2027']);
        $this->post('/login/two-factor', ['code' => $codes[0]])->assertSessionHasErrors('code');
    }

    public function test_two_factor_step_cannot_be_skipped(): void
    {
        $this->get('/login/two-factor')->assertRedirect(route('login'));
        $this->post('/login/two-factor', ['code' => '123456'])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    // ------------------------------------------------------------------ webhook

    public function test_webhook_requires_valid_signature_and_confirms_matching_booking(): void
    {
        Setting::first()->update(['razorpay_webhook_secret' => 'whsec-test']);
        $a = $this->booking();
        $payload = json_encode(['event' => 'order.paid', 'payload' => [
            'order' => ['entity' => ['id' => 'order_X', 'receipt' => 'rcpt_' . $a->id, 'amount_paid' => 8000000]],
            'payment' => ['entity' => ['order_id' => 'order_X', 'amount' => 8000000]],
        ]]);
        $post = fn ($body, $sig) => $this->call('POST', '/webhooks/razorpay', [], [], [], ['HTTP_X-Razorpay-Signature' => $sig, 'CONTENT_TYPE' => 'application/json'], $body);

        $post($payload, 'bad')->assertStatus(400);
        $this->assertSame('unpaid', $a->fresh()->payment_status);

        // Wrong amount is acknowledged but ignored.
        $cheap = str_replace('8000000', '100', $payload);
        $post($cheap, hash_hmac('sha256', $cheap, 'whsec-test'))->assertOk();
        $this->assertSame('unpaid', $a->fresh()->payment_status);

        $post($payload, hash_hmac('sha256', $payload, 'whsec-test'))->assertOk();
        $this->assertSame('paid', $a->fresh()->payment_status);
        $this->assertSame('confirmed', $a->fresh()->status);

        // Repeated delivery: no duplicate emails.
        Mail::fake();
        $post($payload, hash_hmac('sha256', $payload, 'whsec-test'))->assertOk();
        Mail::assertNothingSent();
    }

    public function test_webhook_disabled_without_secret(): void
    {
        $this->postJson('/webhooks/razorpay', [])->assertNotFound();
    }

    // ------------------------------------------------------------------ holds

    public function test_expired_hold_is_kept_if_razorpay_says_paid_and_released_if_not(): void
    {
        $paid = $this->booking(['hold_expires_at' => now()->subMinute()]);
        $unpaid = $this->booking(['appointment_time' => '11:00 AM', 'hold_expires_at' => now()->subMinute()]);

        PaymentGateway::$apiResolver = fn () => (object) ['order' => new class($paid->id) {
            public function __construct(private int $paidId) {}
            public function all($q) {
                return ['items' => $q['receipt'] === 'rcpt_' . $this->paidId ? [['status' => 'paid', 'amount_paid' => 8000000]] : []];
            }
        }];

        $this->assertSame(1, BookingHolds::release());
        $this->assertSame('paid', $paid->fresh()->payment_status);
        $this->assertSame('confirmed', $paid->fresh()->status);
        $this->assertSame('cancelled', $unpaid->fresh()->status);
    }

    public function test_hold_release_runs_without_cron_and_survives_razorpay_outage(): void
    {
        $a = $this->booking(['hold_expires_at' => now()->subMinute()]);
        PaymentGateway::$apiResolver = fn () => throw new \RuntimeException('Razorpay down');
        Cache::flush();
        $this->get('/')->assertOk(); // triggers releaseOccasionally()
        $this->assertSame('pending', $a->fresh()->status); // couldn't check → hold kept, not cancelled

        $this->fakeOrders([]);
        Cache::flush();
        $this->get('/')->assertOk();
        $this->assertSame('cancelled', $a->fresh()->status);
    }

    // ------------------------------------------------------------------ booking form

    public function test_past_time_today_is_rejected_in_studio_timezone(): void
    {
        Setting::first()->update(['payment_enabled' => false]);
        $this->travelTo(now('Asia/Kolkata')->setTime(15, 0)->utc());
        $today = now('Asia/Kolkata')->toDateString();
        $stamp = Crypt::encryptString((string) now()->subMinute()->timestamp);
        $base = ['service_id' => $this->service->id, 'full_name' => 'Asha', 'email' => 'a@example.com', 'phone' => '9820012345', 'appointment_date' => $today, '_started' => $stamp];

        $this->postJson('/book', $base + ['appointment_time' => '10:00 AM'])->assertStatus(422)->assertJsonValidationErrors('appointment_time');
        $this->postJson('/book', $base + ['appointment_time' => '04:00 PM'])->assertOk();
    }

    public function test_turnstile_is_enforced_when_configured(): void
    {
        Setting::first()->update(['payment_enabled' => false]);
        config(['services.turnstile.site_key' => 'site', 'services.turnstile.secret_key' => 'secret']);
        $payload = ['service_id' => $this->service->id, 'full_name' => 'Asha', 'email' => 'a@example.com', 'phone' => '9820012345',
            'appointment_date' => now()->addDays(2)->toDateString(), 'appointment_time' => '10:00 AM',
            '_started' => Crypt::encryptString((string) now()->subMinute()->timestamp)];

        $this->get('/')->assertSee('cf-turnstile', false);
        Http::fake(['challenges.cloudflare.com/*' => Http::sequence()->push(['success' => false])->push(['success' => true])]);
        $this->postJson('/book', $payload + ['cf-turnstile-response' => 'tok'])->assertStatus(422);
        $this->postJson('/book', $payload)->assertStatus(422);
        $this->postJson('/book', $payload + ['cf-turnstile-response' => 'tok'])->assertOk();
    }

    // ------------------------------------------------------------------ config & headers

    public function test_csp_limits_script_sources_and_links_expire(): void
    {
        $csp = $this->get('/')->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringContainsString('https://checkout.razorpay.com', $csp);

        $a = $this->booking();
        $url = $a->confirmationUrl();
        $this->assertStringContainsString('expires=', $url);
        $this->get($url)->assertOk();
        $this->travel(91)->days();
        $this->get($url)->assertForbidden();
    }

    public function test_security_check_command_flags_weak_accounts(): void
    {
        User::factory()->create(['email' => 'weak@example.com', 'password' => 'password']);
        $this->artisan('app:security-check')->expectsOutputToContain('weak@example.com')->assertFailed();
    }
}
