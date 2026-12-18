<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

class StudioBooking extends Model
{
    public const STATUSES = ['pending', 'confirmed', 'completed', 'cancelled'];

    protected $fillable = [
        'studio_id', 'starts_at', 'ends_at', 'duration_minutes',
        'customer_name', 'customer_email', 'customer_phone', 'company',
        'recording_requirements', 'equipment_requirements', 'notes', 'admin_notes',
        'hourly_rate', 'total_price', 'status', 'payment_status',
    ];
    // 'reference' is generated, never mass-assigned.

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'hourly_rate' => 'decimal:2',
            'total_price' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (StudioBooking $b) {
            if (!$b->reference) {
                $b->reference = self::newReference();
            }
        });
    }

    /** Random, non-sequential reference like "ST-7K3Q9P" (no 0/O/1/I to avoid confusion). */
    public static function newReference(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $ref = 'ST-';
            for ($i = 0; $i < 6; $i++) {
                $ref .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (self::where('reference', $ref)->exists());

        return $ref;
    }

    public function studio(): BelongsTo
    {
        return $this->belongsTo(Studio::class);
    }

    /** Bookings that occupy studio time. */
    public function scopeActive($query)
    {
        return $query->where('status', '!=', 'cancelled');
    }

    public static function tz(): string
    {
        return config('booking.timezone', 'Asia/Kolkata');
    }

    public function localStart(): Carbon
    {
        return $this->starts_at->copy()->setTimezone(self::tz());
    }

    public function localEnd(): Carbon
    {
        return $this->ends_at->copy()->setTimezone(self::tz());
    }

    public function getInitialsAttribute(): string
    {
        return collect(preg_split('/\s+/', trim((string) $this->customer_name)))->filter()->take(2)
            ->map(fn ($n) => mb_strtoupper(mb_substr($n, 0, 1)))->implode('') ?: '?';
    }

    /** Tamper-proof guest link (the reference alone is not enough). */
    public function confirmationUrl(): string
    {
        return URL::temporarySignedRoute('studio.confirmation', now()->addDays(90), ['reference' => $this->reference]);
    }

    /** Data for the admin drawer / edit form. */
    public function toAdminPayload(): array
    {
        $s = $this->localStart();
        $e = $this->localEnd();
        $cur = Setting::first()->currency_symbol ?? '₹';

        return [
            'id' => $this->id,
            'ref' => $this->reference,
            'initials' => $this->initials,
            'studio_id' => $this->studio_id,
            'studio_name' => $this->studio->name ?? '—',
            'customer_name' => $this->customer_name,
            'customer_email' => $this->customer_email,
            'customer_phone' => $this->customer_phone,
            'company' => $this->company,
            'recording_requirements' => $this->recording_requirements,
            'equipment_requirements' => $this->equipment_requirements,
            'notes' => $this->notes,
            'admin_notes' => $this->admin_notes,
            'date' => $s->format('Y-m-d'),
            'start' => $s->format('H:i'),
            'duration' => $this->duration_minutes,
            'date_label' => $s->format('D, j M Y'),
            'time_label' => $s->format('g:i A') . ' – ' . $e->format('g:i A'),
            'duration_label' => Studio::durationLabel($this->duration_minutes),
            'total_label' => (float) $this->total_price > 0 ? $cur . number_format((float) $this->total_price, 0) : 'No price set',
            'status' => $this->status,
            'payment_status' => $this->payment_status,
            'created_label' => optional($this->created_at)->setTimezone(self::tz())->format('j M Y, g:i A'),
            'urls' => [
                'status' => route('admin.studio.bookings.status', $this->id),
                'payment' => route('admin.studio.bookings.payment', $this->id),
                'update' => route('admin.studio.bookings.update', $this->id),
                'guest' => route('admin.guests', ['guest' => $this->customer_email]),
            ],
        ];
    }
}
