<?php

namespace App\Mail;

use App\Models\Setting;
use App\Models\StudioBooking;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Guest emails for studio bookings: received | confirmed | updated | cancelled | completed */
class StudioBookingNotification extends Mailable
{
    use Queueable, SerializesModels;

    public $booking;
    public $type;
    public $settings;

    public function __construct(StudioBooking $booking, string $type)
    {
        $this->booking = $booking;
        $this->type = $type;
        $this->settings = Setting::first();
    }

    public function envelope(): Envelope
    {
        $b = $this->booking;
        $studio = $b->studio->name ?? 'the studio';
        $when = $b->localStart()->format('j M, g:i A');
        $subjects = [
            'received' => "We’ve got your studio request ({$b->reference})",
            'confirmed' => "Studio booked: {$studio} on {$when}",
            'updated' => "Your studio booking was updated ({$b->reference})",
            'cancelled' => "Studio booking {$b->reference} cancelled",
            'completed' => 'Thanks for recording with us!',
        ];
        $brand = $this->settings->business_name ?? config('app.name');
        $replyTo = filter_var($this->settings->business_email ?? '', FILTER_VALIDATE_EMAIL) ? [new Address($this->settings->business_email, $brand)] : [];

        return new Envelope(
            from: new Address(config('mail.from.address'), $brand),
            replyTo: $replyTo,
            subject: $subjects[$this->type] ?? 'Studio booking update',
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.studio_notification');
    }

    public function attachments(): array
    {
        if (!in_array($this->type, ['confirmed', 'updated'], true) || $this->booking->status !== 'confirmed') {
            return [];
        }
        $b = $this->booking;
        $brand = $this->settings->business_name ?? config('app.name');
        $esc = fn ($s) => str_replace(["\\", ';', ',', "\n"], ["\\\\", '\;', '\,', '\n'], (string) $s);
        $ics = implode("\r\n", [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//' . $esc($brand) . '//Studio//EN', 'METHOD:PUBLISH', 'BEGIN:VEVENT',
            'UID:studio-' . $b->reference . '@' . parse_url(config('app.url'), PHP_URL_HOST),
            'DTSTAMP:' . now('UTC')->format('Ymd\THis\Z'),
            'DTSTART:' . $b->starts_at->copy()->utc()->format('Ymd\THis\Z'),
            'DTEND:' . $b->ends_at->copy()->utc()->format('Ymd\THis\Z'),
            'SUMMARY:' . $esc(($b->studio->name ?? 'Studio') . ' · ' . $brand),
            'DESCRIPTION:' . $esc('Studio booking ' . $b->reference),
            'END:VEVENT', 'END:VCALENDAR', '',
        ]);

        return [Attachment::fromData(fn () => $ics, 'studio-session.ics')->withMime('text/calendar; charset=UTF-8; method=PUBLISH')];
    }
}
