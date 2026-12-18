<?php

namespace Tests\Feature;

use App\Mail\AdminBookingAlert;
use App\Mail\AppointmentNotification;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Support\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BookingEmailTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        PaymentGateway::reset();
        Setting::first()->update(['business_name' => 'In A Swank Way!', 'business_email' => 'studio@example.com', 'currency_symbol' => '₹']);
        $this->admin = User::factory()->create();
        $this->service = Service::create(['name' => 'Startup Stories', 'price' => 80000, 'duration' => 45]);
    }

    private function booking(array $attrs = []): Appointment
    {
        return Appointment::create(array_merge([
            'service_id' => $this->service->id,
            'customer_name' => 'Asha Patil',
            'customer_email' => 'asha@example.com',
            'customer_phone' => '9800000000',
            'appointment_date' => now()->addDay()->toDateString(),
            'appointment_time' => '10:00 AM',
            'status' => 'pending',
        ], $attrs));
    }

    public function test_pay_later_booking_emails_guest_and_admin(): void
    {
        Mail::fake();
        Setting::first()->update(['payment_enabled' => false]);

        $this->postJson('/book', [
            '_started' => \Illuminate\Support\Facades\Crypt::encryptString((string) now()->subMinute()->timestamp),
            'service_id' => $this->service->id, 'full_name' => 'Asha Patil', 'email' => 'asha@example.com',
            'phone' => '9800000000', 'appointment_date' => now()->addDay()->toDateString(), 'appointment_time' => '10:00 AM',
        ])->assertOk();

        Mail::assertSent(AppointmentNotification::class, fn ($m) => $m->hasTo('asha@example.com') && $m->type === 'created');
        Mail::assertSent(AdminBookingAlert::class, fn ($m) => $m->hasTo('studio@example.com'));
    }

    public function test_status_changes_email_the_guest_once(): void
    {
        Mail::fake();
        $a = $this->booking();
        $this->actingAs($this->admin);

        $this->patch("/admin/appointments/{$a->id}/status", ['status' => 'confirmed']);
        $this->patch("/admin/appointments/{$a->id}/status", ['status' => 'confirmed']); // unchanged: no second email
        $this->patch("/admin/appointments/{$a->id}/status", ['status' => 'completed']);
        $this->patch("/admin/appointments/{$a->id}/status", ['status' => 'pending']);   // reopen: no email

        Mail::assertSent(AppointmentNotification::class, 2);
        Mail::assertSent(AppointmentNotification::class, fn ($m) => $m->type === 'confirmed');
        Mail::assertSent(AppointmentNotification::class, fn ($m) => $m->type === 'completed');
    }

    public function test_reject_sends_cancelled_email(): void
    {
        Mail::fake();
        $a = $this->booking();
        $this->actingAs($this->admin)->patch("/admin/appointments/{$a->id}/status", ['status' => 'cancelled'])
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'mail'));
        Mail::assertSent(AppointmentNotification::class, fn ($m) => $m->type === 'cancelled');
    }

    public function test_manual_booking_respects_notify_checkbox(): void
    {
        Mail::fake();
        $this->actingAs($this->admin);
        $data = [
            '_form' => 'create', 'service_id' => $this->service->id, 'customer_name' => 'Meera Joshi',
            'customer_email' => 'meera@example.com', 'customer_phone' => '9811111111',
            'appointment_date' => '2027-01-10', 'appointment_time' => '11:00 AM', 'status' => 'confirmed',
        ];
        $this->post('/admin/appointments/manual', $data);
        Mail::assertNothingSent();

        $this->post('/admin/appointments/manual', array_merge($data, ['appointment_time' => '12:00 PM', 'notify_guest' => '1']));
        Mail::assertSent(AppointmentNotification::class, fn ($m) => $m->hasTo('meera@example.com') && $m->type === 'confirmed');
    }

    public function test_edit_with_notify_sends_updated_email(): void
    {
        Mail::fake();
        $a = $this->booking(['status' => 'confirmed']);
        $this->actingAs($this->admin)->put("/admin/appointments/{$a->id}", [
            '_form' => 'edit', '_id' => $a->id, 'service_id' => $this->service->id, 'customer_name' => 'Asha Patil',
            'customer_email' => 'asha@example.com', 'customer_phone' => '9800000000',
            'appointment_date' => now()->addDays(2)->toDateString(), 'appointment_time' => '02:00 PM',
            'status' => 'confirmed', 'notify_guest' => '1',
        ])->assertSessionHasNoErrors();
        Mail::assertSent(AppointmentNotification::class, fn ($m) => $m->type === 'updated');
    }

    public function test_emails_render_with_brand_and_calendar_invite(): void
    {
        $a = $this->booking(['status' => 'confirmed', 'payment_status' => 'paid']);

        $confirmed = new AppointmentNotification($a, 'confirmed');
        $confirmed->assertSeeInHtml('booked.')->assertSeeInHtml('Startup Stories')->assertSeeInHtml('₹80,000')
            ->assertSeeInHtml('in a swank way!')->assertSeeInText('Startup Stories');
        $this->assertStringContainsString('You’re booked: Startup Stories', $confirmed->envelope()->subject);
        $this->assertCount(1, $confirmed->attachments());

        $this->assertCount(0, (new AppointmentNotification($a, 'cancelled'))->attachments());
        foreach (['created', 'cancelled', 'completed', 'updated'] as $type) {
            (new AppointmentNotification($a, $type))->assertSeeInHtml('Asha');
        }
        (new AdminBookingAlert($a))->assertSeeInHtml('Asha Patil')->assertSeeInHtml('Open in dashboard');
    }

    public function test_mail_failure_does_not_break_the_booking(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));
        $a = $this->booking();
        $this->actingAs($this->admin)->patch("/admin/appointments/{$a->id}/status", ['status' => 'confirmed'])
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'could not be sent'));
        $this->assertSame('confirmed', $a->fresh()->status);
    }

    public function test_settings_shows_email_card_and_test_mail(): void
    {
        Mail::fake();
        $this->actingAs($this->admin)->get('/admin/settings')->assertOk()->assertSee('Email (SMTP)')->assertSee('Send test email');
        $this->postJson('/admin/settings/mail/test')->assertOk()->assertJson(['ok' => true]);
        Mail::assertSent(AppointmentNotification::class, fn ($m) => $m->hasTo('studio@example.com'));
    }
}
