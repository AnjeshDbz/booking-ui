<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\UnavailableSlot;
use App\Models\WeeklySchedule;
use App\Support\BookingHolds;
use App\Support\BookingMailer;
use App\Support\PaymentGateway;
use Carbon\Carbon;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

class BookingController extends Controller
{
    /** Bookings can be made this many days ahead. */
    public const MAX_DAYS_AHEAD = 180;

    /** A real person takes at least this long to fill in the form. */
    private const MIN_FORM_SECONDS = 3;

    public function index(Request $request)
    {
        BookingHolds::releaseOccasionally(); // frees abandoned checkout holds (no cron needed)
        $services = Service::all();

        // Taken times only (no guest details leave the server).
        $manualBlocked = UnavailableSlot::all(['date', 'time_slot']);
        $appointments = Appointment::blockingSlot()->get(['appointment_date', 'appointment_time']);

        $blockedSlots = $manualBlocked->map(fn ($s) => ['date' => Carbon::parse($s->date)->format('Y-m-d'), 'time_slot' => $s->time_slot])
            ->concat($appointments->map(fn ($a) => ['date' => Carbon::parse($a->appointment_date)->format('Y-m-d'), 'time_slot' => $a->appointment_time]))
            ->groupBy('date');

        // Weekly schedule, sorted chronologically; only the fields the page needs.
        $weeklySchedule = WeeklySchedule::all(['day_of_week', 'time_slot', 'is_active'])
            ->sortBy(fn ($slot) => strtotime($slot->time_slot))
            ->map(fn ($s) => ['day_of_week' => $s->day_of_week, 'time_slot' => $s->time_slot, 'is_active' => (bool) $s->is_active])
            ->groupBy('day_of_week');

        // Tamper-proof "form opened at" stamp for the anti-bot timing check.
        $formStamp = Crypt::encryptString((string) now()->timestamp);

        return view('index', compact('services', 'blockedSlots', 'weeklySchedule', 'formStamp'));
    }

    public function store(Request $request)
    {
        // ---- Anti-spam: honeypot field must stay empty; form must not be instant or stale.
        if ($request->filled('company_website') || !$this->formTimingOk($request->input('_started'))) {
            Log::notice('booking.rejected_bot', ['ip' => $request->ip()]);

            return response()->json(['message' => 'Please refresh the page and try again.'], 422);
        }

        // ---- Optional CAPTCHA (Cloudflare Turnstile), only when keys are configured.
        if (config('services.turnstile.secret_key') && !$this->turnstileOk($request)) {
            return response()->json(['message' => 'Please complete the “I’m human” check and try again.'], 422);
        }

        $studioNow = now(config('booking.timezone', 'Asia/Kolkata'));
        $validated = $request->validate([
            'service_id' => 'required|integer|exists:services,id',
            'full_name' => ['required', 'string', 'min:2', 'max:100', 'regex:/^[^<>\r\n\t\x00-\x1F]+$/u'],
            'email' => 'required|email:rfc|max:255',
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ().\-]{7,20}$/'],
            'appointment_date' => 'required|date_format:Y-m-d|after_or_equal:' . $studioNow->toDateString() . '|before_or_equal:' . $studioNow->copy()->addDays(self::MAX_DAYS_AHEAD)->toDateString(),
            'appointment_time' => ['required', 'string', 'regex:/^(0[1-9]|1[0-2]):[0-5][0-9] (AM|PM)$/'],
        ], [
            'full_name.regex' => 'Please use only letters and normal punctuation in your name.',
            'phone.regex' => 'Please enter a valid phone number (digits, spaces, + and dashes only).',
            'appointment_date.after_or_equal' => 'Please choose today or a future date.',
            'appointment_date.before_or_equal' => 'Bookings open up to ' . self::MAX_DAYS_AHEAD . ' days ahead.',
            'appointment_time.regex' => 'Please choose one of the available times.',
        ]);

        // Online payment switched on but no Razorpay keys anywhere: don't take the booking.
        if (PaymentGateway::enabled() && !PaymentGateway::configured()) {
            return response()->json([
                'message' => 'Online booking is temporarily unavailable. Please contact us to book.',
            ], 503);
        }

        $date = $validated['appointment_date'];
        $time = $validated['appointment_time'];

        // ---- Not a time that has already passed today (studio's local time).
        if ($date === $studioNow->toDateString() && Carbon::parse($date . ' ' . $time, $studioNow->timezone)->lte($studioNow)) {
            return response()->json(['message' => 'That time has already passed. Please choose a later one.', 'errors' => [
                'appointment_time' => ['That time has already passed. Please choose a later one.'],
            ]], 422);
        }

        // ---- The time must be a real, open slot (never trust the browser).
        $weekday = Carbon::parse($date)->format('l');
        $offered = WeeklySchedule::where('day_of_week', $weekday)->where('time_slot', $time)->where('is_active', true)->exists();
        $blockedByStudio = UnavailableSlot::whereDate('date', $date)->where('time_slot', $time)->exists();
        if (!$offered || $blockedByStudio) {
            return response()->json(['message' => 'That time isn’t available. Please choose another.', 'errors' => [
                'appointment_time' => ['That time isn’t available. Please choose another.'],
            ]], 422);
        }

        // ---- One booking per slot. The lock stops two people grabbing it at the same moment.
        $lock = Cache::lock('booking-slot:' . $date . '|' . $time, 10);
        if (!$lock->get()) {
            return response()->json(['message' => 'Someone is booking that time right now. Please try again in a few seconds.'], 409);
        }

        try {
            $taken = Appointment::blockingSlot()->whereDate('appointment_date', $date)->where('appointment_time', $time)->first();

            // The same guest retrying after closing the payment window reuses their own hold.
            $ownHold = $taken
                && $taken->status === 'pending'
                && $taken->payment_status === 'unpaid'
                && Appointment::supports('hold') && $taken->hold_expires_at
                && strcasecmp($taken->customer_email, $validated['email']) === 0
                && (int) $taken->service_id === (int) $validated['service_id'];

            if ($taken && !$ownHold) {
                return response()->json(['message' => 'Sorry, that time was just booked. Please choose another.', 'errors' => [
                    'appointment_time' => ['Sorry, that time was just booked. Please choose another.'],
                ]], 409);
            }

            $data = [
                'service_id' => $validated['service_id'],
                'customer_name' => trim($validated['full_name']),
                'customer_email' => trim($validated['email']),
                'customer_phone' => trim($validated['phone']),
                'appointment_date' => $date,
                'appointment_time' => $time,
                'status' => 'pending',
            ];

            if ($ownHold) {
                $appointment = $taken;
                $appointment->fill($data);
            } else {
                $appointment = new Appointment($data);
            }
            if (PaymentGateway::enabled() && Appointment::supports('hold')) {
                $appointment->hold_expires_at = now()->addMinutes(Appointment::CHECKOUT_HOLD_MINUTES);
            }
            $appointment->save();
        } finally {
            $lock->release();
        }

        // Payments switched off in Admin → Settings: keep the request as pending, no payment.
        if (!PaymentGateway::enabled()) {
            BookingMailer::toGuest($appointment, 'created');
            BookingMailer::toAdmin($appointment);

            return response()->json([
                'appointment_id' => $appointment->id,
                'redirect' => $appointment->confirmationUrl(),
            ]);
        }

        // Create Razorpay Order
        $orderData = [
            'receipt'         => 'rcpt_' . $appointment->id,
            'amount'          => (int) round($appointment->service->price * 100), // amount in paise
            'currency'        => 'INR',
            'payment_capture' => 1 // auto capture
        ];

        try {
            $razorpayOrder = PaymentGateway::api()->order->create($orderData);
        } catch (\Throwable $e) {
            report($e);
            if (!$ownHold) {
                $appointment->delete(); // don't leave an unpaid booking holding the slot
            }

            return response()->json([
                'message' => 'We couldn’t start the payment just now. Please try again in a moment, or contact us to book.',
            ], 502);
        }

        return response()->json([
            'appointment_id' => $appointment->id,
            'razorpay_order_id' => $razorpayOrder['id'],
            'amount' => $orderData['amount'],
            'key' => PaymentGateway::keyId(),
            'customer_name' => $appointment->customer_name,
            'customer_email' => $appointment->customer_email,
            'customer_phone' => $appointment->customer_phone,
            'service_name' => $appointment->service->name,
        ]);
    }

    /** Reached only through a signed link (see routes: 'signed' middleware). */
    public function confirmation($id)
    {
        $appointment = Appointment::with('service')->findOrFail($id);
        return view('confirmation', compact('appointment'));
    }

    private function turnstileOk(Request $request): bool
    {
        $token = (string) $request->input('cf-turnstile-response');
        if ($token === '' || strlen($token) > 2048) {
            return false;
        }
        try {
            $res = \Illuminate\Support\Facades\Http::asForm()->timeout(8)
                ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                    'secret' => config('services.turnstile.secret_key'),
                    'response' => $token,
                    'remoteip' => $request->ip(),
                ]);

            return (bool) $res->json('success');
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    private function formTimingOk(?string $stamp): bool
    {
        if (!$stamp) {
            return false;
        }
        try {
            $started = (int) Crypt::decryptString($stamp);
        } catch (DecryptException $e) {
            return false;
        }
        $elapsed = now()->timestamp - $started;

        return $elapsed >= self::MIN_FORM_SECONDS && $elapsed <= 12 * 3600;
    }
}
