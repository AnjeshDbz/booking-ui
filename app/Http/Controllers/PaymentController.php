<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use Illuminate\Http\Request;
use App\Support\BookingMailer;
use App\Support\Audit;
use App\Support\BookingHolds;
use App\Support\PaymentGateway;
use Illuminate\Support\Facades\Log;
use Razorpay\Api\Errors\SignatureVerificationError;

class PaymentController extends Controller
{
    public function index(Request $request)
    {
        $query = Appointment::with('service')->latest();

        if ($request->filled('payment_status') && $request->payment_status !== 'all') {
            $query->where('payment_status', $request->payment_status);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('customer_name', 'like', "%{$search}%")
                  ->orWhere('customer_email', 'like', "%{$search}%");
            });
        }

        $stats = [
            'total_revenue' => Appointment::where('payment_status', 'paid')
                ->join('services', 'appointments.service_id', '=', 'services.id')
                ->sum('services.price'),
            'paid_this_month' => Appointment::where('payment_status', 'paid')
                ->whereMonth('appointment_date', now()->month)
                ->whereYear('appointment_date', now()->year)
                ->join('services', 'appointments.service_id', '=', 'services.id')
                ->sum('services.price'),
            'pending_revenue' => Appointment::where('payment_status', 'unpaid')
                ->where('appointments.status', '!=', 'cancelled')
                ->join('services', 'appointments.service_id', '=', 'services.id')
                ->sum('services.price'),
        ];

        $payments = $query->paginate(20)->withQueryString();

        return view('admin.payments', compact('payments', 'stats'));
    }

    public function updateStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'payment_status' => 'required|in:unpaid,paid,refunded',
        ]);

        $appointment = Appointment::findOrFail($id);
        $from = $appointment->payment_status;
        $appointment->update($validated);
        Audit::log('payment.status', ['booking' => $appointment->id, 'from' => $from, 'to' => $validated['payment_status']]);

        return back()->with('success', "Payment marked as {$validated['payment_status']}.");
    }

    /**
     * Razorpay sends the guest back here after paying. A payment only counts when:
     *  1. the signature proves Razorpay issued this order/payment pair, and
     *  2. Razorpay confirms the order belongs to THIS booking (receipt), for the
     *     right amount, and the payment really went through.
     * Without (2) a valid payment for a cheap booking could be replayed to mark
     * a different, more expensive booking as paid.
     */
    public function verify(Request $request)
    {
        $failed = fn () => redirect()->route('booking.index')
            ->with('error', 'We couldn’t confirm your payment. If you were charged, please contact us and we’ll sort it out.');

        $validator = validator($request->query(), [
            'appointment_id' => 'required|integer',
            'razorpay_payment_id' => ['required', 'string', 'max:64', 'regex:/^pay_[A-Za-z0-9]+$/'],
            'razorpay_order_id' => ['required', 'string', 'max:64', 'regex:/^order_[A-Za-z0-9]+$/'],
            'razorpay_signature' => ['required', 'string', 'max:128', 'regex:/^[a-f0-9]+$/i'],
        ]);
        if ($validator->fails()) {
            return $failed();
        }

        $appointment = Appointment::with('service')->find($request->query('appointment_id'));
        if (!$appointment) {
            return $failed();
        }

        $orderId = $request->query('razorpay_order_id');
        $paymentId = $request->query('razorpay_payment_id');

        try {
            $api = PaymentGateway::api();
            $api->utility->verifyPaymentSignature([
                'razorpay_order_id' => $orderId,
                'razorpay_payment_id' => $paymentId,
                'razorpay_signature' => $request->query('razorpay_signature'),
            ]);

            $order = $api->order->fetch($orderId);
            $payment = $api->payment->fetch($paymentId);
            $expected = (int) round(($appointment->service->price ?? 0) * 100);

            $problems = array_filter([
                ($order['receipt'] ?? null) !== 'rcpt_' . $appointment->id ? 'receipt mismatch' : null,
                (int) ($order['amount'] ?? -1) !== $expected ? 'amount mismatch' : null,
                ($payment['order_id'] ?? null) !== $orderId ? 'payment/order mismatch' : null,
                !in_array($payment['status'] ?? '', ['captured', 'authorized'], true) ? 'payment not completed' : null,
            ]);
            if ($problems) {
                Log::warning('payment.verify_rejected', ['appointment' => $appointment->id, 'order' => $orderId, 'problems' => array_values($problems), 'ip' => $request->ip()]);

                return $failed();
            }
        } catch (SignatureVerificationError $e) {
            Log::warning('payment.bad_signature', ['appointment' => $appointment->id, 'ip' => $request->ip()]);

            return $failed();
        } catch (\Throwable $e) {
            report($e); // e.g. Razorpay unreachable: don't confirm what we couldn't check

            return $failed();
        }

        // Verified. Mark paid (no-op if the webhook or an earlier visit already did).
        BookingHolds::markPaid($appointment, 'return-page');

        return redirect()->to($appointment->confirmationUrl())
            ->with('success', 'Payment successful and booking confirmed!');
    }

    /**
     * Razorpay webhook (Dashboard → Settings → Webhooks, events: payment.captured, order.paid).
     * Confirms the booking even if the guest closed the tab before returning.
     * Authenticated by the HMAC signature with the webhook secret from Admin → Settings.
     */
    public function webhook(Request $request)
    {
        $secret = PaymentGateway::webhookSecret();
        if (!$secret) {
            return response()->json(['message' => 'Webhook not configured.'], 404);
        }

        $body = $request->getContent();
        $signature = (string) $request->header('X-Razorpay-Signature');
        if ($signature === '' || !hash_equals(hash_hmac('sha256', $body, $secret), $signature)) {
            Log::warning('payment.webhook_bad_signature', ['ip' => $request->ip()]);

            return response()->json(['message' => 'Invalid signature.'], 400);
        }

        $event = json_decode($body, true) ?: [];
        $type = $event['event'] ?? '';
        if (!in_array($type, ['payment.captured', 'order.paid'], true)) {
            return response()->json(['ok' => true, 'ignored' => $type]); // acknowledge, nothing to do
        }

        $order = $event['payload']['order']['entity'] ?? null;
        $payment = $event['payload']['payment']['entity'] ?? [];
        try {
            if (!$order && !empty($payment['order_id'])) {
                $order = PaymentGateway::api()->order->fetch($payment['order_id']);
            }
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Try again later.'], 503); // Razorpay will retry
        }

        $receipt = (string) ($order['receipt'] ?? '');
        if (!preg_match('/^rcpt_(\d+)$/', $receipt, $m) || !($appointment = Appointment::with('service')->find($m[1]))) {
            return response()->json(['ok' => true, 'ignored' => 'unknown receipt']);
        }

        $expected = (int) round(($appointment->service->price ?? 0) * 100);
        $paidAmount = (int) ($order['amount_paid'] ?? $payment['amount'] ?? 0);
        if ($paidAmount !== $expected) {
            Log::warning('payment.webhook_amount_mismatch', ['appointment' => $appointment->id, 'paid' => $paidAmount, 'expected' => $expected]);

            return response()->json(['ok' => true, 'ignored' => 'amount mismatch']);
        }

        BookingHolds::markPaid($appointment, 'webhook');

        return response()->json(['ok' => true]);
    }
}
