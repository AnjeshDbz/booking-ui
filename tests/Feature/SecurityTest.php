<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\UnavailableSlot;
use App\Models\User;
use App\Models\WeeklySchedule;
use App\Support\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Razorpay\Api\Errors\SignatureVerificationError;
use Tests\TestCase;

class SecurityTest extends TestCase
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
        config(['logging.channels.audit.path' => storage_path('logs/test-audit.log')]);
        $this->service = Service::create(['name' => 'Startup Stories', 'price' => 80000, 'duration' => 45]);
    }

    protected function tearDown(): void
    {
        PaymentGateway::$apiResolver = null;
        foreach (glob(storage_path('logs/test-audit*.log')) ?: [] as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    // ------------------------------------------------------------------ helpers

    private function payload(array $over = []): array
    {
        return array_merge([
            'service_id' => $this->service->id,
            'full_name' => 'Asha Patil',
            'email' => 'asha@example.com',
            'phone' => '+91 98200 12345',
            'appointment_date' => now()->addDays(2)->toDateString(),
            'appointment_time' => '10:00 AM',
            '_started' => Crypt::encryptString((string) now()->subMinute()->timestamp),
        ], $over);
    }

    private function booking(array $attrs = []): Appointment
    {
        return Appointment::create(array_merge([
            'service_id' => $this->service->id,
            'customer_name' => 'Guest Person',
            'customer_email' => 'guest@example.com',
            'customer_phone' => '9800000000',
            'appointment_date' => now()->addDays(2)->toDateString(),
            'appointment_time' => '10:00 AM',
            'status' => 'pending',
        ], $attrs));
    }

    /** A stand-in for the Razorpay SDK. */
    private function fakeRazorpay(array $order = [], array $payment = [], bool $badSignature = false): void
    {
        PaymentGateway::$apiResolver = function () use ($order, $payment, $badSignature) {
            return (object) [
                'utility' => new class($badSignature) {
                    public function __construct(private bool $bad) {}
                    public function verifyPaymentSignature($a) { if ($this->bad) { throw new SignatureVerificationError('bad'); } return true; }
                },
                'order' => new class($order) {
                    public function __construct(private array $o) {}
                    public function create($data) { return ['id' => 'order_TEST123'] + $data; }
                    public function fetch($id) { return $this->o; }
                    public function all($q) { return ['items' => []]; }
                },
                'payment' => new class($payment) {
                    public function __construct(private array $p) {}
                    public function fetch($id) { return $this->p; }
                },
            ];
        };
    }

    private function verifyUrl(Appointment $a, string $sig = 'abcdef0123'): string
    {
        return '/payment/verify?' . http_build_query([
            'appointment_id' => $a->id, 'razorpay_payment_id' => 'pay_TEST1',
            'razorpay_order_id' => 'order_TEST123', 'razorpay_signature' => $sig,
        ]);
    }

    // ------------------------------------------------------------------ authentication & access control

    public function test_every_admin_endpoint_requires_login(): void
    {
        $a = $this->booking();
        $calls = [
            ['get', '/admin/dashboard'], ['get', '/admin/appointments'], ['get', '/admin/settings'], ['get', '/admin/team'], ['get', '/admin/account'],
            ['post', '/admin/appointments/manual'], ['put', "/admin/appointments/{$a->id}"], ['patch', "/admin/appointments/{$a->id}/status"],
            ['delete', "/admin/appointments/{$a->id}"], ['patch', "/admin/payments/{$a->id}/status"], ['post', '/admin/settings/payment'],
            ['post', '/admin/settings/mail/test'], ['post', '/admin/team'], ['post', '/admin/timeslots/toggle/1'],
        ];
        foreach ($calls as [$m, $url]) {
            $this->{$m}($url)->assertRedirect('/login');
        }
        $this->assertSame('pending', $a->fresh()->status);
    }

    public function test_staff_can_manage_bookings_but_not_admin_areas(): void
    {
        $staff = User::factory()->staff()->create();
        $a = $this->booking();
        $this->actingAs($staff);

        $this->get('/admin/dashboard')->assertOk()->assertDontSee('href="' . route('admin.settings') . '"', false)->assertSee('role-staff');
        $this->get('/admin/appointments')->assertOk();
        $this->patch("/admin/appointments/{$a->id}/status", ['status' => 'confirmed'])->assertRedirect();
        $this->assertSame('confirmed', $a->fresh()->status);

        $this->get('/admin/settings')->assertForbidden();
        $this->get('/admin/team')->assertForbidden();
        $this->delete("/admin/appointments/{$a->id}")->assertForbidden();
        $this->patch("/admin/payments/{$a->id}/status", ['payment_status' => 'paid'])->assertForbidden();
        $this->post('/admin/services', ['name' => 'X', 'duration' => 10, 'price' => 1])->assertForbidden();
        $this->post('/admin/settings/payment', ['payment_enabled' => '0'])->assertForbidden();
        $this->postJson('/admin/settings/mail/test')->assertForbidden();
        $this->post('/admin/team', ['name' => 'Evil', 'email' => 'e@x.com', 'role' => 'admin', 'password' => 'Password123', 'password_confirmation' => 'Password123'])->assertForbidden();

        $this->assertDatabaseHas('appointments', ['id' => $a->id, 'payment_status' => 'unpaid']);
        $this->assertSame(1, User::count());
    }

    public function test_role_cannot_be_mass_assigned(): void
    {
        $staff = User::factory()->staff()->create(['password' => 'Password123']);
        $this->actingAs($staff)->put('/admin/account/password', [
            'current_password' => 'Password123', 'password' => 'NewPassword456', 'password_confirmation' => 'NewPassword456', 'role' => 'admin',
        ])->assertSessionHasNoErrors();
        $this->assertSame('staff', $staff->fresh()->role);
        $this->assertFalse((new User(['name' => 'x', 'email' => 'x@x.com', 'password' => 'p', 'role' => 'admin']))->isAdmin());
    }

    public function test_login_lockout_after_five_failures_and_generic_message(): void
    {
        $user = User::factory()->create(['email' => 'admin@example.com', 'password' => 'CorrectHorse99']);

        $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'x'])
            ->assertSessionHasErrors(['email' => 'The provided credentials do not match our records.']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'admin@example.com', 'password' => 'wrong' . $i]);
        }
        // Even the right password is refused while locked out.
        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'CorrectHorse99'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertStringContainsString('Too many attempts', session('errors')->first('email'));

        RateLimiter::clear('login:admin@example.com|127.0.0.1');
        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'CorrectHorse99'])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_session_is_regenerated_on_login_and_invalidated_on_logout(): void
    {
        User::factory()->create(['email' => 'admin@example.com', 'password' => 'CorrectHorse99']);
        $this->startSession();
        $before = session()->getId();
        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'CorrectHorse99']);
        $this->assertNotSame($before, session()->getId());
        $this->post('/logout')->assertRedirect(route('booking.index'));
        $this->assertGuest();
        $this->get('/admin/dashboard')->assertRedirect('/login');
    }

    public function test_weak_passwords_are_rejected(): void
    {
        $admin = User::factory()->create(['password' => 'Password123']);
        $this->actingAs($admin)->put('/admin/account/password', [
            'current_password' => 'Password123', 'password' => 'password', 'password_confirmation' => 'password',
        ])->assertSessionHasErrors('password');
        $this->put('/admin/account/password', [
            'current_password' => 'wrong', 'password' => 'GoodPass1234', 'password_confirmation' => 'GoodPass1234',
        ])->assertSessionHasErrors('current_password');
    }

    public function test_team_guard_rails(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin);
        $this->delete("/admin/team/{$admin->id}")->assertSessionHasErrors('user');
        $this->patch("/admin/team/{$admin->id}", ['role' => 'staff'])->assertSessionHasErrors('role');
        $this->post('/admin/team', ['name' => 'Staff One', 'email' => 's1@example.com', 'role' => 'staff', 'password' => 'Password123', 'password_confirmation' => 'Password123'])
            ->assertSessionHasNoErrors();
        $this->assertSame('staff', User::where('email', 's1@example.com')->value('role'));
    }

    // ------------------------------------------------------------------ data exposure / IDOR

    public function test_confirmation_requires_a_valid_signature(): void
    {
        $mine = $this->booking(['customer_email' => 'mine@example.com']);
        $other = $this->booking(['customer_email' => 'other@example.com', 'appointment_time' => '11:00 AM']);

        $this->get("/confirmation/{$other->id}")->assertForbidden();
        $this->get($mine->confirmationUrl())->assertOk()->assertSee('mine@example.com');

        // Swapping the id onto my valid signature must fail.
        $tampered = str_replace("/confirmation/{$mine->id}?", "/confirmation/{$other->id}?", $mine->confirmationUrl());
        $this->get($tampered)->assertForbidden();
    }

    public function test_public_page_does_not_leak_guest_details(): void
    {
        $this->booking(['customer_name' => 'Secret Guest', 'customer_email' => 'secret@example.com', 'customer_phone' => '9999911111', 'notes' => 'private note']);
        $html = $this->get('/')->assertOk()->getContent();
        foreach (['Secret Guest', 'secret@example.com', '9999911111', 'private note'] as $needle) {
            $this->assertStringNotContainsString($needle, $html);
        }
        $this->assertStringNotContainsString('fake-secret', $html);
    }

    public function test_admin_pages_are_not_cached_and_headers_are_set(): void
    {
        $res = $this->get('/');
        $res->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString("frame-ancestors 'self'", $res->headers->get('Content-Security-Policy'));

        $this->actingAs(User::factory()->create())->get('/admin/dashboard')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_forms_carry_csrf_tokens(): void
    {
        $this->get('/')->assertSee('name="_token"', false);
        $this->get('/login')->assertSee('name="_token"', false);
        $this->actingAs(User::factory()->create())->get('/admin/settings')->assertSee('name="_token"', false);
    }

    public function test_search_input_is_not_injectable(): void
    {
        $this->booking();
        $this->actingAs(User::factory()->create());
        foreach (["' OR 1=1 --", '%" UNION SELECT password FROM users --', '<script>alert(1)</script>'] as $q) {
            $this->get('/admin/appointments?search=' . urlencode($q))->assertOk()->assertDontSee('<script>alert(1)</script>', false);
            $this->get('/admin/guests?search=' . urlencode($q))->assertOk();
        }
    }

    // ------------------------------------------------------------------ booking form

    public function test_bots_are_rejected(): void
    {
        Setting(['payment_enabled' => false]);
        $this->postJson('/book', $this->payload(['company_website' => 'http://spam.example']))->assertStatus(422);
        $this->postJson('/book', $this->payload(['_started' => Crypt::encryptString((string) now()->timestamp)]))->assertStatus(422); // instant
        $this->postJson('/book', $this->payload(['_started' => 'forged']))->assertStatus(422);
        $this->postJson('/book', array_diff_key($this->payload(), ['_started' => 1]))->assertStatus(422);
        $this->assertSame(0, Appointment::count());
    }

    public function test_server_side_validation_of_fields(): void
    {
        Setting(['payment_enabled' => false]);
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class); // many requests in a row; rate limits are tested separately
        $this->postJson('/book', $this->payload(['full_name' => '<script>alert(1)</script>']))->assertJsonValidationErrors('full_name');
        $this->postJson('/book', $this->payload(['phone' => 'call me maybe']))->assertJsonValidationErrors('phone');
        $this->postJson('/book', $this->payload(['email' => 'not-an-email']))->assertJsonValidationErrors('email');
        $this->postJson('/book', $this->payload(['appointment_date' => now()->subDay()->toDateString()]))->assertJsonValidationErrors('appointment_date');
        $this->postJson('/book', $this->payload(['appointment_date' => now()->addYears(2)->toDateString()]))->assertJsonValidationErrors('appointment_date');
        $this->postJson('/book', $this->payload(['appointment_time' => '25:99 XM']))->assertJsonValidationErrors('appointment_time');
        $this->postJson('/book', $this->payload(['service_id' => 9999]))->assertJsonValidationErrors('service_id');
        $this->assertSame(0, Appointment::count());
    }

    public function test_only_real_open_slots_can_be_booked(): void
    {
        Setting(['payment_enabled' => false]);
        $date = now()->addDays(2);
        // Not on the schedule at all.
        $this->postJson('/book', $this->payload(['appointment_time' => '03:15 AM']))->assertStatus(422);
        // Switched off for that weekday.
        WeeklySchedule::where('day_of_week', $date->format('l'))->where('time_slot', '10:00 AM')->update(['is_active' => false]);
        $this->postJson('/book', $this->payload())->assertStatus(422);
        WeeklySchedule::query()->update(['is_active' => true]);
        // Blocked by the studio for that date.
        UnavailableSlot::create(['date' => $date->toDateString(), 'time_slot' => '10:00 AM']);
        $this->postJson('/book', $this->payload())->assertStatus(422);
        $this->assertSame(0, Appointment::count());
    }

    public function test_no_double_booking(): void
    {
        Setting(['payment_enabled' => false]);
        $this->postJson('/book', $this->payload())->assertOk();
        $this->postJson('/book', $this->payload(['email' => 'second@example.com']))->assertStatus(409);
        $this->postJson('/book', $this->payload())->assertStatus(409); // same person, pay-later: no duplicate either
        $this->assertSame(1, Appointment::count());
    }

    public function test_checkout_hold_retry_reuses_booking_and_expired_hold_frees_slot(): void
    {
        $this->fakeRazorpay();
        $first = $this->postJson('/book', $this->payload())->assertOk()->json('appointment_id');
        $again = $this->postJson('/book', $this->payload())->assertOk()->json('appointment_id');
        $this->assertSame($first, $again);
        $this->assertSame(1, Appointment::count());
        $this->assertNotNull(Appointment::find($first)->hold_expires_at);

        // Someone else is blocked while the hold is live...
        $this->postJson('/book', $this->payload(['email' => 'b@example.com']))->assertStatus(409);
        // ...but not once it has expired.
        Appointment::whereKey($first)->update(['hold_expires_at' => now()->subMinute()]);
        $this->postJson('/book', $this->payload(['email' => 'b@example.com']))->assertOk();

        $this->artisan('bookings:release-holds')->assertSuccessful();
        $this->assertSame('cancelled', Appointment::find($first)->status);
    }

    public function test_booking_endpoint_is_rate_limited(): void
    {
        Setting(['payment_enabled' => false]);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/book', $this->payload(['appointment_time' => '03:15 AM']));
        }
        $this->postJson('/book', $this->payload())->assertStatus(429);
    }

    // ------------------------------------------------------------------ payment verification

    public function test_payment_is_only_accepted_for_the_matching_booking_and_amount(): void
    {
        $cheap = $this->booking();
        $order = ['id' => 'order_TEST123', 'receipt' => 'rcpt_' . $cheap->id, 'amount' => 8000000];
        $payment = ['order_id' => 'order_TEST123', 'status' => 'captured'];

        // Replay a valid payment onto a different booking: receipt mismatch.
        $victim = $this->booking(['appointment_time' => '11:00 AM']);
        $this->fakeRazorpay($order, $payment);
        $this->get($this->verifyUrl($victim))->assertRedirect(route('booking.index'));
        $this->assertSame('unpaid', $victim->fresh()->payment_status);

        // Wrong amount.
        $this->fakeRazorpay(['amount' => 100] + $order, $payment);
        $this->get($this->verifyUrl($cheap))->assertRedirect(route('booking.index'));
        $this->assertSame('unpaid', $cheap->fresh()->payment_status);

        // Payment not completed.
        $this->fakeRazorpay($order, ['status' => 'failed'] + $payment);
        $this->get($this->verifyUrl($cheap))->assertRedirect(route('booking.index'));

        // Forged signature.
        $this->fakeRazorpay($order, $payment, badSignature: true);
        $this->get($this->verifyUrl($cheap))->assertRedirect(route('booking.index'))->assertSessionHas('error');
        $this->assertSame('unpaid', $cheap->fresh()->payment_status);

        // Malformed parameters never reach Razorpay.
        $this->get('/payment/verify?appointment_id=' . $cheap->id . '&razorpay_payment_id=x&razorpay_order_id=y&razorpay_signature=z')
            ->assertRedirect(route('booking.index'));

        // The genuine one.
        $this->fakeRazorpay($order, $payment);
        $res = $this->get($this->verifyUrl($cheap));
        $this->assertStringContainsString('/confirmation/' . $cheap->id . '?', $res->headers->get('Location'));
        $this->assertStringContainsString('signature=', $res->headers->get('Location'));
        $this->assertSame('paid', $cheap->fresh()->payment_status);
        $this->assertSame('confirmed', $cheap->fresh()->status);
    }

    public function test_verify_does_not_leak_confirmation_of_paid_bookings(): void
    {
        $paid = $this->booking(['payment_status' => 'paid', 'status' => 'confirmed']);
        $this->fakeRazorpay([], [], badSignature: true);
        $res = $this->get($this->verifyUrl($paid));
        $res->assertRedirect(route('booking.index'));
    }

    // ------------------------------------------------------------------ audit log

    public function test_admin_actions_are_audited_without_secrets(): void
    {
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        $a = $this->booking();
        $this->actingAs($admin);
        $this->patch("/admin/appointments/{$a->id}/status", ['status' => 'cancelled']);
        $this->post('/admin/settings/payment', ['payment_enabled' => '1', 'razorpay_key_id' => 'rzp_test_AUD1', 'razorpay_key_secret' => 'TOPSECRET-VALUE']);
        $this->post('/admin/settings/mail', ['mail_enabled' => '1', 'mail_host' => 'smtp.example.com', 'mail_port' => 465, 'mail_encryption' => 'ssl',
            'mail_username' => 'u@example.com', 'mail_password' => 'MAILPASS-VALUE', 'mail_from_address' => 'u@example.com']);

        $log = implode("\n", array_map('file_get_contents', glob(storage_path('logs/test-audit*.log'))));
        $this->assertStringContainsString('booking.status', $log);
        $this->assertStringContainsString('boss@example.com', $log);
        $this->assertStringContainsString('settings.payment', $log);
        $this->assertStringNotContainsString('TOPSECRET-VALUE', $log);
        $this->assertStringNotContainsString('MAILPASS-VALUE', $log);
    }

    public function test_test_login_hint_only_shows_locally(): void
    {
        $this->app['env'] = 'local';
        $this->get('/login')->assertOk()->assertSee('Test login (local only)');
        $this->app['env'] = 'production';
        $this->get('/login')->assertOk()->assertDontSee('Test login')->assertDontSee('admin@gmail.com');
    }
}

/** Small helper for readability in these tests. */
function Setting(array $values): void
{
    \App\Models\Setting::first()->update($values);
    PaymentGateway::reset();
}
