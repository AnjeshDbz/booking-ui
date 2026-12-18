<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\User;
use App\Models\WeeklySchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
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

    public function test_admin_pages_require_login(): void
    {
        foreach (['dashboard', 'appointments', 'calendar', 'guests', 'services', 'timeslots', 'payments', 'settings'] as $page) {
            $this->get("/admin/{$page}")->assertRedirect('/login');
        }
    }

    public function test_login_page_renders(): void
    {
        $this->get('/login')->assertOk()->assertSee('Welcome');
    }

    public function test_every_admin_page_renders_with_data(): void
    {
        $this->booking();
        $this->booking(['customer_name' => 'Ravi Naik', 'customer_email' => 'ravi@example.com', 'status' => 'confirmed', 'payment_status' => 'paid', 'appointment_date' => now()->toDateString()]);
        $this->booking(['status' => 'completed', 'appointment_date' => now()->subDays(3)->toDateString(), 'notes' => 'Bring the lapel mics']);
        $this->booking(['status' => 'cancelled']);
        // Same slot as the first booking: calendar must lay these out side by side.
        $this->booking(['customer_name' => 'Overlap Guest', 'customer_email' => 'o@example.com']);

        $this->actingAs($this->admin);

        $this->get('/admin/dashboard')->assertOk()->assertSee('Upcoming sessions')->assertSee('Needs attention')->assertSee('Asha Patil');
        $this->get('/admin/appointments')->assertOk()->assertSee('Booking management')->assertSee('Completed');
        $this->get('/admin/appointments?status=completed')->assertOk()->assertSee('Asha Patil');
        $this->get('/admin/appointments?search=ravi')->assertOk()->assertSee('Ravi Naik')->assertSee('of 1</span>', false);
        $this->get('/admin/calendar')->assertOk()->assertSee('Overlap Guest')->assertSee('ev-pending', false);
        $this->get('/admin/calendar?date=' . now()->addWeeks(3)->toDateString())->assertOk()->assertSee('No sessions this week');
        $this->get('/admin/guests')->assertOk()->assertSee('asha@example.com');
        $this->get('/admin/guests?guest=asha@example.com')->assertOk()->assertSee('Booking history')->assertSee('New podcast booking');
        $this->get('/admin/services')->assertOk()->assertSee('Startup Stories');
        $this->get('/admin/timeslots?day=Tuesday')->assertOk()->assertSee('Tuesday');
        $this->get('/admin/payments')->assertOk()->assertSee('Awaiting payment');
        $this->get('/admin/settings')->assertOk()->assertSee('Business details');
    }

    public function test_empty_states_render(): void
    {
        $this->actingAs($this->admin);
        $this->get('/admin/dashboard')->assertOk()->assertSee('Nothing on the calendar');
        $this->get('/admin/appointments')->assertOk()->assertSee('No bookings yet');
        $this->get('/admin/guests')->assertOk()->assertSee('No customers yet');
        $this->get('/admin/payments')->assertOk()->assertSee('No payments found');
    }

    public function test_status_workflow_including_completed(): void
    {
        $a = $this->booking();
        $this->actingAs($this->admin);

        foreach (['confirmed', 'completed', 'cancelled', 'pending'] as $status) {
            $this->patch("/admin/appointments/{$a->id}/status", ['status' => $status])->assertRedirect();
            $this->assertSame($status, $a->fresh()->status);
        }
        $this->patch("/admin/appointments/{$a->id}/status", ['status' => 'bogus'])->assertSessionHasErrors('status');
    }

    public function test_payment_status_updates(): void
    {
        $a = $this->booking();
        $this->actingAs($this->admin);
        $this->patch("/admin/payments/{$a->id}/status", ['payment_status' => 'paid'])->assertRedirect();
        $this->assertSame('paid', $a->fresh()->payment_status);
        $this->patch("/admin/payments/{$a->id}/status", ['payment_status' => 'refunded'])->assertRedirect();
        $this->assertSame('refunded', $a->fresh()->payment_status);
    }

    public function test_create_booking_with_notes_and_clash_warning(): void
    {
        $this->actingAs($this->admin);
        $payload = [
            '_form' => 'create',
            'service_id' => $this->service->id,
            'customer_name' => 'Meera Joshi',
            'customer_email' => 'meera@example.com',
            'customer_phone' => '9811111111',
            'appointment_date' => '2027-01-10',
            'appointment_time' => '11:00 AM',
            'status' => 'confirmed',
            'notes' => 'Topic: Marathi theatre',
        ];

        $this->post('/admin/appointments/manual', $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appointments', ['customer_email' => 'meera@example.com', 'notes' => 'Topic: Marathi theatre']);

        // Same slot again → warned, not saved.
        $this->post('/admin/appointments/manual', array_merge($payload, ['customer_email' => 'x@example.com']))
            ->assertSessionHasErrors('appointment_time')->assertSessionHas('clash', true);
        $this->assertDatabaseMissing('appointments', ['customer_email' => 'x@example.com']);

        // "Book anyway" → saved.
        $this->post('/admin/appointments/manual', array_merge($payload, ['customer_email' => 'x@example.com', 'allow_clash' => 1]))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appointments', ['customer_email' => 'x@example.com']);

        // Validation errors reopen the modal with messages.
        $this->post('/admin/appointments/manual', ['_form' => 'create'])->assertSessionHasErrors(['customer_name', 'customer_email', 'service_id']);
        $this->withSession(['errors' => (new \Illuminate\Support\ViewErrorBag)->put('default', new \Illuminate\Support\MessageBag(['customer_name' => 'The customer name field is required.'])), '_old_input' => ['_form' => 'create']])
            ->get('/admin/appointments')->assertSee('modal-backdrop open', false)->assertSee('The customer name field is required.');
    }

    public function test_edit_reschedules_booking(): void
    {
        $a = $this->booking();
        $other = $this->booking(['customer_email' => 'b@example.com', 'appointment_time' => '02:00 PM']);
        $this->actingAs($this->admin);

        $data = [
            '_form' => 'edit', '_id' => $a->id,
            'service_id' => $this->service->id,
            'customer_name' => 'Asha P.',
            'customer_email' => 'asha@example.com',
            'customer_phone' => '9800000000',
            'appointment_date' => $a->appointment_date,
            'appointment_time' => '02:00 PM',
            'status' => 'confirmed',
            'notes' => 'Moved to afternoon',
        ];
        // Clashes with $other.
        $this->put("/admin/appointments/{$a->id}", $data)->assertSessionHasErrors('appointment_time');
        // Keeping its own slot is not a clash.
        $this->put("/admin/appointments/{$a->id}", array_merge($data, ['appointment_time' => '10:00 AM']))->assertSessionHasNoErrors();
        $this->assertSame('Asha P.', $a->fresh()->customer_name);
        $this->assertSame('Moved to afternoon', $a->fresh()->notes);
        $this->assertSame('confirmed', $a->fresh()->status);
    }

    public function test_delete_booking(): void
    {
        $a = $this->booking();
        $this->actingAs($this->admin)->delete("/admin/appointments/{$a->id}")->assertRedirect();
        $this->assertDatabaseMissing('appointments', ['id' => $a->id]);
    }

    public function test_services_crud(): void
    {
        $this->actingAs($this->admin);
        $this->post('/admin/services', ['name' => 'Tech Talk', 'duration' => 30, 'price' => 1499.50])->assertSessionHasNoErrors();
        $svc = Service::where('name', 'Tech Talk')->firstOrFail();
        $this->put("/admin/services/{$svc->id}", ['name' => 'Tech Talk Weekly', 'duration' => 40, 'price' => 2000])->assertSessionHasNoErrors();
        $this->assertSame('Tech Talk Weekly', $svc->fresh()->name);
        $this->delete("/admin/services/{$svc->id}")->assertRedirect();
        $this->assertDatabaseMissing('services', ['id' => $svc->id]);

        // A service with bookings is protected.
        $this->booking();
        $this->delete("/admin/services/{$this->service->id}")->assertSessionHasErrors('service');
    }

    public function test_time_slots_validation_toggle_and_delete(): void
    {
        $this->actingAs($this->admin);
        $this->post('/admin/timeslots', ['day_of_week' => 'Monday', 'time' => 'abc', 'ampm' => 'AM'])->assertSessionHasErrors('time');
        $this->post('/admin/timeslots', ['day_of_week' => 'Monday', 'time' => '7:15', 'ampm' => 'PM'])->assertSessionHasNoErrors();
        $slot = WeeklySchedule::where('day_of_week', 'Monday')->where('time_slot', '07:15 PM')->firstOrFail();
        // Duplicate rejected.
        $this->post('/admin/timeslots', ['day_of_week' => 'Monday', 'time' => '07:15', 'ampm' => 'PM'])->assertSessionHasErrors('time');

        $this->postJson("/admin/timeslots/toggle/{$slot->id}")->assertOk()->assertJson(['is_active' => false]);
        $this->delete("/admin/timeslots/{$slot->id}")->assertRedirect();
        $this->assertDatabaseMissing('weekly_schedules', ['id' => $slot->id]);
    }

    public function test_settings_update(): void
    {
        $this->actingAs($this->admin)->post('/admin/settings', [
            'business_name' => 'In A Swank Way!',
            'business_email' => 'hello@example.com',
            'business_phone' => '9822222222',
            'currency_symbol' => '₹',
            'opening_time' => '10:00 AM',
            'closing_time' => '07:00 PM',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('settings', ['business_name' => 'In A Swank Way!']);
        $this->get('/admin/dashboard')->assertSee('In A Swank Way!');
    }

    public function test_removed_category_routes_are_gone(): void
    {
        $this->actingAs($this->admin)->post('/admin/categories', ['name' => 'x'])->assertNotFound();
    }

    public function test_pending_revenue_excludes_cancelled(): void
    {
        $this->booking(['status' => 'cancelled']);
        $this->booking(['customer_email' => 'z@example.com']);
        $this->actingAs($this->admin)->get('/admin/payments')
            ->assertViewHas('stats', fn ($s) => (float) $s['pending_revenue'] === 80000.0);
    }

    public function test_public_booking_page_still_renders(): void
    {
        $this->get('/')->assertOk()->assertSee('Startup Stories')
            ->assertSee('Which show are you booking?')->assertSee('Review &amp; pay', false)
            ->assertSee('name="service_id"', false)->assertSee('name="full_name"', false)
            ->assertSee('id="selectedDateInput"', false)->assertSee('checkout.razorpay.com', false)
            ->assertDontSee('View Admin');
    }

    public function test_public_booking_validation_returns_json_errors(): void
    {
        $this->postJson('/book', ['_started' => \Illuminate\Support\Facades\Crypt::encryptString((string) now()->subMinute()->timestamp)])->assertStatus(422)->assertJsonValidationErrors(['service_id', 'full_name', 'email', 'phone', 'appointment_date', 'appointment_time']);
    }

    public function test_confirmation_page_renders(): void
    {
        $a = $this->booking(['payment_status' => 'paid', 'status' => 'confirmed']);
        $this->get("/confirmation/{$a->id}")->assertForbidden(); // unsigned link: no access
        $this->get($a->confirmationUrl())->assertOk()->assertSee('booked.')->assertSee('Startup Stories')->assertDontSee('confirmation email');
    }
}
