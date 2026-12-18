<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Appointment extends Model
{
    protected $fillable = [
        'service_id',
        'customer_name',
        'customer_email',
        'customer_phone',
        'appointment_date',
        'appointment_time',
        'status',
        'payment_status',
        'notes',
    ];

    protected function casts(): array
    {
        return ['hold_expires_at' => 'datetime'];
    }

    private static ?array $schemaSupport = null;

    /**
     * Whether the 2026_12_18 migrations have run ('notes' column, 'completed' status).
     * Lets the admin keep working, with those features held back, until `php artisan migrate` is run.
     */
    public static function supports(string $feature): bool
    {
        if (self::$schemaSupport === null) {
            try {
                $notes = Schema::hasColumn('appointments', 'notes');
                $completed = true;
                if (in_array(DB::getDriverName(), ['mysql', 'mariadb'])) {
                    $col = DB::selectOne("SHOW COLUMNS FROM appointments WHERE Field = 'status'");
                    $completed = $col && str_contains($col->Type, "'completed'");
                }
                $hold = Schema::hasColumn('appointments', 'hold_expires_at');
                self::$schemaSupport = ['notes' => $notes, 'completed' => $completed, 'hold' => $hold];
            } catch (\Throwable $e) {
                self::$schemaSupport = ['notes' => false, 'completed' => false, 'hold' => false];
            }
        }

        return self::$schemaSupport[$feature] ?? false;
    }

    /** Minutes a slot is held while a guest completes online payment. */
    public const CHECKOUT_HOLD_MINUTES = 30;

    /**
     * Bookings that occupy their slot: everything except cancelled bookings and
     * online-checkout holds that expired without payment.
     */
    public function scopeBlockingSlot($query)
    {
        $query->where('status', '!=', 'cancelled');

        if (self::supports('hold')) {
            $query->where(function ($q) {
                $q->whereNull('hold_expires_at')
                  ->orWhere('hold_expires_at', '>', now())
                  ->orWhere('payment_status', 'paid');
            });
        }

        return $query;
    }

    /** Tamper-proof link to the guest's confirmation page (IDs alone are not enough). */
    public function confirmationUrl(): string
    {
        return \Illuminate\Support\Facades\URL::temporarySignedRoute('booking.confirmation', now()->addDays(90), ['id' => $this->id]);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** "#00012" */
    public function getRefAttribute(): string
    {
        return '#' . str_pad($this->id, 5, '0', STR_PAD_LEFT);
    }

    /** "SJ" for "Sarah Johnson" */
    public function getInitialsAttribute(): string
    {
        return collect(preg_split('/\s+/', trim((string) $this->customer_name)))
            ->filter()->take(2)
            ->map(fn ($n) => mb_strtoupper(mb_substr($n, 0, 1)))
            ->implode('') ?: '?';
    }

    /** Data the admin booking drawer / edit form needs (see admin/partials/booking-modals). */
    public function toAdminPayload(): array
    {
        $date = Carbon::parse($this->appointment_date);

        return [
            'id' => $this->id,
            'ref' => $this->ref,
            'initials' => $this->initials,
            'customer_name' => $this->customer_name,
            'customer_email' => $this->customer_email,
            'customer_phone' => $this->customer_phone,
            'service_id' => $this->service_id,
            'service_name' => $this->service->name ?? '—',
            'duration' => $this->service->duration ?? null,
            'price' => $this->service->price ?? null,
            'appointment_date' => $date->format('Y-m-d'),
            'date_label' => $date->format('D, j M Y'),
            'appointment_time' => $this->appointment_time,
            'status' => $this->status,
            'payment_status' => $this->payment_status,
            'notes' => $this->notes,
            'created_label' => optional($this->created_at)->format('j M Y, g:i A'),
            'urls' => [
                'status' => route('admin.appointments.updateStatus', $this->id),
                'payment' => route('admin.payments.updateStatus', $this->id),
                'update' => route('admin.appointments.update', $this->id),
                'delete' => route('admin.appointments.delete', $this->id),
                'guest' => route('admin.guests', ['guest' => $this->customer_email]),
            ],
        ];
    }
}
