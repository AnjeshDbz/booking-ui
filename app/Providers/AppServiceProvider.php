<?php

namespace App\Providers;

use App\Http\Controllers\AdminController;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Setting;
use App\Support\MailSettings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\Rules\Password;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The app does not ship Tailwind, so use our own styled pagination links.
        Paginator::defaultView('vendor.pagination.admin');
        Paginator::defaultSimpleView('vendor.pagination.admin');

        // SMTP details saved in Admin → Settings → Email (fall back to .env MAIL_* when off).
        MailSettings::apply();

        // ---------------------------------------------------------- Security
        // Production: every generated URL is https (and cookies follow SESSION_SECURE_COOKIE).
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
            // Never show debug pages (stack traces, env values) in production, even if .env says so.
            config(['app.debug' => false]);
        }

        // Passwords for admin/staff accounts.
        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        // Rate limits (429 Too Many Requests when exceeded).
        // Login: 20 tries a minute per address here; AuthController also locks one account
        // after 5 wrong passwords (shown as a message on the form).
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(20)->by('login-ip:' . $request->ip()));
        RateLimiter::for('booking', fn (Request $request) => [
            Limit::perMinute(5)->by('book-min:' . $request->ip()),
            Limit::perHour(20)->by('book-hour:' . $request->ip()),
        ]);
        RateLimiter::for('payment-verify', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));
        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('studio-availability', fn (Request $request) => Limit::perMinute(120)->by('studio-av:' . $request->ip()));
        RateLimiter::for('public-pages', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('sensitive', fn (Request $request) => Limit::perMinute(6)->by('sens:' . ($request->user()?->id ?: $request->ip())));

        // Loaded once per request (components render many views per page).
        $settings = null;
        View::composer('*', function ($view) use (&$settings) {
            $settings ??= Setting::first();
            $view->with('siteSettings', $settings);
        });

        // Shared create / edit / details UI for bookings (included by the admin layout).
        View::composer('admin.partials.booking-modals', function ($view) {
            $view->with('bookingServices', Service::orderBy('name')->get());
            $view->with('slotOptions', AdminController::slotOptions());
        });

        // Studio booking drawer/form (included by the admin layout).
        View::composer('admin.partials.studio-modals', function ($view) {
            $list = collect();
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('studios')) {
                    $list = \App\Models\Studio::orderBy('sort')->orderBy('name')->get()->map(fn ($s) => [
                        'id' => $s->id, 'name' => $s->name, 'active' => (bool) $s->is_active,
                        'durations' => collect($s->allowedDurations())->map(fn ($m) => ['minutes' => $m, 'label' => \App\Models\Studio::durationLabel($m)])->all(),
                    ]);
                }
            } catch (\Throwable $e) {
                report($e);
            }
            $view->with('studioList', $list);
        });

        // Header notifications for every admin page.
        View::composer('layouts.admin', function ($view) {
            $today = now()->toDateString();

            $studioPending = 0;
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('studio_bookings')) {
                    $studioPending = \App\Models\StudioBooking::where('status', 'pending')->count();
                }
            } catch (\Throwable $e) {
            }

            $view->with('adminNotifications', [
                'studioPending' => $studioPending,
                'pending' => Appointment::where('status', 'pending')->count(),
                'today' => Appointment::with('service')
                    ->whereDate('appointment_date', $today)
                    ->whereIn('status', ['pending', 'confirmed'])
                    ->get()
                    ->sortBy(fn ($a) => strtotime($a->appointment_time))
                    ->values(),
                'latestPending' => Appointment::with('service')
                    ->where('status', 'pending')
                    ->latest()->take(5)->get(),
            ]);
        });
    }
}
