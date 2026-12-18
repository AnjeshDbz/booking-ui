<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Studio extends Model
{
    /** Duration choices offered in the admin (minutes). */
    public const DURATION_CHOICES = [30, 60, 90, 120, 180, 240, 300, 360, 480];

    protected $fillable = [
        'name', 'description', 'facilities', 'hourly_rate', 'durations', 'buffer_minutes',
        'slot_interval', 'min_notice_hours', 'max_days_ahead', 'is_active', 'sort',
    ];
    // 'photos' is managed only by the upload/delete actions (not mass-assignable).

    protected function casts(): array
    {
        return [
            'facilities' => 'array',
            'photos' => 'array',
            'durations' => 'array',
            'hourly_rate' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function hours(): HasMany
    {
        return $this->hasMany(StudioHour::class)->orderBy('weekday');
    }

    public function closures(): HasMany
    {
        return $this->hasMany(StudioClosure::class)->orderBy('starts_at');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(StudioBooking::class);
    }

    /** Allowed durations in minutes, sorted (defaults to 1–4 h + full day). */
    public function allowedDurations(): array
    {
        $d = collect($this->durations ?: [60, 120, 180, 240, 480])->map(fn ($m) => (int) $m)->filter(fn ($m) => $m >= 15 && $m <= 720)->unique()->sort()->values()->all();

        return $d ?: [60];
    }

    public function priceFor(int $minutes): float
    {
        return round((float) $this->hourly_rate * $minutes / 60, 2);
    }

    public function photoUrls(): array
    {
        return collect($this->photos ?: [])->map(fn ($f) => route('studio.photo', ['studio' => $this->id, 'file' => $f]))->all();
    }

    public static function durationLabel(int $minutes): string
    {
        if ($minutes >= 480) {
            return 'Full day (' . intdiv($minutes, 60) . ' h)';
        }
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return trim(($h ? $h . ' h' : '') . ($m ? ' ' . $m . ' min' : ''));
    }
}
