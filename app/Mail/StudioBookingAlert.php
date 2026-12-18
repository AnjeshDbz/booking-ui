<?php

namespace App\Mail;

use App\Models\Setting;
use App\Models\StudioBooking;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** "New studio request" alert to the business email. */
class StudioBookingAlert extends Mailable
{
    use Queueable, SerializesModels;

    public $booking;
    public $settings;

    public function __construct(StudioBooking $booking)
    {
        $this->booking = $booking;
        $this->settings = Setting::first();
    }

    public function envelope(): Envelope
    {
        $b = $this->booking;

        return new Envelope(
            from: new Address(config('mail.from.address'), $this->settings->business_name ?? config('app.name')),
            replyTo: [new Address($b->customer_email, $b->customer_name)],
            subject: "Studio request: {$b->customer_name} · " . $b->localStart()->format('D j M, g:i A') . " ({$b->reference})",
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.studio_alert');
    }
}
