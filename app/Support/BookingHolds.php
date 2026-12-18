<?php

namespace App\Support;

use App\Models\Appointment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Online-checkout holds and payment confirmation, shared by:
 *  - PaymentController@verify (guest returns from Razorpay)
 *  - PaymentController@webhook (Razorpay server-to-server)
 *  - release() (expired holds), run automatically every few minutes during normal traffic
 *    and by the scheduler / `php artisan bookings:release-holds`.
 */
class BookingHolds
{
    /**
     * Mark a booking paid. Idempotent: calling it again for a paid booking does nothing.
     * Returns false if it was already paid.
     */
    public static function markPaid(Appointment $appointment, string $source): bool
    {
        if ($appointment->payment_status === 'paid') {
            return false;
        }

        // If the hold expired and someone else took the slot meanwhile, keep it pending for the team.
        $clash = Appointment::blockingSlot()->where('id', '!=', $appointment->id)
            ->whereDate('appointment_date', $appointment->appointment_date)
            ->where('appointment_time', $appointment->appointment_time)->exists();

        $appointment->payment_status = 'paid';
        $appointment->status = $clash ? 'pending' : 'confirmed';
        if (Appointment::supports('hold')) {
            $appointment->hold_expires_at = null;
        }
        $appointment->save();

        Log::channel('audit')->info('payment.confirmed', ['booking' => $appointment->id, 'source' => $source, 'clash' => $clash, 'user' => 'system']);

        BookingMailer::toGuest($appointment, $clash ? 'created' : 'confirmed');
        BookingMailer::toAdmin($appointment);

        return true;
    }

    /** Release expired unpaid holds (asks Razorpay first, in case the guest did pay). */
    public static function release(): int
    {
        if (!Appointment::supports('hold')) {
            return 0;
        }

        $expired = Appointment::with('service')
            ->where('status', 'pending')
            ->where('payment_status', 'unpaid')
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '<', now())
            ->limit(50)->get();

        $released = [];
        foreach ($expired as $a) {
            $paid = self::paidAtRazorpay($a);
            if ($paid === null) {
                continue; // couldn't reach Razorpay: keep the hold, try again next run
            }
            if ($paid) {
                self::markPaid($a, 'hold-check');
                continue;
            }
            $a->forceFill(['status' => 'cancelled'])->save();
            $released[] = $a->id;
        }

        if ($released) {
            Log::channel('audit')->info('booking.holds_released', ['bookings' => $released, 'user' => 'system']);
        }

        return count($released);
    }

    /** Run release() at most once every 5 minutes, piggy-backing on normal page views (no cron needed). */
    public static function releaseOccasionally(): void
    {
        try {
            if (Cache::add('booking-holds:last-run', now()->timestamp, now()->addMinutes(5))) {
                self::release();
            }
        } catch (\Throwable $e) {
            report($e); // never break the page for housekeeping
        }
    }

    /** true = paid, false = not paid, null = couldn't check. */
    private static function paidAtRazorpay(Appointment $a): ?bool
    {
        if (!PaymentGateway::configured()) {
            return false;
        }
        try {
            $orders = PaymentGateway::api()->order->all(['receipt' => 'rcpt_' . $a->id]);
            $expected = (int) round(($a->service->price ?? 0) * 100);
            foreach (($orders['items'] ?? []) as $o) {
                if (($o['status'] ?? '') === 'paid' && (int) ($o['amount_paid'] ?? $o['amount'] ?? 0) === $expected) {
                    return true;
                }
            }
        } catch (\Throwable $e) {
            report($e);

            return null; // keep the hold rather than cancel a booking that may be paid
        }

        return false;
    }
}
