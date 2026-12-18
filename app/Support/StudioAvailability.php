<?php

namespace App\Support;

use App\Models\Studio;
use App\Models\StudioBooking;
use Carbon\Carbon;
use Carbon\CarbonImmutable;

/**
 * Free start times for a studio, computed on the server.
 *
 * Opening hours are studio-local (config booking.timezone); bookings and closures are UTC.
 * A start time is free when the whole session [start, start + duration] fits inside opening
 * hours, respects minimum notice and the booking window, and keeps `buffer_minutes` clear of
 * every other active booking and closure on that studio.
 */
class StudioAvailability
{
    public static function tz(): string
    {
        return config('booking.timezone', 'Asia/Kolkata');
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::tz());
    }

    /**
     * @param string $date Y-m-d in studio-local time
     * @return string[] free start times, "H:i" studio-local
     */
    public static function startTimes(Studio $studio, string $date, int $duration, ?int $ignoreBookingId = null): array
    {
        $tz = self::tz();
        try {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, $tz);
        } catch (\Throwable $e) {
            return [];
        }
        if (!$day || $day->format('Y-m-d') !== $date || !in_array($duration, $studio->allowedDurations(), true)) {
            return [];
        }

        $now = self::now();
        if ($day->lt($now->startOfDay()) || $day->gt($now->startOfDay()->addDays($studio->max_days_ahead))) {
            return [];
        }

        $hours = $studio->hours->firstWhere('weekday', $day->dayOfWeek);
        if (!$hours) {
            return [];
        }
        $open = CarbonImmutable::parse($date . ' ' . $hours->opens_at, $tz);
        $close = CarbonImmutable::parse($date . ' ' . $hours->closes_at, $tz);
        if ($close->lte($open)) {
            return [];
        }

        $earliest = $now->addHours($studio->min_notice_hours);
        $buffer = (int) $studio->buffer_minutes;
        $step = max(15, (int) $studio->slot_interval);

        // Everything that could collide that day (UTC), with buffer applied to bookings.
        $busy = self::busyRanges($studio, $open->subMinutes($buffer)->utc(), $close->addMinutes($buffer)->utc(), $ignoreBookingId);

        $out = [];
        for ($start = $open; $start->addMinutes($duration)->lte($close); $start = $start->addMinutes($step)) {
            if ($start->lt($earliest)) {
                continue;
            }
            $s = $start->utc();
            $e = $s->addMinutes($duration);
            if (!self::collides($s, $e, $busy)) {
                $out[] = $start->format('H:i');
            }
        }

        return $out;
    }

    /** Is this exact session free? (Final server-side check before saving.) */
    public static function isFree(Studio $studio, string $date, string $time, int $duration, ?int $ignoreBookingId = null): bool
    {
        return in_array($time, self::startTimes($studio, $date, $duration, $ignoreBookingId), true);
    }

    /**
     * Days in a month with at least one free start for the shortest duration.
     * @return array<string,bool> ['2026-12-20' => true, …]
     */
    public static function monthDays(Studio $studio, string $month, int $duration): array
    {
        try {
            $first = CarbonImmutable::createFromFormat('!Y-m', $month, self::tz())->startOfMonth();
        } catch (\Throwable $e) {
            return [];
        }
        $days = [];
        for ($d = $first; $d->month === $first->month; $d = $d->addDay()) {
            $days[$d->format('Y-m-d')] = (bool) self::startTimes($studio, $d->format('Y-m-d'), $duration);
        }

        return $days;
    }

    /** UTC [start, end] ranges that block bookings: active bookings ± buffer, and closures. */
    private static function busyRanges(Studio $studio, CarbonImmutable $from, CarbonImmutable $to, ?int $ignoreId): array
    {
        $buffer = (int) $studio->buffer_minutes;
        $ranges = [];

        $bookings = StudioBooking::active()->where('studio_id', $studio->id)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->where('starts_at', '<', $to->addMinutes($buffer))
            ->where('ends_at', '>', $from->subMinutes($buffer))
            ->get(['starts_at', 'ends_at']);
        foreach ($bookings as $b) {
            $ranges[] = [CarbonImmutable::parse($b->starts_at)->subMinutes($buffer), CarbonImmutable::parse($b->ends_at)->addMinutes($buffer)];
        }

        foreach ($studio->closures()->where('starts_at', '<', $to)->where('ends_at', '>', $from)->get(['starts_at', 'ends_at']) as $c) {
            $ranges[] = [CarbonImmutable::parse($c->starts_at), CarbonImmutable::parse($c->ends_at)];
        }

        return $ranges;
    }

    private static function collides(CarbonImmutable $s, CarbonImmutable $e, array $busy): bool
    {
        foreach ($busy as [$bs, $be]) {
            if ($s->lt($be) && $e->gt($bs)) {
                return true;
            }
        }

        return false;
    }

    /** Studio-local date + "H:i" → UTC Carbon. */
    public static function toUtc(string $date, string $time): Carbon
    {
        return Carbon::parse($date . ' ' . $time, self::tz())->utc();
    }
}
