<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Support\Audit;
use App\Support\MailSettings;
use App\Support\PaymentGateway;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function index()
    {
        $settings = Setting::first();
        $payment = [
            'storable' => PaymentGateway::storable(),
            'enabled' => PaymentGateway::enabled(),
            'configured' => PaymentGateway::configured(),
            'mode' => PaymentGateway::mode(),
            'source' => PaymentGateway::source(),
            'key_id' => PaymentGateway::keyId(),
            'masked_secret' => PaymentGateway::maskedSecret(),
            'saved_key_id' => PaymentGateway::storable() ? $settings?->razorpay_key_id : null,
        ];

        return view('admin.settings', compact('settings', 'payment'));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'business_name' => 'required|string|max:255',
            'business_email' => 'required|email|max:255',
            'business_phone' => 'required|string|max:20',
            'currency_symbol' => 'required|string|max:5',
            'opening_time' => 'required|string',
            'closing_time' => 'required|string',
        ]);

        $settings = Setting::first();
        $settings->update($validated);
        Audit::log('settings.business', ['fields' => array_keys($settings->getChanges())]);

        return back()->with('success', 'Settings updated successfully!');
    }

    /** Payment gateway card (separate form so business details and keys save independently). */
    public function updatePayment(Request $request)
    {
        if (!PaymentGateway::storable()) {
            return back()->withErrors(['payment' => 'Payment settings need a database update first: run php artisan migrate.']);
        }

        $validated = $request->validate([
            'payment_enabled' => 'nullable|boolean',
            'razorpay_key_id' => ['nullable', 'string', 'max:64', 'regex:/^rzp_(test|live)_[A-Za-z0-9]+$/'],
            'razorpay_key_secret' => 'nullable|string|max:128',
            'razorpay_webhook_secret' => 'nullable|string|max:128',
            'clear_keys' => 'nullable|boolean',
        ], [
            'razorpay_key_id.regex' => 'A Razorpay Key ID starts with rzp_test_ or rzp_live_.',
        ]);

        $settings = Setting::first();
        $data = ['payment_enabled' => $request->boolean('payment_enabled')];

        if ($request->boolean('clear_keys')) {
            $data['razorpay_key_id'] = null;
            $data['razorpay_key_secret'] = null;
            $data['razorpay_webhook_secret'] = null;
        } else {
            $newKey = trim((string) ($validated['razorpay_key_id'] ?? ''));
            $newSecret = trim((string) ($validated['razorpay_key_secret'] ?? ''));

            if ($newKey !== '') {
                $data['razorpay_key_id'] = $newKey;
            }
            if ($request->filled('razorpay_webhook_secret')) {
                $data['razorpay_webhook_secret'] = trim($request->input('razorpay_webhook_secret')); // encrypted by the model cast
            }
            if ($newSecret !== '') {
                $data['razorpay_key_secret'] = $newSecret; // encrypted by the model cast
            }

            // A new key ID needs its own secret.
            $keyChanged = $newKey !== '' && $newKey !== $settings->razorpay_key_id;
            if ($keyChanged && $newSecret === '') {
                return back()->withInput()->withErrors(['razorpay_key_secret' => 'Enter the Key Secret that goes with this new Key ID.']);
            }
            if ($newSecret !== '' && $newKey === '' && !$settings->razorpay_key_id) {
                return back()->withInput()->withErrors(['razorpay_key_id' => 'Enter the Key ID that goes with this secret.']);
            }
        }

        $settings->update($data);
        Audit::log('settings.payment', ['fields' => array_keys($settings->getChanges()), 'enabled' => $data['payment_enabled'], 'mode' => PaymentGateway::mode()]); // never the secret

        $msg = $data['payment_enabled']
            ? (PaymentGateway::configured() ? 'Payment settings saved. Online payments are on.' : 'Saved, but online payments need Razorpay keys before guests can pay.')
            : 'Payment settings saved. Online payments are off: new bookings arrive as pending without payment.';

        return back()->with('success', $msg);
    }

    /** Email (SMTP) card. Blank password keeps the saved one. */
    public function updateMail(Request $request)
    {
        if (!MailSettings::storable()) {
            return back()->withErrors(['mail' => 'Email settings need a database update first: run php artisan migrate.']);
        }

        $on = $request->boolean('mail_enabled');
        $request->validate([
            'mail_host' => [$on ? 'required' : 'nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.-]+$/'],
            'mail_port' => [$on ? 'required' : 'nullable', 'integer', 'between:1,65535'],
            'mail_encryption' => 'nullable|in:ssl,tls,none',
            'mail_username' => 'nullable|string|max:255',
            'mail_password' => 'nullable|string|max:255',
            'mail_from_address' => [$on ? 'required' : 'nullable', 'email', 'max:255'],
            'mail_from_name' => 'nullable|string|max:255',
        ], [
            'mail_host.regex' => 'Enter just the server name, for example smtp.hostinger.com.',
            'mail_host.required' => 'Enter your SMTP server, or switch sending off.',
            'mail_from_address.required' => 'Enter the address emails are sent from.',
        ]);

        $settings = Setting::first();
        $data = [
            'mail_enabled' => $on,
            'mail_host' => $request->input('mail_host') ?: null,
            'mail_port' => $request->input('mail_port') ?: null,
            'mail_encryption' => $request->input('mail_encryption', 'tls'),
            'mail_username' => $request->input('mail_username') ?: null,
            'mail_from_address' => $request->input('mail_from_address') ?: null,
            'mail_from_name' => $request->input('mail_from_name') ?: null,
        ];
        if ($request->boolean('clear_mail_password')) {
            $data['mail_password'] = null;
        } elseif ($request->filled('mail_password')) {
            $data['mail_password'] = $request->input('mail_password'); // encrypted by the model cast
        }

        $settings->update($data);
        Audit::log('settings.mail', ['fields' => array_keys($settings->getChanges()), 'enabled' => $on, 'host' => $settings->mail_host]); // never the password
        MailSettings::apply($settings->fresh());

        return redirect()->to(route('admin.settings') . '#email')->with('success', $on
            ? 'Email settings saved. Press “Send test email” to check they work.'
            : 'Email settings saved. Sending is off, so the server’s .env mail settings are used.');
    }

    /** Send a sample "You're booked" email (to the business email, or the address given). */
    public function testMail(Request $request)
    {
        $request->validate(['to' => 'nullable|email|max:255']);
        $settings = Setting::first();
        $to = $request->input('to') ?: $settings?->business_email;
        if (!$to || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['ok' => false, 'message' => 'Enter an address to send the test to.'], 422);
        }

        $service = \App\Models\Service::first() ?? new \App\Models\Service(['name' => 'Sample show', 'price' => 0, 'duration' => 30]);
        $sample = new \App\Models\Appointment([
            'customer_name' => $request->user()->name ?? 'Test Guest',
            'customer_email' => $to,
            'customer_phone' => $settings->business_phone ?? '',
            'appointment_date' => now()->addDays(2)->toDateString(),
            'appointment_time' => '11:00 AM',
            'status' => 'confirmed',
            'payment_status' => 'paid',
        ]);
        $sample->id = 0;
        $sample->setRelation('service', $service);

        try {
            \Illuminate\Support\Facades\Mail::to($to)->send(new \App\Mail\AppointmentNotification($sample, 'confirmed'));
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => 'Sending failed: ' . $e->getMessage()], 422);
        }

        return response()->json([
            'ok' => true,
            'message' => \App\Support\BookingMailer::delivering()
                ? "Test email sent to {$to}. Check the inbox (and spam)."
                : 'Written to storage/logs/laravel.log. Sending is not set up yet (MAIL_MAILER=' . config('mail.default') . ').',
        ]);
    }

    /** Check the keys in use against Razorpay (read-only API call). */
    public function testPayment()
    {
        if (!PaymentGateway::configured()) {
            return response()->json(['ok' => false, 'message' => 'No Razorpay keys are set yet.'], 422);
        }

        try {
            PaymentGateway::api()->order->all(['count' => 1]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'Razorpay rejected these keys: ' . $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'message' => 'Connected to Razorpay in ' . (PaymentGateway::mode() ?? 'unknown') . ' mode.',
        ]);
    }
}
