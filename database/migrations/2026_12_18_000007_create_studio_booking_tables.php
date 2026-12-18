<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Studio Booking module: new tables only. Podcast bookings (`appointments`) are untouched.
 * Times are stored in UTC; opening hours are studio-local times (config/booking.php timezone).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('studios', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->json('facilities')->nullable();        // ["Soundproof booth", "4 × Shure SM7B", …]
            $table->json('photos')->nullable();            // stored file names (served by the app, not public/)
            $table->decimal('hourly_rate', 10, 2)->default(0);
            $table->json('durations')->nullable();         // allowed lengths in minutes, e.g. [60,120,180,240,480]
            $table->unsignedSmallInteger('buffer_minutes')->default(15);   // gap kept free between sessions
            $table->unsignedSmallInteger('slot_interval')->default(30);    // start times every N minutes
            $table->unsignedSmallInteger('min_notice_hours')->default(2);
            $table->unsignedSmallInteger('max_days_ahead')->default(90);
            $table->boolean('is_active')->default(false);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('studio_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('studio_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');        // 0 = Sunday … 6 = Saturday; no row = closed
            $table->time('opens_at');
            $table->time('closes_at');
            $table->unique(['studio_id', 'weekday']);
        });

        Schema::create('studio_closures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('studio_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');                 // UTC
            $table->dateTime('ends_at');                   // UTC
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->index(['studio_id', 'starts_at']);
        });

        Schema::create('studio_bookings', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 12)->unique();     // random, e.g. ST-7K3Q9P (not guessable)
            $table->foreignId('studio_id')->constrained()->restrictOnDelete();
            $table->dateTime('starts_at');                 // UTC
            $table->dateTime('ends_at');                   // UTC
            $table->unsignedSmallInteger('duration_minutes');
            $table->string('customer_name');
            $table->string('customer_email');
            $table->string('customer_phone', 20);
            $table->string('company')->nullable();
            $table->text('recording_requirements')->nullable();
            $table->text('equipment_requirements')->nullable();
            $table->text('notes')->nullable();             // from the guest
            $table->text('admin_notes')->nullable();       // internal
            $table->decimal('hourly_rate', 10, 2)->default(0);  // price snapshot at booking time
            $table->decimal('total_price', 10, 2)->default(0);
            $table->string('status', 20)->default('pending');          // pending | confirmed | completed | cancelled
            $table->string('payment_status', 20)->default('unpaid');   // unpaid | paid | refunded
            $table->timestamps();
            $table->index(['studio_id', 'starts_at']);
            $table->index('customer_email');
            $table->index('status');
        });

        // A starter studio (inactive) so the admin has something to edit. Mon–Sat 09:00–21:00.
        $id = DB::table('studios')->insertGetId([
            'name' => 'Studio A',
            'description' => 'Our main podcast recording studio. Edit this description, add photos and set your price, then switch the studio on.',
            'facilities' => json_encode(['Acoustically treated room', 'Up to 4 microphones', 'Multi-camera video recording', 'Engineer on request']),
            'photos' => json_encode([]),
            'hourly_rate' => 0,
            'durations' => json_encode([60, 120, 180, 240, 480]),
            'is_active' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([1, 2, 3, 4, 5, 6] as $day) {
            DB::table('studio_hours')->insert(['studio_id' => $id, 'weekday' => $day, 'opens_at' => '09:00:00', 'closes_at' => '21:00:00']);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('studio_bookings');
        Schema::dropIfExists('studio_closures');
        Schema::dropIfExists('studio_hours');
        Schema::dropIfExists('studios');
    }
};
