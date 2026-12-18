<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Support\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PaymentSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        PaymentGateway::reset();
        config(['services.razorpay.key' => null, 'services.razorpay.secret' => null]); // ignore any .env keys
        $this->admin = User::factory()->create();
        $this->service = Service::create(['name' => 'Startup Stories', 'price' => 80000, 'duration' => 45]);
    }

    private function bookingPayload(): array
    {
        return [
            'service_id' => $this->service->id,
            'full_name' => 'Asha Patil',
            'email' => 'asha@example.com',
            'phone' => '9800000000',
            'appointment_date' => now()->addDay()->toDateString(),
            'appointment_time' => '10:00 AM',
            '_started' => \Illuminate\Support\Facades\Crypt::encryptString((string) now()->subMinute()->timestamp),
        ];
    }

    public function test_settings_page_shows_payment_gateway_card(): void
    {
        $this->actingAs($this->admin)->get('/admin/settings')
            ->assertOk()->assertSee('Payment gateway')->assertSee('Accept online payments')->assertSee('Razorpay');
    }

    public function test_keys_are_saved_encrypted_and_never_shown(): void
    {
        $this->actingAs($this->admin)->post('/admin/settings/payment', [
            'payment_enabled' => '1',
            'razorpay_key_id' => 'rzp_test_AbC123',
            'razorpay_key_secret' => 'supersecretvalue9876',
        ])->assertSessionHasNoErrors();

        $raw = DB::table('settings')->value('razorpay_key_secret');
        $this->assertNotEmpty($raw);
        $this->assertStringNotContainsString('supersecretvalue9876', $raw);

        $this->assertSame('rzp_test_AbC123', PaymentGateway::keyId());
        $this->assertSame('supersecretvalue9876', PaymentGateway::secret());
        $this->assertSame('test', PaymentGateway::mode());
        $this->assertSame('dashboard', PaymentGateway::source());

        $this->actingAs($this->admin)->get('/admin/settings')
            ->assertSee('rzp_test_AbC123')->assertSee('9876')->assertDontSee('supersecretvalue9876')->assertSee('Test keys');
    }

    public function test_blank_secret_keeps_existing_one(): void
    {
        $this->actingAs($this->admin);
        $this->post('/admin/settings/payment', ['payment_enabled' => '1', 'razorpay_key_id' => 'rzp_live_X1', 'razorpay_key_secret' => 'first-secret']);
        $this->post('/admin/settings/payment', ['payment_enabled' => '1', 'razorpay_key_id' => 'rzp_live_X1', 'razorpay_key_secret' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame('first-secret', PaymentGateway::secret());
        $this->assertSame('live', PaymentGateway::mode());
    }

    public function test_key_validation(): void
    {
        $this->actingAs($this->admin);
        $this->post('/admin/settings/payment', ['razorpay_key_id' => 'not-a-key', 'razorpay_key_secret' => 'x'])
            ->assertSessionHasErrors('razorpay_key_id');
        // New key ID without its secret.
        $this->post('/admin/settings/payment', ['payment_enabled' => '1', 'razorpay_key_id' => 'rzp_test_New1'])
            ->assertSessionHasErrors('razorpay_key_secret');
    }

    public function test_clear_keys(): void
    {
        $this->actingAs($this->admin);
        $this->post('/admin/settings/payment', ['payment_enabled' => '1', 'razorpay_key_id' => 'rzp_test_A1', 'razorpay_key_secret' => 's']);
        $this->post('/admin/settings/payment', ['payment_enabled' => '1', 'clear_keys' => '1'])->assertSessionHasNoErrors();
        $this->assertNull(PaymentGateway::keyId());
        $this->assertFalse(PaymentGateway::configured());
    }

    public function test_env_keys_are_used_as_fallback(): void
    {
        config(['services.razorpay.key' => 'rzp_live_FromEnv', 'services.razorpay.secret' => 'envsecret']);
        $this->assertSame('rzp_live_FromEnv', PaymentGateway::keyId());
        $this->assertSame('env', PaymentGateway::source());
        $this->assertTrue(PaymentGateway::active());
    }

    public function test_payments_off_books_without_payment(): void
    {
        Setting::first()->update(['payment_enabled' => false]);

        $this->get('/')->assertOk()->assertSee('Send booking request')->assertDontSee('checkout.razorpay.com', false);

        $res = $this->postJson('/book', $this->bookingPayload())->assertOk()->assertJsonStructure(['appointment_id', 'redirect']);
        $a = Appointment::findOrFail($res->json('appointment_id'));
        $this->assertSame('pending', $a->status);
        $this->assertSame('unpaid', $a->payment_status);

        $this->get($res->json('redirect'))->assertOk()->assertSee('We’ll be in touch to confirm');
    }

    public function test_payments_on_without_keys_refuses_and_creates_nothing(): void
    {
        $this->postJson('/book', $this->bookingPayload())->assertStatus(503)->assertJsonStructure(['message']);
        $this->assertSame(0, Appointment::count());
    }

    public function test_test_connection_without_keys(): void
    {
        $this->actingAs($this->admin)->postJson('/admin/settings/payment/test')->assertStatus(422)->assertJson(['ok' => false]);
    }

    public function test_business_settings_still_save_separately(): void
    {
        $this->actingAs($this->admin)->post('/admin/settings/payment', ['payment_enabled' => '1', 'razorpay_key_id' => 'rzp_test_K', 'razorpay_key_secret' => 'keep-me']);
        $this->post('/admin/settings', [
            'business_name' => 'In A Swank Way!', 'business_email' => 'hi@example.com', 'business_phone' => '9822222222',
            'currency_symbol' => '₹', 'opening_time' => '10:00 AM', 'closing_time' => '07:00 PM',
        ])->assertSessionHasNoErrors();
        $this->assertSame('keep-me', PaymentGateway::secret());
    }
}
