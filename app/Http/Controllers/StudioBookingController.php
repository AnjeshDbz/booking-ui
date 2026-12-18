<?php

namespace App\Http\Controllers;

use App\Models\Studio;
use App\Models\StudioBooking;
use App\Support\SpamGuard;
use App\Support\StudioAvailability;
use App\Support\StudioMailer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/** Public studio booking: /studio */
class StudioBookingController extends Controller
{
    public function index()
    {
        $studios = Studio::with('hours')->where('is_active', true)->orderBy('sort')->orderBy('name')->get();
        $formStamp = SpamGuard::stamp();

        // Only what the page needs (no booking data leaves the server).
        $studioData = $studios->map(fn (Studio $s) => [
            'id' => $s->id,
            'name' => $s->name,
            'rate' => (float) $s->hourly_rate,
            'durations' => collect($s->allowedDurations())->map(fn ($m) => ['minutes' => $m, 'label' => Studio::durationLabel($m), 'price' => $s->priceFor($m)])->all(),
            'max_days' => (int) $s->max_days_ahead,
            'open_days' => $s->hours->pluck('weekday')->map(fn ($d) => (int) $d)->values()->all(),
        ])->values();

        return view('studio.index', compact('studios', 'studioData', 'formStamp'));
    }

    /** GET /studio/availability?studio=1&month=2026-12&duration=120  → days with free times */
    /** GET /studio/availability?studio=1&date=2026-12-20&duration=120 → free start times */
    public function availability(Request $request)
    {
        $v = $request->validate([
            'studio' => 'required|integer',
            'duration' => 'required|integer|between:15,720',
            'date' => 'nullable|date_format:Y-m-d',
            'month' => 'nullable|date_format:Y-m',
        ]);
        $studio = Studio::with('hours')->where('is_active', true)->findOrFail($v['studio']);

        if (!empty($v['date'])) {
            $times = StudioAvailability::startTimes($studio, $v['date'], (int) $v['duration']);

            return response()->json(['date' => $v['date'], 'times' => array_map(fn ($t) => [
                'value' => $t,
                'label' => \Carbon\Carbon::createFromFormat('H:i', $t)->format('g:i A'),
                'end' => \Carbon\Carbon::createFromFormat('H:i', $t)->addMinutes((int) $v['duration'])->format('g:i A'),
            ], $times)]);
        }

        $month = $v['month'] ?? StudioAvailability::now()->format('Y-m');

        return response()->json(['month' => $month, 'days' => StudioAvailability::monthDays($studio, $month, (int) $v['duration'])]);
    }

    public function store(Request $request)
    {
        if ($problem = SpamGuard::check($request)) {
            Log::notice('studio.rejected_bot', ['ip' => $request->ip()]);

            return response()->json(['message' => $problem], 422);
        }

        $text = ['nullable', 'string', 'max:2000'];
        $v = $request->validate([
            'studio_id' => 'required|integer|exists:studios,id',
            'date' => 'required|date_format:Y-m-d',
            'start' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'duration' => 'required|integer|between:15,720',
            'full_name' => ['required', 'string', 'min:2', 'max:100', 'regex:/^[^<>\r\n\t\x00-\x1F]+$/u'],
            'email' => 'required|email:rfc|max:255',
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ().\-]{7,20}$/'],
            'company' => ['nullable', 'string', 'max:150', 'regex:/^[^<>\r\n\t\x00-\x1F]*$/u'],
            'recording_requirements' => $text,
            'equipment_requirements' => $text,
            'notes' => $text,
        ], [
            'full_name.regex' => 'Please use only letters and normal punctuation in your name.',
            'company.regex' => 'Please use only letters and normal punctuation in the company name.',
            'phone.regex' => 'Please enter a valid phone number (digits, spaces, + and dashes only).',
            'start.regex' => 'Please choose one of the available times.',
        ]);

        $studio = Studio::with('hours')->where('is_active', true)->find($v['studio_id']);
        if (!$studio) {
            return $this->slotError('That studio isn’t taking bookings right now.', 'studio_id');
        }
        $duration = (int) $v['duration'];
        if (!in_array($duration, $studio->allowedDurations(), true)) {
            return $this->slotError('Please choose one of the available durations.', 'duration');
        }

        // One booking at a time per studio+day; the free-time check runs inside the lock.
        $lock = Cache::lock('studio-day:' . $studio->id . '|' . $v['date'], 10);
        if (!$lock->get()) {
            return response()->json(['message' => 'Someone is booking this studio right now. Please try again in a few seconds.'], 409);
        }
        try {
            if (!StudioAvailability::isFree($studio, $v['date'], $v['start'], $duration)) {
                return $this->slotError('Sorry, that time is no longer available. Please choose another.', 'start', 409);
            }

            $starts = StudioAvailability::toUtc($v['date'], $v['start']);
            $booking = StudioBooking::create([
                'studio_id' => $studio->id,
                'starts_at' => $starts,
                'ends_at' => $starts->copy()->addMinutes($duration),
                'duration_minutes' => $duration,
                'customer_name' => trim($v['full_name']),
                'customer_email' => trim($v['email']),
                'customer_phone' => trim($v['phone']),
                'company' => isset($v['company']) ? trim($v['company']) : null,
                'recording_requirements' => $v['recording_requirements'] ?? null,
                'equipment_requirements' => $v['equipment_requirements'] ?? null,
                'notes' => $v['notes'] ?? null,
                'hourly_rate' => $studio->hourly_rate,
                'total_price' => $studio->priceFor($duration),
                'status' => 'pending',
            ]);
        } finally {
            $lock->release();
        }

        StudioMailer::toGuest($booking, 'received');
        StudioMailer::toAdmin($booking);

        return response()->json(['reference' => $booking->reference, 'redirect' => $booking->confirmationUrl()]);
    }

    /** Signed link only (see routes). */
    public function confirmation(string $reference)
    {
        $booking = StudioBooking::with('studio')->where('reference', $reference)->firstOrFail();

        return view('studio.confirmation', compact('booking'));
    }

    /** Studio photos are stored outside public/ and served here with a fixed image type. */
    public function photo(Studio $studio, string $file)
    {
        abort_unless(in_array($file, $studio->photos ?: [], true), 404);
        $path = 'studio-photos/' . $studio->id . '/' . $file;
        abort_unless(Storage::disk('local')->exists($path), 404);
        $mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? null;
        abort_unless($mime, 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
            'Cache-Control' => 'public, max-age=604800',
        ]);
    }

    private function slotError(string $msg, string $field, int $status = 422)
    {
        return response()->json(['message' => $msg, 'errors' => [$field => [$msg]]], $status);
    }
}
