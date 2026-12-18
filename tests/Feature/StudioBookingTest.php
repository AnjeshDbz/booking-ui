<?php

namespace Tests\Feature;

use App\Mail\StudioBookingAlert;
use App\Mail\StudioBookingNotification;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Studio;
use App\Models\StudioBooking;
use App\Models\StudioClosure;
use App\Models\User;
use App\Support\StudioAvailability;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudioBookingTest extends TestCase
{
    use RefreshDatabase;

    private Studio $studio;
    private string $date;   // a Wednesday, 10 days ahead, studio-local

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Setting::first()->update(['business_email' => 'studio-owner@example.com', 'currency_symbol' => '₹']);
        $this->studio = Studio::where('name', 'Studio A')->firstOrFail(); // seeded by the migration (Mon–Sat 09–21)
        $this->studio->update(['is_active' => true, 'hourly_rate' => 2000, 'buffer_minutes' => 30, 'slot_interval' => 30, 'durations' => [60, 120, 240]]);
        $this->date = now('Asia/Kolkata')->addDays(10)->next(Carbon::WEDNESDAY)->toDateString();
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'studio_id' => $this->studio->id, 'date' => $this->date, 'start' => '10:00', 'duration' => 120,
            'full_name' => 'Meera Joshi', 'email' => 'meera@example.com', 'phone' => '+91 98200 11111', 'company' => 'Joshi Media',
            'recording_requirements' => 'Video podcast, 3 people', 'equipment_requirements' => '3 cameras', 'notes' => 'Need parking',
            '_started' => Crypt::encryptString((string) now()->subMinute()->timestamp),
        ], $over);
    }

    private function book(array $over = []): StudioBooking
    {
        $start = StudioAvailability::toUtc($over['date'] ?? $this->date, $over['start'] ?? '10:00');
        $mins = $over['duration'] ?? 120;

        return StudioBooking::create([
            'studio_id' => $this->studio->id, 'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes($mins), 'duration_minutes' => $mins,
            'customer_name' => $over['name'] ?? 'Existing Guest', 'customer_email' => $over['email'] ?? 'existing@example.com', 'customer_phone' => '9800000000',
            'hourly_rate' => 2000, 'total_price' => 2000 * $mins / 60, 'status' => $over['status'] ?? 'confirmed',
        ]);
    }

    // ------------------------------------------------------------------ public flow

    public function test_studio_page_renders_with_five_steps(): void
    {
        $this->get('/studio')->assertOk()
            ->assertSee('Studio A')->assertSee('Choose your studio.')->assertSee('Requirements')->assertSee('Review')
            ->assertSee('name="_started"', false)->assertSee('company_website', false);
    }

    public function test_inactive_studios_are_hidden_and_not_bookable(): void
    {
        $this->studio->update(['is_active' => false]);
        $this->get('/studio')->assertOk()->assertDontSee('Choose your studio.');
        $this->getJson('/studio/availability?studio=' . $this->studio->id . '&duration=120&date=' . $this->date)->assertNotFound();
        $this->postJson('/studio/book', $this->payload())->assertStatus(422);
        $this->assertSame(0, StudioBooking::count());
    }

    public function test_full_booking_request_flow(): void
    {
        $res = $this->postJson('/studio/book', $this->payload())->assertOk()->assertJsonStructure(['reference', 'redirect']);
        $b = StudioBooking::firstOrFail();

        $this->assertMatchesRegularExpression('/^ST-[A-Z0-9]{6}$/', $b->reference);
        $this->assertSame('pending', $b->status);
        $this->assertSame(120, $b->duration_minutes);
        $this->assertSame('4000.00', (string) $b->total_price);
        $this->assertSame('10:00', $b->localStart()->format('H:i'));
        $this->assertSame('04:30', $b->starts_at->format('H:i')); // stored UTC (IST −5:30)
        $this->assertSame('Joshi Media', $b->company);

        Mail::assertSent(StudioBookingNotification::class, fn ($m) => $m->hasTo('meera@example.com') && $m->type === 'received');
        Mail::assertSent(StudioBookingAlert::class, fn ($m) => $m->hasTo('studio-owner@example.com'));

        $this->get($res->json('redirect'))->assertOk()->assertSee($b->reference)->assertSee('Request')->assertSee('Video podcast');
    }

    public function test_confirmation_requires_signed_link(): void
    {
        $b = $this->book();
        $this->get('/studio/booking/' . $b->reference)->assertForbidden();
        $other = $this->book(['start' => '15:00', 'email' => 'other@example.com']);
        $tampered = str_replace($b->reference, $other->reference, $b->confirmationUrl());
        $this->get($tampered)->assertForbidden();
        $this->get($b->confirmationUrl())->assertOk();
    }

    // ------------------------------------------------------------------ availability

    public function test_availability_respects_hours_duration_and_buffer(): void
    {
        $times = StudioAvailability::startTimes($this->studio->load('hours'), $this->date, 120);
        $this->assertSame('09:00', $times[0]);
        $this->assertSame('19:00', end($times)); // 19:00–21:00 is the last 2 h slot

        $this->book(['start' => '12:00', 'duration' => 120]); // 12:00–14:00, buffer 30 → busy 11:30–14:30
        $times = StudioAvailability::startTimes($this->studio->fresh('hours'), $this->date, 120);
        $this->assertContains('09:30', $times);      // ends 11:30 = buffer edge: OK
        $this->assertNotContains('10:00', $times);   // ends 12:00: inside buffer
        $this->assertNotContains('13:00', $times);   // overlaps
        $this->assertNotContains('14:00', $times);   // starts inside buffer
        $this->assertContains('14:30', $times);

        // API returns the same, only times (no guest data).
        $json = $this->getJson("/studio/availability?studio={$this->studio->id}&duration=120&date={$this->date}")->assertOk()->json();
        $this->assertSame($times, array_column($json['times'], 'value'));
        $this->assertStringNotContainsString('existing@example.com', json_encode($json));
    }

    public function test_closed_days_closures_notice_and_window(): void
    {
        $sunday = Carbon::parse($this->date, 'Asia/Kolkata')->next(Carbon::SUNDAY)->toDateString();
        $this->assertSame([], StudioAvailability::startTimes($this->studio->load('hours'), $sunday, 60));

        StudioClosure::create(['studio_id' => $this->studio->id,
            'starts_at' => StudioAvailability::toUtc($this->date, '00:00'), 'ends_at' => StudioAvailability::toUtc($this->date, '23:59')]);
        $this->assertSame([], StudioAvailability::startTimes($this->studio->fresh('hours'), $this->date, 60));

        $tooFar = now('Asia/Kolkata')->addDays(200)->toDateString();
        $this->assertSame([], StudioAvailability::startTimes($this->studio->fresh('hours'), $tooFar, 60));

        $month = $this->getJson('/studio/availability?studio=' . $this->studio->id . '&duration=60&month=' . substr($this->date, 0, 7))->assertOk()->json('days');
        $this->assertFalse($month[$this->date]);
    }

    public function test_past_times_and_minimum_notice_in_studio_timezone(): void
    {
        $this->studio->update(['min_notice_hours' => 2]);
        $this->travelTo(Carbon::parse($this->date . ' 11:10', 'Asia/Kolkata')->utc());
        $times = StudioAvailability::startTimes($this->studio->fresh('hours'), $this->date, 60);
        $this->assertNotContains('13:00', $times); // < 2 h notice
        $this->assertSame('13:30', $times[0]);
    }

    public function test_server_rejects_overlap_even_if_client_sends_it(): void
    {
        $this->book(['start' => '10:00', 'duration' => 120]);
        $this->postJson('/studio/book', $this->payload(['start' => '11:00', 'email' => 'x@example.com']))->assertStatus(409)->assertJsonValidationErrors('start');
        $this->postJson('/studio/book', $this->payload(['start' => '12:00', 'email' => 'x@example.com']))->assertStatus(409); // buffer
        $this->postJson('/studio/book', $this->payload(['start' => '10:15', 'email' => 'x@example.com']))->assertStatus(409); // off-grid
        $this->postJson('/studio/book', $this->payload(['duration' => 90, 'start' => '15:00']))->assertStatus(422)->assertJsonValidationErrors('duration'); // not offered
        $this->assertSame(1, StudioBooking::count());

        // Cancelled bookings free the time.
        StudioBooking::query()->update(['status' => 'cancelled']);
        $this->postJson('/studio/book', $this->payload(['start' => '11:00']))->assertOk();
    }

    public function test_validation_and_spam(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->postJson('/studio/book', $this->payload(['company_website' => 'spam']))->assertStatus(422);
        $this->postJson('/studio/book', $this->payload(['_started' => Crypt::encryptString((string) now()->timestamp)]))->assertStatus(422);
        $this->postJson('/studio/book', $this->payload(['full_name' => '<b>x</b>']))->assertJsonValidationErrors('full_name');
        $this->postJson('/studio/book', $this->payload(['phone' => 'abc']))->assertJsonValidationErrors('phone');
        $this->postJson('/studio/book', $this->payload(['email' => 'bad']))->assertJsonValidationErrors('email');
        $this->postJson('/studio/book', $this->payload(['start' => '25:00']))->assertJsonValidationErrors('start');
        $this->postJson('/studio/book', $this->payload(['notes' => str_repeat('a', 2001)]))->assertJsonValidationErrors('notes');
        $this->assertSame(0, StudioBooking::count());
    }

    public function test_booking_endpoint_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/studio/book', $this->payload(['start' => '25:00']));
        }
        $this->postJson('/studio/book', $this->payload())->assertStatus(429);
    }

    // ------------------------------------------------------------------ admin

    public function test_admin_pages_and_permissions(): void
    {
        $this->book();
        $this->get('/admin/studio-bookings')->assertRedirect('/login');

        $staff = User::factory()->staff()->create();
        $this->actingAs($staff)->get('/admin/studio-bookings')->assertOk()->assertSee('Existing Guest');
        $this->get('/admin/studios')->assertForbidden();
        $this->put('/admin/studios/' . $this->studio->id, ['name' => 'Hacked'])->assertForbidden();
        $b = StudioBooking::first();
        $this->patch("/admin/studio-bookings/{$b->id}/payment", ['payment_status' => 'paid'])->assertForbidden();
        $this->patch("/admin/studio-bookings/{$b->id}/status", ['status' => 'completed'])->assertRedirect();
        $this->assertSame('completed', $b->fresh()->status);

        $admin = User::factory()->create();
        $this->actingAs($admin)->get('/admin/studios')->assertOk()->assertSee('Opening hours')->assertSee('Closures');
        $this->get('/admin/dashboard')->assertOk()->assertSee('Studio bookings')->assertSee('type-studio', false);
        $this->get('/admin/calendar?date=' . $this->date . '&type=studio')->assertOk()->assertSee('ev-studio', false);
        $this->get('/admin/guests?guest=existing@example.com')->assertOk()->assertSee('1 studio', false);
    }

    public function test_admin_filters_and_search(): void
    {
        $this->book(['name' => 'Alpha Person']);
        $b2 = $this->book(['name' => 'Beta Person', 'start' => '15:00', 'status' => 'pending', 'email' => 'beta@example.com']);
        $this->actingAs(User::factory()->create());
        $this->get('/admin/studio-bookings?status=pending')->assertSee('Beta Person')->assertDontSee('Alpha Person');
        $this->get('/admin/studio-bookings?search=' . $b2->reference)->assertSee('Beta Person')->assertDontSee('Alpha Person');
        $this->get('/admin/studio-bookings?from=' . now()->addYears(2)->toDateString())->assertSee('No matching studio bookings');
    }

    public function test_admin_approve_reschedule_and_cancel(): void
    {
        $b = $this->book(['status' => 'pending']);
        $other = $this->book(['start' => '15:00', 'email' => 'o@example.com']);
        $this->actingAs(User::factory()->create());

        $this->patch("/admin/studio-bookings/{$b->id}/status", ['status' => 'confirmed']);
        Mail::assertSent(StudioBookingNotification::class, fn ($m) => $m->type === 'confirmed');

        $form = fn ($over) => array_merge(['studio_id' => $this->studio->id, 'date' => $this->date, 'start' => '10:00', 'duration' => 120,
            'customer_name' => 'Existing Guest', 'customer_email' => 'existing@example.com', 'customer_phone' => '9800000000', 'status' => 'confirmed'], $over);

        // Reschedule into the other booking (15:00–17:00, buffer) → refused.
        $this->put("/admin/studio-bookings/{$b->id}", $form(['start' => '14:00']))->assertSessionHasErrors('start');
        // Free time → OK, guest emailed "updated".
        $this->put("/admin/studio-bookings/{$b->id}", $form(['start' => '18:00', 'admin_notes' => 'Moved by phone', 'notify_guest' => '1']))->assertSessionHasNoErrors();
        $this->assertSame('18:00', $b->fresh()->localStart()->format('H:i'));
        Mail::assertSent(StudioBookingNotification::class, fn ($m) => $m->type === 'updated');

        // Editing notes only on an unchanged slot never trips the availability check.
        $this->put("/admin/studio-bookings/{$b->id}", $form(['start' => '18:00', 'admin_notes' => 'Bring snacks']))->assertSessionHasNoErrors();

        $this->patch("/admin/studio-bookings/{$b->id}/status", ['status' => 'cancelled']);
        $this->assertSame('cancelled', $b->fresh()->status);

        // Reopening is refused if someone took the time meanwhile.
        $this->book(['start' => '18:00', 'email' => 'new@example.com']);
        $this->patch("/admin/studio-bookings/{$b->id}/status", ['status' => 'pending'])->assertSessionHasErrors('status');
        $this->assertSame('cancelled', $b->fresh()->status);
    }

    public function test_admin_studio_setup_hours_and_closures(): void
    {
        $this->actingAs(User::factory()->create());
        $hours = [];
        foreach ([1, 2, 3, 4, 5] as $d) { $hours[$d] = ['open' => '1', 'opens_at' => '10:00', 'closes_at' => '18:00']; }
        $this->put('/admin/studios/' . $this->studio->id, [
            'name' => 'Studio A', 'hourly_rate' => 1500, 'durations' => [60, 180], 'buffer_minutes' => 0, 'slot_interval' => 60,
            'min_notice_hours' => 0, 'max_days_ahead' => 60, 'is_active' => '1', 'facilities' => "Booth\nCameras", 'hours' => $hours,
        ])->assertSessionHasNoErrors();
        $s = $this->studio->fresh('hours');
        $this->assertSame([60, 180], $s->allowedDurations());
        $this->assertSame(['Booth', 'Cameras'], $s->facilities);
        $this->assertSame('10:00', StudioAvailability::startTimes($s, $this->date, 60)[0]);
        $this->assertSame('17:00', last(StudioAvailability::startTimes($s, $this->date, 60)));

        // Close must be after open.
        $bad = $hours; $bad[1] = ['open' => '1', 'opens_at' => '18:00', 'closes_at' => '10:00'];
        $this->put('/admin/studios/' . $this->studio->id, ['name' => 'Studio A', 'hourly_rate' => 1, 'durations' => [60], 'buffer_minutes' => 0, 'slot_interval' => 60, 'min_notice_hours' => 0, 'max_days_ahead' => 60, 'hours' => $bad])
            ->assertSessionHasErrors('hours.1');

        $this->post('/admin/studios/' . $this->studio->id . '/closures', ['from_date' => $this->date, 'to_date' => $this->date, 'all_day' => '1', 'reason' => 'Maintenance'])->assertSessionHasNoErrors();
        $this->assertSame([], StudioAvailability::startTimes($this->studio->fresh('hours'), $this->date, 60));

        // A studio with bookings can't be deleted.
        $this->book(['date' => now('Asia/Kolkata')->addDays(3)->next(Carbon::MONDAY)->toDateString(), 'duration' => 60]);
        $this->delete('/admin/studios/' . $this->studio->id)->assertSessionHasErrors('studio');
    }

    public function test_photo_upload_is_validated_and_served_safely(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create());

        $this->post('/admin/studios/' . $this->studio->id . '/photos', ['photos' => [UploadedFile::fake()->create('shell.php', 10, 'application/x-php')]])->assertSessionHasErrors('photos.0');
        $this->post('/admin/studios/' . $this->studio->id . '/photos', ['photos' => [UploadedFile::fake()->create('fake.jpg', 10, 'image/jpeg')]])->assertSessionHasErrors();
        $this->assertSame([], $this->studio->fresh()->photos ?: []);

        // A genuine 800×600 PNG built by hand (GD isn't installed, so no fake()->image()).
        $chunk = fn ($type, $data) => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        $rows = str_repeat("\x00" . str_repeat("\xEF\xE2\xBD", 800), 600);
        $png = "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', 800, 600, 8, 2, 0, 0, 0)) . $chunk('IDAT', gzcompress($rows)) . $chunk('IEND', '');
        $this->post('/admin/studios/' . $this->studio->id . '/photos', ['photos' => [UploadedFile::fake()->createWithContent('room.png', $png)]])->assertSessionHasNoErrors();
        $file = $this->studio->fresh()->photos[0];
        $this->assertMatchesRegularExpression('/^[a-z0-9]{24}\.png$/', $file);
        $this->get(route('studio.photo', ['studio' => $this->studio->id, 'file' => $file]))->assertOk()
            ->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/studio/photos/' . $this->studio->id . '/' . str_repeat('a', 24) . '.png')->assertNotFound();
        $this->get('/studio/photos/' . $this->studio->id . '/..%2F..%2F.env')->assertNotFound();
    }

    // ------------------------------------------------------------------ independence

    public function test_podcast_and_studio_bookings_do_not_interfere(): void
    {
        $service = Service::create(['name' => 'Startup Stories', 'price' => 80000, 'duration' => 45]);
        Setting::first()->update(['payment_enabled' => false]);

        // Same date/time in both systems.
        $this->postJson('/book', [
            'service_id' => $service->id, 'full_name' => 'Pod Guest', 'email' => 'pod@example.com', 'phone' => '9820012345',
            'appointment_date' => $this->date, 'appointment_time' => '10:00 AM',
            '_started' => Crypt::encryptString((string) now()->subMinute()->timestamp),
        ])->assertOk();
        $this->postJson('/studio/book', $this->payload())->assertOk();

        $this->assertSame(1, Appointment::count());
        $this->assertSame(1, StudioBooking::count());

        // Cancelling one leaves the other untouched.
        $this->actingAs(User::factory()->create());
        $this->patch('/admin/studio-bookings/' . StudioBooking::first()->id . '/status', ['status' => 'cancelled']);
        $this->assertSame('pending', Appointment::first()->status);
        $this->assertSame('cancelled', StudioBooking::first()->status);
    }

    public function test_demo_data_command_and_switch_on_podcast_page(): void
    {
        $this->get('/')->assertOk()->assertSee('Studio booking')->assertSee(route('studio.index'), false);

        $this->artisan('studio:demo')->assertSuccessful();
        $this->assertSame(1, Studio::where('is_active', true)->count());
        $this->assertSame(7, Studio::where('name', 'Studio A')->first()->bookings()->count());
        $this->assertSame(7, StudioBooking::where('admin_notes', 'DEMO DATA')->count());
        $this->artisan('studio:demo')->assertSuccessful(); // re-run replaces, no duplicates
        $this->assertSame(7, StudioBooking::count());
        $this->get('/studio')->assertSee('Studio A')->assertDontSee('The Booth');

        $real = $this->book(['date' => now('Asia/Kolkata')->addDays(20)->next(Carbon::THURSDAY)->toDateString(), 'start' => '09:00']);
        $this->artisan('studio:demo --remove')->assertSuccessful();
        $this->assertSame(0, StudioBooking::where('admin_notes', 'DEMO DATA')->count());
        $this->assertTrue(StudioBooking::whereKey($real->id)->exists()); // real bookings untouched
        $this->assertTrue(Studio::where('name', 'Studio A')->exists());
        $this->assertSame(1, Studio::count());
    }
}
