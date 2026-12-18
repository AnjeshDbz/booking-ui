<?php

namespace App\Support;

use App\Mail\AdminBookingAlert;
use App\Mail\AppointmentNotification;
use App\Models\Appointment;
use App\Models\Setting;
use Illuminate\Support\Facades\Mail;

/**
 * Sends booking emails without ever breaking the booking itself:
 * failures are logged (report()) and reported back as false.
 */
class BookingMailer
{
    /** Email types the guest can receive. */
    public const GUEST_TYPES = ['created', 'confirmed', 'cancelled', 'completed', 'updated'];

    /** Status → guest email type. */
    public static function typeForStatus(string $status): ?string
    {
        return [
            'pending' => 'created',
            'confirmed' => 'confirmed',
            'cancelled' => 'cancelled',
            'completed' => 'completed',
        ][$status] ?? null;
    }

    public static function toGuest(Appointment $appointment, string $type): bool
    {
        if (!in_array($type, self::GUEST_TYPES, true) || !filter_var($appointment->customer_email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        try {
            Mail::to($appointment->customer_email, $appointment->customer_name)
                ->send(new AppointmentNotification($appointment->loadMissing('service'), $type));

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** New-booking alert to the business email from Settings. */
    public static function toAdmin(Appointment $appointment): bool
    {
        $to = Setting::first()?->business_email;
        if (!$to || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        try {
            Mail::to($to)->send(new AdminBookingAlert($appointment->loadMissing('service')));

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** True when emails actually leave the server (not just written to the log). */
    public static function delivering(): bool
    {
        return !in_array(config('mail.default'), ['log', 'array'], true);
    }

    /** Short phrase for admin flash messages. */
    public static function note(bool $sent): string
    {
        if (!$sent) {
            return ' The email to the guest could not be sent.';
        }

        return self::delivering() ? ' Email sent to the guest.' : ' Email written to the mail log (sending is not set up yet).';
    }
}
