<?php

namespace App\Mail;

use App\Models\Appointment;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** "New booking" alert sent to the business email in Settings. */
class AdminBookingAlert extends Mailable
{
    use Queueable, SerializesModels;

    public $appointment;
    public $settings;

    public function __construct(Appointment $appointment)
    {
        $this->appointment = $appointment;
        $this->settings = Setting::first();
    }

    public function envelope(): Envelope
    {
        $a = $this->appointment;
        $when = Carbon::parse($a->appointment_date)->format('D j M') . ', ' . $a->appointment_time;
        $tag = $a->payment_status === 'paid' ? 'Paid booking' : 'New booking request';

        return new Envelope(
            from: new Address(config('mail.from.address'), $this->settings->business_name ?? config('app.name')),
            replyTo: [new Address($a->customer_email, $a->customer_name)],
            subject: "{$tag}: {$a->customer_name} · {$when}",
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.admin_booking_alert');
    }
}
