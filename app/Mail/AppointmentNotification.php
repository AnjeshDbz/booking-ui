<?php

namespace App\Mail;

use App\Models\Appointment;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AppointmentNotification extends Mailable
{
    use Queueable, SerializesModels;

    public $appointment;
    public $type; // 'created', 'confirmed', 'cancelled', 'completed', 'updated'
    public $settings;

    /**
     * Create a new message instance.
     */
    public function __construct(Appointment $appointment, $type)
    {
        $this->appointment = $appointment;
        $this->type = $type;
        $this->settings = Setting::first();
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $show = $this->appointment->service->name ?? 'your session';
        $when = Carbon::parse($this->appointment->appointment_date)->format('j M') . ', ' . $this->appointment->appointment_time;
        $subjects = [
            'created' => "We’ve got your booking request: {$show}",
            'confirmed' => "You’re booked: {$show} on {$when}",
            'cancelled' => "Your session on {$when} has been cancelled",
            'completed' => 'Thanks for being on the show!',
            'updated' => "Your booking has been updated: {$show} on {$when}",
        ];

        $brand = $this->settings->business_name ?? config('app.name');
        $replyTo = $this->settings?->business_email && filter_var($this->settings->business_email, FILTER_VALIDATE_EMAIL)
            ? [new Address($this->settings->business_email, $brand)] : [];

        return new Envelope(
            from: new Address(config('mail.from.address'), $brand),
            replyTo: $replyTo,
            subject: $subjects[$this->type] ?? 'Booking update',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.appointment_notification',
            text: 'emails.appointment_notification_text',
        );
    }

    /**
     * A calendar invite for confirmed / updated sessions.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        if (!in_array($this->type, ['confirmed', 'updated'], true) || $this->appointment->status === 'cancelled') {
            return [];
        }

        return [
            Attachment::fromData(fn () => $this->ics(), 'session.ics')->withMime('text/calendar; charset=UTF-8; method=PUBLISH'),
        ];
    }

    private function ics(): string
    {
        $a = $this->appointment;
        try {
            $start = Carbon::parse(Carbon::parse($a->appointment_date)->format('Y-m-d') . ' ' . $a->appointment_time);
        } catch (\Throwable $e) {
            $start = Carbon::parse($a->appointment_date)->setTime(9, 0);
        }
        $end = $start->copy()->addMinutes($a->service->duration ?? 30);
        $brand = $this->settings->business_name ?? config('app.name');
        $esc = fn ($s) => str_replace(["\\", ';', ',', "\n"], ["\\\\", '\;', '\,', '\n'], (string) $s);

        // Floating local times (no TZ): calendars show them in the guest's local time, same as the studio’s.
        return implode("\r\n", [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//' . $esc($brand) . '//Bookings//EN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:booking-' . $a->id . '@' . parse_url(config('app.url'), PHP_URL_HOST),
            'DTSTAMP:' . now('UTC')->format('Ymd\THis\Z'),
            'DTSTART:' . $start->format('Ymd\THis'),
            'DTEND:' . $end->format('Ymd\THis'),
            'SUMMARY:' . $esc(($a->service->name ?? 'Podcast session') . ' · ' . $brand),
            'DESCRIPTION:' . $esc('Booking #' . str_pad($a->id, 5, '0', STR_PAD_LEFT)),
            'END:VEVENT',
            'END:VCALENDAR',
            '',
        ]);
    }
}
