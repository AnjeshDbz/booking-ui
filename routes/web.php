<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StudioAdminController;
use App\Http\Controllers\StudioBookingController;
use App\Http\Controllers\StudioSetupController;
use Illuminate\Support\Facades\Route;

// ---------------------------------------------------------------- Public
Route::get('/', [BookingController::class, 'index'])->name('booking.index');
Route::post('/book', [BookingController::class, 'store'])->middleware('throttle:booking')->name('booking.store');
// Signed link only: guest details are not reachable by guessing booking IDs.
Route::get('/confirmation/{id}', [BookingController::class, 'confirmation'])
    ->middleware(['signed', 'throttle:public-pages'])->whereNumber('id')->name('booking.confirmation');
Route::get('/payment/verify', [PaymentController::class, 'verify'])->middleware('throttle:payment-verify')->name('payment.verify');
// Razorpay → server (signed with the webhook secret; CSRF-exempt in bootstrap/app.php).
Route::post('/webhooks/razorpay', [PaymentController::class, 'webhook'])->middleware('throttle:webhooks')->name('webhooks.razorpay');

// ---------------------------------------------------------------- Public: Studio booking
Route::get('/studio', [StudioBookingController::class, 'index'])->name('studio.index');
Route::get('/studio/availability', [StudioBookingController::class, 'availability'])->middleware('throttle:studio-availability')->name('studio.availability');
Route::post('/studio/book', [StudioBookingController::class, 'store'])->middleware('throttle:booking')->name('studio.store');
// Signed link only (the reference alone is not enough to see a booking).
Route::get('/studio/booking/{reference}', [StudioBookingController::class, 'confirmation'])
    ->middleware(['signed', 'throttle:public-pages'])->where('reference', 'ST-[A-Z0-9]{6}')->name('studio.confirmation');
Route::get('/studio/photos/{studio}/{file}', [StudioBookingController::class, 'photo'])
    ->whereNumber('studio')->where('file', '[a-z0-9]{24}\.(jpg|png|webp)')->name('studio.photo');

// ---------------------------------------------------------------- Authentication
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::get('/login/two-factor', [AuthController::class, 'showTwoFactor'])->name('login.two-factor');
Route::post('/login/two-factor', [AuthController::class, 'verifyTwoFactor'])->middleware('throttle:login');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// ---------------------------------------------------------------- Admin area (admin + staff)
// auth.session: a password change signs out the account's other sessions.
// strong.password: a weak-password session is limited to "My account" until it is changed.
Route::prefix('admin')->middleware(['auth', 'auth.session', 'strong.password'])->group(function () {
    Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('admin.dashboard');
    Route::get('/appointments', [AdminController::class, 'appointments'])->name('admin.appointments');
    Route::get('/calendar', [AdminController::class, 'calendar'])->name('admin.calendar');
    Route::get('/guests', [AdminController::class, 'guests'])->name('admin.guests');
    Route::get('/services', [AdminController::class, 'services'])->name('admin.services');
    Route::get('/timeslots', [AdminController::class, 'timeslots'])->name('admin.timeslots');
    Route::get('/payments', [PaymentController::class, 'index'])->name('admin.payments');

    // Bookings: create, edit, approve / reject / complete
    Route::post('/appointments/manual', [AdminController::class, 'storeManualAppointment'])->name('admin.appointments.manual');
    Route::put('/appointments/{id}', [AdminController::class, 'updateAppointment'])->whereNumber('id')->name('admin.appointments.update');
    Route::patch('/appointments/{id}/status', [AdminController::class, 'updateAppointmentStatus'])->whereNumber('id')->name('admin.appointments.updateStatus');

    // Studio bookings (admin + staff)
    Route::get('/studio-bookings', [StudioAdminController::class, 'index'])->name('admin.studio.bookings');
    Route::get('/studio-bookings/slots', [StudioAdminController::class, 'slots'])->name('admin.studio.bookings.slots');
    Route::post('/studio-bookings', [StudioAdminController::class, 'store'])->name('admin.studio.bookings.store');
    Route::put('/studio-bookings/{id}', [StudioAdminController::class, 'update'])->whereNumber('id')->name('admin.studio.bookings.update');
    Route::patch('/studio-bookings/{id}/status', [StudioAdminController::class, 'updateStatus'])->whereNumber('id')->name('admin.studio.bookings.status');

    // Own account
    Route::get('/account', [AccountController::class, 'show'])->name('admin.account');
    Route::put('/account/password', [AccountController::class, 'updatePassword'])->middleware('throttle:sensitive')->name('admin.account.password');
    Route::post('/account/two-factor', [AccountController::class, 'startTwoFactor'])->middleware('throttle:sensitive')->name('admin.account.2fa.start');
    Route::post('/account/two-factor/confirm', [AccountController::class, 'confirmTwoFactor'])->middleware('throttle:sensitive')->name('admin.account.2fa.confirm');
    Route::delete('/account/two-factor', [AccountController::class, 'disableTwoFactor'])->middleware('throttle:sensitive')->name('admin.account.2fa.disable');

    // ------------------------------------------------------------ Admin only
    Route::middleware('role:admin')->group(function () {
        Route::delete('/appointments/{id}', [AdminController::class, 'deleteAppointment'])->whereNumber('id')->name('admin.appointments.delete');
        Route::patch('/payments/{id}/status', [PaymentController::class, 'updateStatus'])->whereNumber('id')->name('admin.payments.updateStatus');

        Route::post('/services', [AdminController::class, 'storeService'])->name('admin.services.store');
        Route::put('/services/{id}', [AdminController::class, 'updateService'])->whereNumber('id')->name('admin.services.update');
        Route::delete('/services/{id}', [AdminController::class, 'deleteService'])->whereNumber('id')->name('admin.services.delete');

        Route::post('/timeslots', [AdminController::class, 'storeSlot'])->name('admin.timeslots.store');
        Route::post('/timeslots/toggle/{id}', [AdminController::class, 'toggleSlot'])->whereNumber('id')->name('admin.timeslots.toggle');
        Route::delete('/timeslots/{id}', [AdminController::class, 'deleteSlot'])->whereNumber('id')->name('admin.timeslots.delete');

        Route::get('/settings', [SettingsController::class, 'index'])->name('admin.settings');
        Route::post('/settings', [SettingsController::class, 'update'])->name('admin.settings.update');
        Route::post('/settings/payment', [SettingsController::class, 'updatePayment'])->name('admin.settings.payment');
        Route::post('/settings/mail', [SettingsController::class, 'updateMail'])->name('admin.settings.mail');
        Route::post('/settings/payment/test', [SettingsController::class, 'testPayment'])->middleware('throttle:sensitive')->name('admin.settings.payment.test');
        Route::post('/settings/mail/test', [SettingsController::class, 'testMail'])->middleware('throttle:sensitive')->name('admin.settings.mail.test');

        // Studio payments + Studios & Availability
        Route::patch('/studio-bookings/{id}/payment', [StudioAdminController::class, 'updatePayment'])->whereNumber('id')->name('admin.studio.bookings.payment');
        Route::get('/studios', [StudioSetupController::class, 'index'])->name('admin.studios');
        Route::post('/studios', [StudioSetupController::class, 'store'])->name('admin.studios.store');
        Route::put('/studios/{studio}', [StudioSetupController::class, 'update'])->whereNumber('studio')->name('admin.studios.update');
        Route::delete('/studios/{studio}', [StudioSetupController::class, 'destroy'])->whereNumber('studio')->name('admin.studios.delete');
        Route::post('/studios/{studio}/photos', [StudioSetupController::class, 'uploadPhotos'])->whereNumber('studio')->middleware('throttle:sensitive')->name('admin.studios.photos');
        Route::delete('/studios/{studio}/photos/{file}', [StudioSetupController::class, 'deletePhoto'])->whereNumber('studio')->where('file', '[a-z0-9]{24}\.(jpg|png|webp)')->name('admin.studios.photos.delete');
        Route::post('/studios/{studio}/closures', [StudioSetupController::class, 'storeClosure'])->whereNumber('studio')->name('admin.studios.closures');
        Route::delete('/studios/{studio}/closures/{closure}', [StudioSetupController::class, 'deleteClosure'])->whereNumber('studio')->whereNumber('closure')->name('admin.studios.closures.delete');

        Route::get('/team', [AccountController::class, 'team'])->name('admin.team');
        Route::post('/team', [AccountController::class, 'storeUser'])->middleware('throttle:sensitive')->name('admin.team.store');
        Route::patch('/team/{id}', [AccountController::class, 'updateUser'])->whereNumber('id')->middleware('throttle:sensitive')->name('admin.team.update');
        Route::delete('/team/{id}', [AccountController::class, 'deleteUser'])->whereNumber('id')->name('admin.team.delete');
    });
});
