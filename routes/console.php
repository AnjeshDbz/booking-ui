<?php

use App\Models\Appointment;
use App\Support\BookingHolds;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Cancel online-checkout holds that expired without payment (Razorpay is asked first,
 * in case the guest did pay). This also runs automatically every few minutes during
 * normal page views, so a cron job is optional.
 */
Artisan::command('bookings:release-holds', function () {
    if (!Appointment::supports('hold')) {
        $this->warn('Run php artisan migrate first.');
        return;
    }
    $count = BookingHolds::release();
    $this->info("Released {$count} expired checkout hold(s).");
})->purpose('Cancel unpaid online-checkout holds that have expired');

/*
 * Demo details for Studio A + sample studio bookings (marked "DEMO DATA", @example.com emails).
 *   php artisan studio:demo           add / refresh
 *   php artisan studio:demo --remove  remove them again
 */
Artisan::command('studio:demo {--remove : Remove the demo bookings and demo studios}', function () {
    if ($this->option('remove')) {
        [$b, $s] = \Database\Seeders\StudioDemoSeeder::remove();
        $this->info("Removed {$b} demo booking(s) and {$s} demo studio(s).");
        return;
    }
    $this->call('db:seed', ['--class' => \Database\Seeders\StudioDemoSeeder::class, '--force' => true]);
    $this->info('Studio A is switched on with demo details and 7 sample bookings. Remove the samples with: php artisan studio:demo --remove');
})->purpose('Add (or --remove) demo studio data');

/*
 * Create (or reset) an admin login on a fresh server, without the test seeder.
 *   php artisan app:create-admin
 */
Artisan::command('app:create-admin {--email= : Email address} {--name= : Display name}', function () {
    $email = $this->option('email') ?: $this->ask('Admin email');
    $name = $this->option('name') ?: $this->ask('Name', 'Admin');
    $password = $this->secret('Password (min 10 characters, letters and numbers)');
    $confirm = $this->secret('Repeat password');

    $v = \Illuminate\Support\Facades\Validator::make(
        ['email' => $email, 'name' => $name, 'password' => $password, 'password_confirmation' => $confirm],
        ['email' => 'required|email:rfc|max:255', 'name' => 'required|string|max:100',
         'password' => ['required', 'confirmed', \Illuminate\Validation\Rules\Password::defaults()]]
    );
    if ($v->fails()) {
        foreach ($v->errors()->all() as $e) {
            $this->error($e);
        }
        return 1;
    }

    $user = \App\Models\User::firstOrNew(['email' => $email]);
    $isNew = !$user->exists;
    $user->name = $name;
    $user->password = $password; // hashed by the model cast
    $user->forceFill(['role' => 'admin'])->save();
    \Illuminate\Support\Facades\Log::channel('audit')->info($isNew ? 'team.user_added' : 'team.password_reset', ['target' => $email, 'target_role' => 'admin', 'user' => 'console']);

    $this->info(($isNew ? 'Created' : 'Updated') . " admin {$email}. Sign in at " . rtrim(config('app.url'), '/') . '/login');
    return 0;
})->purpose('Create or reset an admin account');

Schedule::command('bookings:release-holds')->everyTenMinutes()->withoutOverlapping();
