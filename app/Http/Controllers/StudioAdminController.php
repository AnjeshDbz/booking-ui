<?php

namespace App\Http\Controllers;

use App\Models\Studio;
use App\Models\StudioBooking;
use App\Support\Audit;
use App\Support\StudioAvailability;
use App\Support\StudioMailer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

/** Admin: Studio Bookings (admin + staff; payment changes are admin-only, see routes). */
class StudioAdminController extends Controller
{
    public function index(Request $request)
    {
        $tz = StudioAvailability::tz();
        $f = $request->validate([
            'status' => ['nullable', Rule::in(array_merge(['all'], StudioBooking::STATUSES))],
            'studio' => 'nullable|integer',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
            'search' => 'nullable|string|max:100',
            'sort' => 'nullable|in:upcoming,newest',
        ]);

        $q = StudioBooking::with('studio');
        if (($f['status'] ?? 'all') !== 'all') {
            $q->where('status', $f['status']);
        }
        if (!empty($f['studio'])) {
            $q->where('studio_id', $f['studio']);
        }
        if (!empty($f['from'])) {
            $q->where('starts_at', '>=', Carbon::parse($f['from'], $tz)->startOfDay()->utc());
        }
        if (!empty($f['to'])) {
            $q->where('starts_at', '<=', Carbon::parse($f['to'], $tz)->endOfDay()->utc());
        }
        if (!empty($f['search'])) {
            $s = $f['search'];
            $q->where(fn ($w) => $w->where('customer_name', 'like', "%{$s}%")->orWhere('customer_email', 'like', "%{$s}%")
                ->orWhere('reference', 'like', "%{$s}%")->orWhere('company', 'like', "%{$s}%"));
        }
        ($f['sort'] ?? 'upcoming') === 'newest' ? $q->latest() : $q->orderBy('starts_at');

        $bookings = $q->paginate(20)->withQueryString();
        $studios = Studio::orderBy('sort')->orderBy('name')->get();
        $counts = StudioBooking::selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        return view('admin.studio.bookings', compact('bookings', 'studios', 'counts'));
    }

    /** Free start times for the admin form (ignores the booking being edited). */
    public function slots(Request $request)
    {
        $v = $request->validate([
            'studio' => 'required|integer|exists:studios,id',
            'date' => 'required|date_format:Y-m-d',
            'duration' => 'required|integer|between:15,720',
            'ignore' => 'nullable|integer',
        ]);
        $studio = Studio::with('hours')->findOrFail($v['studio']);

        return response()->json(['times' => StudioAvailability::startTimes($studio, $v['date'], (int) $v['duration'], $v['ignore'] ?? null)]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $studio = Studio::with('hours')->findOrFail($data['studio_id']);

        return $this->saveWithLock($studio, $data, null, function () use ($studio, $data, $request) {
            $b = StudioBooking::create($this->attributes($studio, $data));
            Audit::log('studio_booking.created', ['booking' => $b->reference, 'studio' => $studio->id, 'status' => $b->status]);
            $note = $request->boolean('notify_guest') ? $this->notify($b, $b->status === 'confirmed' ? 'confirmed' : 'received') : '';

            return back()->with('success', "Studio booking {$b->reference} created." . $note);
        });
    }

    public function update(Request $request, int $id)
    {
        $booking = StudioBooking::findOrFail($id);
        $data = $this->validated($request);
        $studio = Studio::with('hours')->findOrFail($data['studio_id']);

        $s0 = $booking->localStart();
        $sameSlot = $booking->studio_id == $studio->id && $s0->format('Y-m-d') === $data['date'] && $s0->format('H:i') === $data['start'] && $booking->duration_minutes == (int) $data['duration'] && $booking->status !== 'cancelled';

        return $this->saveWithLock($studio, $data, $booking->id, function () use ($booking, $studio, $data, $request) {
            $before = $booking->only(['studio_id', 'starts_at', 'duration_minutes', 'status']);
            $booking->fill($this->attributes($studio, $data, $booking))->save();
            $rescheduled = $before['studio_id'] != $booking->studio_id || !$booking->starts_at->eq($before['starts_at']) || $before['duration_minutes'] != $booking->duration_minutes;
            Audit::log('studio_booking.updated', ['booking' => $booking->reference, 'fields' => array_keys($booking->getChanges()), 'rescheduled' => $rescheduled]);

            $note = '';
            if ($request->boolean('notify_guest')) {
                $type = $before['status'] !== $booking->status && ($t = StudioMailer::typeForStatus($booking->status)) ? $t : 'updated';
                $note = $this->notify($booking, $type);
            }

            return back()->with('success', "Studio booking {$booking->reference} " . ($rescheduled ? 'rescheduled' : 'updated') . '.' . $note);
        }, $sameSlot);
    }

    public function updateStatus(Request $request, int $id)
    {
        $v = $request->validate(['status' => ['required', Rule::in(StudioBooking::STATUSES)]]);
        $booking = StudioBooking::with('studio.hours')->findOrFail($id);
        $from = $booking->status;

        // Re-opening/approving a cancelled booking must not create an overlap.
        if ($from === 'cancelled' && $v['status'] !== 'cancelled') {
            $s = $booking->localStart();
            if (!StudioAvailability::isFree($booking->studio, $s->format('Y-m-d'), $s->format('H:i'), $booking->duration_minutes, $booking->id)) {
                return back()->withErrors(['status' => 'That time is now taken (or outside opening hours), so this booking can’t be reopened. Reschedule it instead.']);
            }
        }

        $booking->update(['status' => $v['status']]);
        Audit::log('studio_booking.status', ['booking' => $booking->reference, 'from' => $from, 'to' => $v['status']]);
        $note = ($from !== $v['status'] && ($t = StudioMailer::typeForStatus($v['status']))) ? $this->notify($booking, $t) : '';

        return back()->with('success', "Studio booking {$booking->reference} marked {$v['status']}." . $note);
    }

    public function updatePayment(Request $request, int $id)
    {
        $v = $request->validate(['payment_status' => 'required|in:unpaid,paid,refunded']);
        $booking = StudioBooking::findOrFail($id);
        $from = $booking->payment_status;
        $booking->update($v);
        Audit::log('studio_booking.payment', ['booking' => $booking->reference, 'from' => $from, 'to' => $v['payment_status']]);

        return back()->with('success', "Payment for {$booking->reference} marked {$v['payment_status']}.");
    }

    // ---------------------------------------------------------------- helpers

    private function validated(Request $request): array
    {
        $text = ['nullable', 'string', 'max:2000'];

        return $request->validate([
            'studio_id' => 'required|integer|exists:studios,id',
            'date' => 'required|date_format:Y-m-d',
            'start' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'duration' => 'required|integer|between:15,720',
            'customer_name' => ['required', 'string', 'max:100', 'regex:/^[^<>\r\n\t\x00-\x1F]+$/u'],
            'customer_email' => 'required|email:rfc|max:255',
            'customer_phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ().\-]{7,20}$/'],
            'company' => ['nullable', 'string', 'max:150', 'regex:/^[^<>\r\n\t\x00-\x1F]*$/u'],
            'recording_requirements' => $text,
            'equipment_requirements' => $text,
            'notes' => $text,
            'admin_notes' => $text,
            'status' => ['required', Rule::in(StudioBooking::STATUSES)],
        ], [
            'start.regex' => 'Please choose one of the free start times.',
        ]);
    }

    private function attributes(Studio $studio, array $d, ?StudioBooking $existing = null): array
    {
        $starts = StudioAvailability::toUtc($d['date'], $d['start']);
        $duration = (int) $d['duration'];
        $keepPrice = $existing && $existing->studio_id == $studio->id && $existing->duration_minutes == $duration;

        return [
            'studio_id' => $studio->id,
            'starts_at' => $starts,
            'ends_at' => $starts->copy()->addMinutes($duration),
            'duration_minutes' => $duration,
            'customer_name' => trim($d['customer_name']),
            'customer_email' => trim($d['customer_email']),
            'customer_phone' => trim($d['customer_phone']),
            'company' => $d['company'] ?? null,
            'recording_requirements' => $d['recording_requirements'] ?? null,
            'equipment_requirements' => $d['equipment_requirements'] ?? null,
            'notes' => $d['notes'] ?? null,
            'admin_notes' => $d['admin_notes'] ?? null,
            'status' => $d['status'],
            // Keep the original price unless the studio or length changed.
            'hourly_rate' => $keepPrice ? $existing->hourly_rate : $studio->hourly_rate,
            'total_price' => $keepPrice ? $existing->total_price : $studio->priceFor($duration),
        ];
    }

    /** Runs $save only if the time is free (cancelled bookings don't need a free slot). */
    private function saveWithLock(Studio $studio, array $d, ?int $ignoreId, \Closure $save, bool $sameSlot = false)
    {
        $lock = Cache::lock('studio-day:' . $studio->id . '|' . $d['date'], 10);
        if (!$lock->get()) {
            return back()->withInput()->withErrors(['start' => 'This studio is being booked right now. Please try again.']);
        }
        try {
            // Unchanged time (e.g. only notes edited, even on a past booking) needs no re-check.
            if ($d['status'] !== 'cancelled' && !$sameSlot) {
                if (!in_array((int) $d['duration'], $studio->allowedDurations(), true)) {
                    return back()->withInput()->withErrors(['duration' => 'That duration isn’t offered for this studio. Change it in Studios & Availability first.']);
                }
                if (!$this->freeForAdmin($studio, $d['date'], $d['start'], (int) $d['duration'], $ignoreId)) {
                    return back()->withInput()->withErrors(['start' => 'That time overlaps another booking, a closure or the buffer time, or is outside opening hours.']);
                }
            }

            return $save();
        } finally {
            $lock->release();
        }
    }

    /** Same rules as guests, except staff may book inside the minimum-notice window. */
    private function freeForAdmin(Studio $studio, string $date, string $start, int $duration, ?int $ignoreId): bool
    {
        $orig = $studio->min_notice_hours;
        $studio->min_notice_hours = 0;
        try {
            return StudioAvailability::isFree($studio, $date, $start, $duration, $ignoreId);
        } finally {
            $studio->min_notice_hours = $orig;
        }
    }

    private function notify(StudioBooking $b, string $type): string
    {
        $sent = StudioMailer::toGuest($b, $type);

        return $sent ? (\App\Support\BookingMailer::delivering() ? ' Email sent to the guest.' : ' Email written to the mail log.') : ' The email to the guest could not be sent.';
    }
}
