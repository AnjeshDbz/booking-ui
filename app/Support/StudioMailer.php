<?php

namespace App\Support;

use App\Mail\StudioBookingAlert;
use App\Mail\StudioBookingNotification;
use App\Models\Setting;
use App\Models\StudioBooking;
use Illuminate\Support\Facades\Mail;

/** Studio booking emails. Failures are reported, never thrown (a booking must not fail on email). */
class StudioMailer
{
    public static function toGuest(StudioBooking $b, string $type): bool
    {
        if (!filter_var($b->customer_email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        try {
            Mail::to($b->customer_email, $b->customer_name)->send(new StudioBookingNotification($b->loadMissing('studio'), $type));

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    public static function toAdmin(StudioBooking $b): bool
    {
        $to = Setting::first()?->business_email;
        if (!$to || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        try {
            Mail::to($to)->send(new StudioBookingAlert($b->loadMissing('studio')));

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    public static function typeForStatus(string $status): ?string
    {
        return ['confirmed' => 'confirmed', 'cancelled' => 'cancelled', 'completed' => 'completed'][$status] ?? null;
    }
}
