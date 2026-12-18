<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\WeeklySchedule;
use App\Support\Audit;
use App\Support\BookingHolds;
use App\Support\BookingMailer;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class AdminController extends Controller
{
    public const STATUSES = ['pending', 'confirmed', 'completed', 'cancelled'];

    public function dashboard()
    {
        BookingHolds::releaseOccasionally();
        $today = Carbon::today()->toDateString();

        $stats = [
            'total_appointments' => Appointment::count(),
            'upcoming_appointments' => Appointment::whereDate('appointment_date', '>=', $today)
                ->whereIn('status', ['pending', 'confirmed'])->count(),
            'pending_appointments' => Appointment::where('status', 'pending')->count(),
            'completed_appointments' => Appointment::where('status', 'completed')->count(),
            'cancelled_appointments' => Appointment::where('status', 'cancelled')->count(),
            'total_services' => Service::count(),
            'total_revenue' => Appointment::where('payment_status', 'paid')
                ->join('services', 'appointments.service_id', '=', 'services.id')
                ->sum('services.price'),
        ];

        $upcoming = $this->sortBySchedule(
            Appointment::with('service')
                ->whereDate('appointment_date', '>=', $today)
                ->whereIn('status', ['pending', 'confirmed'])
                ->get()
        )->take(6);

        // Bookings that need an admin decision.
        $staleRequests = Appointment::with('service')
            ->where('status', 'pending')
            ->where('created_at', '<', now()->subDay())
            ->oldest()->take(5)->get();

        $pastOpen = Appointment::with('service')
            ->whereDate('appointment_date', '<', $today)
            ->where('status', 'confirmed')
            ->orderByDesc('appointment_date')->take(5)->get();

        $recent_appointments = Appointment::with('service')->latest()->take(8)->get();

        // ---- Studio bookings (separate module) + combined figures
        $studioReady = \Illuminate\Support\Facades\Schema::hasTable('studio_bookings');
        $studio = ['total' => 0, 'upcoming' => 0, 'pending' => 0, 'confirmed' => 0, 'completed' => 0];
        $studioUpcoming = collect();
        $studioStale = collect();
        $studioPastOpen = collect();
        if ($studioReady) {
            $sb = \App\Models\StudioBooking::query();
            $studio = [
                'total' => (clone $sb)->count(),
                'upcoming' => (clone $sb)->where('ends_at', '>=', now())->whereIn('status', ['pending', 'confirmed'])->count(),
                'pending' => (clone $sb)->where('status', 'pending')->count(),
                'confirmed' => (clone $sb)->where('status', 'confirmed')->count(),
                'completed' => (clone $sb)->where('status', 'completed')->count(),
            ];
            $studioUpcoming = \App\Models\StudioBooking::with('studio')->where('ends_at', '>=', now())
                ->whereIn('status', ['pending', 'confirmed'])->orderBy('starts_at')->take(6)->get();
            $studioStale = \App\Models\StudioBooking::with('studio')->where('status', 'pending')
                ->where('created_at', '<', now()->subDay())->oldest()->take(5)->get();
            $studioPastOpen = \App\Models\StudioBooking::with('studio')->where('status', 'confirmed')
                ->where('ends_at', '<', now())->orderByDesc('starts_at')->take(5)->get();
        }
        $podcastConfirmed = Appointment::where('status', 'confirmed')->count();
        $combined = [
            'upcoming' => $stats['upcoming_appointments'] + $studio['upcoming'],
            'pending' => $stats['pending_appointments'] + $studio['pending'],
            'confirmed' => $podcastConfirmed + $studio['confirmed'],
            'completed' => $stats['completed_appointments'] + $studio['completed'],
        ];

        // One upcoming list across both types, by real start time (studio-local).
        $tz = config('booking.timezone', 'Asia/Kolkata');
        $upcomingItems = $upcoming->map(fn ($a) => [
            'type' => 'podcast',
            'at' => Carbon::parse(Carbon::parse($a->appointment_date)->format('Y-m-d') . ' ' . $a->appointment_time, $tz),
            'title' => $a->customer_name,
            'sub' => $a->appointment_time . ' · ' . ($a->service->name ?? '—'),
            'status' => $a->status,
            'payload' => $a->toAdminPayload(),
        ])->concat($studioUpcoming->map(fn ($b) => [
            'type' => 'studio',
            'at' => $b->localStart(),
            'title' => $b->customer_name . ($b->company ? ' · ' . $b->company : ''),
            'sub' => $b->localStart()->format('g:i A') . ' · ' . ($b->studio->name ?? 'Studio') . ' · ' . \App\Models\Studio::durationLabel($b->duration_minutes),
            'status' => $b->status,
            'payload' => $b->toAdminPayload(),
        ]))->sortBy(fn ($i) => $i['at']->timestamp)->values()->take(8);

        return view('admin.dashboard', compact('stats', 'recent_appointments', 'upcoming', 'staleRequests', 'pastOpen', 'studio', 'combined', 'upcomingItems', 'studioStale', 'studioPastOpen', 'studioReady'));
    }

    public function appointments(Request $request)
    {
        BookingHolds::releaseOccasionally();
        $query = Appointment::with('service')->latest();

        if ($request->has('status') && $request->status != 'all') {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('customer_name', 'like', "%{$search}%")
                  ->orWhere('customer_email', 'like', "%{$search}%")
                  ->orWhere('customer_phone', 'like', "%{$search}%");
            });
        }

        $appointments = $query->paginate(20)->withQueryString();
        $services = Service::all();
        $statusCounts = Appointment::select('status', DB::raw('count(*) as c'))
            ->groupBy('status')->pluck('c', 'status');

        return view('admin.appointments', compact('appointments', 'services', 'statusCounts'));
    }


    /** Customers & guests across podcast and studio bookings, grouped by email. */
    public function guests(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $like = fn ($q, array $cols) => $q->where(function ($w) use ($cols, $search) {
            foreach ($cols as $c) {
                $w->orWhere($c, 'like', "%{$search}%");
            }
        });

        // Podcast side (same aggregates as before).
        $pq = Appointment::query()
            ->leftJoin('services', 'appointments.service_id', '=', 'services.id')
            ->select([
                'appointments.customer_email',
                DB::raw('MAX(appointments.customer_name) as customer_name'),
                DB::raw('MAX(appointments.customer_phone) as customer_phone'),
                DB::raw('COUNT(*) as bookings_count'),
                DB::raw("SUM(CASE WHEN appointments.status = 'completed' THEN 1 ELSE 0 END) as completed_count"),
                DB::raw("SUM(CASE WHEN appointments.payment_status = 'paid' THEN services.price ELSE 0 END) as total_paid"),
                DB::raw('MAX(appointments.appointment_date) as last_date'),
            ])
            ->groupBy('appointments.customer_email');
        if ($search !== '') {
            $like($pq, ['appointments.customer_name', 'appointments.customer_email', 'appointments.customer_phone']);
        }

        $rows = [];
        foreach ($pq->get() as $r) {
            $k = mb_strtolower($r->customer_email);
            $rows[$k] = (object) [
                'customer_email' => $r->customer_email, 'customer_name' => $r->customer_name, 'customer_phone' => $r->customer_phone,
                'podcast_count' => (int) $r->bookings_count, 'studio_count' => 0, 'company' => null,
                'completed_count' => (int) $r->completed_count, 'total_paid' => (float) $r->total_paid,
                'last_date' => \Carbon\Carbon::parse($r->last_date)->format('Y-m-d'),
            ];
        }

        // Studio side.
        if (\Illuminate\Support\Facades\Schema::hasTable('studio_bookings')) {
            $sq = \App\Models\StudioBooking::query()->select([
                'customer_email',
                DB::raw('MAX(customer_name) as customer_name'),
                DB::raw('MAX(customer_phone) as customer_phone'),
                DB::raw('MAX(company) as company'),
                DB::raw('COUNT(*) as bookings_count'),
                DB::raw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_count"),
                DB::raw("SUM(CASE WHEN payment_status = 'paid' THEN total_price ELSE 0 END) as total_paid"),
                DB::raw('MAX(starts_at) as last_at'),
            ])->groupBy('customer_email');
            if ($search !== '') {
                $like($sq, ['customer_name', 'customer_email', 'customer_phone', 'company', 'reference']);
            }
            $tz = config('booking.timezone', 'Asia/Kolkata');
            foreach ($sq->get() as $r) {
                $k = mb_strtolower($r->customer_email);
                $last = \Carbon\Carbon::parse($r->last_at, 'UTC')->setTimezone($tz)->format('Y-m-d');
                $row = $rows[$k] ?? (object) [
                    'customer_email' => $r->customer_email, 'customer_name' => $r->customer_name, 'customer_phone' => $r->customer_phone,
                    'podcast_count' => 0, 'studio_count' => 0, 'company' => null, 'completed_count' => 0, 'total_paid' => 0.0, 'last_date' => $last,
                ];
                $row->studio_count = (int) $r->bookings_count;
                $row->company = $r->company;
                $row->completed_count += (int) $r->completed_count;
                $row->total_paid += (float) $r->total_paid;
                $row->last_date = max($row->last_date, $last);
                $rows[$k] = $row;
            }
        }

        $all = collect($rows)->sortByDesc('last_date')->values();
        $page = max(1, (int) $request->query('page', 1));
        $guests = new \Illuminate\Pagination\LengthAwarePaginator($all->forPage($page, 20)->values(), $all->count(), 20, $page, [
            'path' => $request->url(), 'query' => $request->query(),
        ]);
        $totalGuests = $search === '' ? $all->count() : collect($rows)->count();

        // Selected guest: combined history, newest first.
        $selected = null;
        $history = collect();
        if ($request->filled('guest')) {
            $email = (string) $request->query('guest');
            $tz = config('booking.timezone', 'Asia/Kolkata');
            $history = Appointment::with('service')->where('customer_email', $email)->get()->map(fn ($a) => [
                'type' => 'podcast',
                'at' => \Carbon\Carbon::parse(\Carbon\Carbon::parse($a->appointment_date)->format('Y-m-d') . ' ' . $a->appointment_time, $tz),
                'title' => $a->service->name ?? '—',
                'sub' => $a->appointment_time . ' · ' . $a->ref . ($a->notes ? ' · has notes' : ''),
                'status' => $a->status,
                'paid' => $a->payment_status === 'paid' ? (float) ($a->service->price ?? 0) : 0,
                'created_at' => $a->created_at,
                'open' => 'openBooking',
                'payload' => $a->toAdminPayload(),
                'name' => $a->customer_name, 'phone' => $a->customer_phone, 'company' => null,
            ]);
            if (\Illuminate\Support\Facades\Schema::hasTable('studio_bookings')) {
                $history = $history->concat(\App\Models\StudioBooking::with('studio')->where('customer_email', $email)->get()->map(fn ($b) => [
                    'type' => 'studio',
                    'at' => $b->localStart(),
                    'title' => $b->studio->name ?? 'Studio',
                    'sub' => $b->localStart()->format('g:i A') . ' · ' . \App\Models\Studio::durationLabel($b->duration_minutes) . ' · ' . $b->reference,
                    'status' => $b->status,
                    'paid' => $b->payment_status === 'paid' ? (float) $b->total_price : 0,
                    'created_at' => $b->created_at,
                    'open' => 'openStudioBooking',
                    'payload' => $b->toAdminPayload(),
                    'name' => $b->customer_name, 'phone' => $b->customer_phone, 'company' => $b->company,
                ]));
            }
            $history = $history->sortByDesc(fn ($h) => $h['at']->timestamp)->values();
            if ($history->isNotEmpty()) {
                $first = $history->first();
                $selected = (object) [
                    'customer_name' => $first['name'], 'customer_email' => $email, 'customer_phone' => $first['phone'],
                    'company' => $history->pluck('company')->filter()->first(),
                    'initials' => collect(preg_split('/\s+/', trim((string) $first['name'])))->filter()->take(2)->map(fn ($n) => mb_strtoupper(mb_substr($n, 0, 1)))->implode(''),
                ];
            }
        }

        return view('admin.guests', compact('guests', 'totalGuests', 'selected', 'history'));
    }

    public function services()
    {
        $services = Service::withCount('appointments')->get();
        return view('admin.services', compact('services'));
    }

    public function calendar(Request $request)
    {
        $date = $request->has('date') ? Carbon::parse($request->date) : Carbon::now();
        $startOfWeek = $date->copy()->startOfWeek(Carbon::MONDAY);

        $weekDates = [];
        for ($i = 0; $i < 7; $i++) {
            $weekDates[] = $startOfWeek->copy()->addDays($i);
        }

        $type = in_array($request->query('type'), ['podcast', 'studio'], true) ? $request->query('type') : 'all';

        $appointments = $type === 'studio' ? collect() : Appointment::with('service')
            ->whereBetween('appointment_date', [
                $startOfWeek->format('Y-m-d'),
                $startOfWeek->copy()->endOfWeek(Carbon::SUNDAY)->format('Y-m-d')
            ])
            ->get();

        // Studio bookings in the same week (stored UTC, shown in studio-local time).
        $studioBookings = collect();
        if ($type !== 'podcast' && \Illuminate\Support\Facades\Schema::hasTable('studio_bookings')) {
            $tz = config('booking.timezone', 'Asia/Kolkata');
            $weekStartLocal = Carbon::parse($startOfWeek->format('Y-m-d'), $tz)->startOfDay();
            $studioBookings = \App\Models\StudioBooking::with('studio')
                ->where('starts_at', '>=', $weekStartLocal->copy()->utc())
                ->where('starts_at', '<', $weekStartLocal->copy()->addDays(7)->utc())
                ->get();
        }

        // Visible hour range: business hours, stretched to fit any booking outside them.
        $startHour = 9;
        $endHour = 18;
        foreach ($appointments as $a) {
            $start = self::timeToMinutes($a->appointment_time);
            $end = $start + ($a->service->duration ?? 30);
            $startHour = min($startHour, intdiv($start, 60));
            $endHour = max($endHour, (int) ceil($end / 60));
        }
        foreach ($studioBookings as $b) {
            $s = $b->localStart();
            $startHour = min($startHour, $s->hour);
            $endHour = min(24, max($endHour, (int) ceil(($s->hour * 60 + $s->minute + $b->duration_minutes) / 60)));
        }

        // Group by day and lay out overlapping bookings side by side.
        $events = array_fill(0, 7, []);
        foreach ($appointments as $a) {
            $dayIdx = Carbon::parse($a->appointment_date)->diffInDays($startOfWeek, true);
            $dayIdx = (int) round($dayIdx);
            if ($dayIdx < 0 || $dayIdx > 6) {
                continue;
            }
            $start = self::timeToMinutes($a->appointment_time);
            $events[$dayIdx][] = [
                'type' => 'podcast',
                'appointment' => $a,
                'start' => $start,
                'end' => $start + max(15, $a->service->duration ?? 30),
            ];
        }
        foreach ($studioBookings as $b) {
            $s = $b->localStart();
            $dayIdx = (int) round(Carbon::parse($s->format('Y-m-d'))->diffInDays($startOfWeek, true));
            if ($dayIdx < 0 || $dayIdx > 6) {
                continue;
            }
            $start = $s->hour * 60 + $s->minute;
            $events[$dayIdx][] = [
                'type' => 'studio',
                'studio_booking' => $b,
                'start' => $start,
                'end' => min(24 * 60, $start + $b->duration_minutes),
            ];
        }
        foreach ($events as $i => $dayEvents) {
            $events[$i] = $this->layoutDay($dayEvents);
        }

        $services = Service::all();

        return view('admin.calendar', compact('appointments', 'studioBookings', 'weekDates', 'date', 'services', 'events', 'startHour', 'endHour', 'type'));
    }

    public function storeService(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'duration' => 'required|integer|min:1',
            'price' => 'required|numeric|min:0',
            'description' => 'nullable|string',
        ]);

        $service = Service::create($validated);
        Audit::log('service.created', ['service' => $service->id, 'name' => $service->name, 'price' => $service->price]);
        return back()->with('success', 'Service created successfully.');
    }

    public function updateService(Request $request, $id)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'duration' => 'required|integer|min:1',
            'price' => 'required|numeric|min:0',
            'description' => 'nullable|string',
        ]);

        $service = Service::findOrFail($id);
        $service->update($validated);
        Audit::log('service.updated', ['service' => $service->id, 'changes' => $service->getChanges()]);
        return back()->with('success', 'Service updated successfully.');
    }

    public function storeManualAppointment(Request $request)
    {
        $validated = $request->validate($this->appointmentRules(self::STATUSES));

        if ($blocked = $this->schemaGuard($validated)) {
            return $blocked;
        }

        if ($clash = $this->clashResponse($request, $validated)) {
            return $clash;
        }

        $appointment = Appointment::create($validated);
        Audit::log('booking.created', ['booking' => $appointment->id, 'date' => $appointment->appointment_date, 'time' => $appointment->appointment_time, 'status' => $appointment->status]);

        $note = '';
        if ($request->boolean('notify_guest') && ($type = BookingMailer::typeForStatus($appointment->status))) {
            $note = BookingMailer::note(BookingMailer::toGuest($appointment, $type));
        }

        return back()->with('success', 'Booking created successfully.' . $note);
    }

    public function updateAppointment(Request $request, $id)
    {
        $appointment = Appointment::findOrFail($id);
        $validated = $request->validate($this->appointmentRules(self::STATUSES));

        if ($blocked = $this->schemaGuard($validated)) {
            return $blocked;
        }

        if ($clash = $this->clashResponse($request, $validated, $appointment->id)) {
            return $clash;
        }

        $oldStatus = $appointment->status;
        $appointment->update($validated);
        Audit::log('booking.updated', ['booking' => $appointment->id, 'fields' => array_keys($appointment->getChanges())]);

        $note = '';
        if ($request->boolean('notify_guest')) {
            // A status change gets its own email (confirmed / cancelled / completed); anything else is "updated".
            $type = $appointment->status !== $oldStatus && $appointment->status !== 'pending'
                ? BookingMailer::typeForStatus($appointment->status)
                : 'updated';
            $note = BookingMailer::note(BookingMailer::toGuest($appointment, $type));
        }

        return back()->with('success', 'Booking #' . str_pad($appointment->id, 5, '0', STR_PAD_LEFT) . ' updated.' . $note);
    }

    public function deleteService($id)
    {
        $service = Service::findOrFail($id);
        if ($service->appointments()->exists()) {
            return back()->withErrors(['service' => 'Cannot delete service with existing appointments.']);
        }
        $service->delete();
        Audit::log('service.deleted', ['service' => $service->id, 'name' => $service->name]);
        return back()->with('success', 'Service deleted successfully.');
    }

    public function updateAppointmentStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => 'required|in:pending,confirmed,completed,cancelled',
        ]);

        if ($blocked = $this->schemaGuard($validated)) {
            return $blocked;
        }

        $appointment = Appointment::findOrFail($id);
        $changed = $appointment->status !== $validated['status'];
        $from = $appointment->status;
        $appointment->update($validated);
        Audit::log('booking.status', ['booking' => $appointment->id, 'from' => $from, 'to' => $validated['status']]);

        // Tell the guest when a booking is approved, cancelled/rejected or completed.
        $note = '';
        if ($changed && in_array($validated['status'], ['confirmed', 'cancelled', 'completed'], true)) {
            $note = BookingMailer::note(BookingMailer::toGuest($appointment, BookingMailer::typeForStatus($validated['status'])));
        }

        return back()->with('success', "Booking marked as {$validated['status']}." . $note);
    }

    public function deleteAppointment($id)
    {
        $appointment = Appointment::findOrFail($id);
        $appointment->delete();
        Audit::log('booking.deleted', ['booking' => $appointment->id, 'date' => $appointment->appointment_date, 'time' => $appointment->appointment_time]);
        return back()->with('success', 'Appointment deleted successfully.');
    }

    public function timeslots(Request $request)
    {
        $day = $request->query('day', 'Monday');
        $slots = WeeklySchedule::where('day_of_week', $day)
            ->get()
            ->sortBy(function ($slot) {
                return strtotime($slot->time_slot);
            });
        $dayCounts = WeeklySchedule::select('day_of_week', DB::raw('SUM(is_active) as active'), DB::raw('COUNT(*) as total'))
            ->groupBy('day_of_week')->get()->keyBy('day_of_week');

        return view('admin.timeslots', compact('slots', 'day', 'dayCounts'));
    }

    public function toggleSlot(Request $request, $id)
    {
        $slot = WeeklySchedule::findOrFail($id);
        $slot->update(['is_active' => !$slot->is_active]);
        Audit::log('timeslot.toggled', ['day' => $slot->day_of_week, 'time' => $slot->time_slot, 'active' => (bool) $slot->is_active]);

        return response()->json(['success' => true, 'is_active' => $slot->is_active]);
    }

    public function storeSlot(Request $request)
    {
        $validated = $request->validate([
            'day_of_week' => 'required|in:Monday,Tuesday,Wednesday,Thursday,Friday,Saturday,Sunday',
            'time' => ['required', 'string', 'regex:/^(0?[1-9]|1[0-2]):[0-5][0-9]$/'],
            'ampm' => 'required|in:AM,PM',
        ], [
            'time.regex' => 'Enter the time as hh:mm, for example 10:30.',
        ]);

        [$h, $m] = explode(':', trim($validated['time']));
        $time_slot = str_pad($h, 2, '0', STR_PAD_LEFT) . ':' . $m . ' ' . $validated['ampm'];

        $exists = WeeklySchedule::where('day_of_week', $validated['day_of_week'])
            ->where('time_slot', $time_slot)->exists();
        if ($exists) {
            return back()->withErrors(['time' => "{$time_slot} already exists for {$validated['day_of_week']}."]);
        }

        WeeklySchedule::create([
            'day_of_week' => $validated['day_of_week'],
            'time_slot' => $time_slot,
            'is_active' => true,
        ]);
        Audit::log('timeslot.created', ['day' => $validated['day_of_week'], 'time' => $time_slot]);

        return back()->with('success', "Added {$time_slot} to {$validated['day_of_week']}.");
    }

    public function deleteSlot($id)
    {
        $slot = WeeklySchedule::findOrFail($id);
        $slot->delete();
        Audit::log('timeslot.deleted', ['day' => $slot->day_of_week, 'time' => $slot->time_slot]);

        return back()->with('success', 'Time slot deleted successfully.');
    }

    // ----------------------------------------------------------------- helpers

    /**
     * Until the 2026_12_18 migrations run: drop notes, and refuse the 'completed'
     * status (the old enum rejects it) with a clear message instead of a SQL error.
     */
    private function schemaGuard(array &$validated)
    {
        if (!Appointment::supports('notes')) {
            unset($validated['notes']);
        }
        if (($validated['status'] ?? null) === 'completed' && !Appointment::supports('completed')) {
            return back()->withInput()->withErrors(['status' => '"Completed" needs a database update first: run php artisan migrate.']);
        }

        return null;
    }

    private function appointmentRules(array $statuses): array
    {
        return [
            'service_id' => 'required|exists:services,id',
            'customer_name' => 'required|string|max:255',
            'customer_email' => 'required|email|max:255',
            'customer_phone' => 'required|string|max:20',
            'appointment_date' => 'required|date',
            'appointment_time' => 'required|string|max:20',
            'status' => 'required|in:' . implode(',', $statuses),
            'notes' => 'nullable|string|max:2000',
        ];
    }

    /**
     * Warn (rather than block) when another active booking already holds the slot.
     * Ticking "book anyway" in the form re-submits with allow_clash=1.
     */
    private function clashResponse(Request $request, array $data, ?int $ignoreId = null)
    {
        if ($request->boolean('allow_clash') || ($data['status'] ?? null) === 'cancelled') {
            return null;
        }

        $clash = Appointment::whereDate('appointment_date', $data['appointment_date'])
            ->where('appointment_time', $data['appointment_time'])
            ->blockingSlot()
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->first();

        if (!$clash) {
            return null;
        }

        return back()->withInput()->withErrors([
            'appointment_time' => "This slot is already booked by {$clash->customer_name} (#" . str_pad($clash->id, 5, '0', STR_PAD_LEFT) . '). Tick "Book anyway" to save it regardless.',
        ])->with('clash', true);
    }

    /** Active weekly slots, by weekday and as one sorted list, for time pickers. */
    public static function slotOptions(): array
    {
        $slots = WeeklySchedule::where('is_active', true)->get();
        $sort = fn (Collection $c) => $c->unique()->sortBy(fn ($t) => self::timeToMinutes($t))->values();

        return [
            'byDay' => $slots->groupBy('day_of_week')->map(fn ($g) => $sort($g->pluck('time_slot')))->toArray(),
            'all' => $sort($slots->pluck('time_slot'))->toArray(),
        ];
    }

    private function sortBySchedule(Collection $appointments): Collection
    {
        return $appointments->sortBy(fn ($a) => Carbon::parse($a->appointment_date)->format('Ymd')
            . str_pad(self::timeToMinutes($a->appointment_time), 4, '0', STR_PAD_LEFT))->values();
    }

    public static function timeToMinutes(?string $time): int
    {
        try {
            $t = Carbon::parse($time);
            return $t->hour * 60 + $t->minute;
        } catch (\Throwable $e) {
            return 9 * 60;
        }
    }

    /** Assign each event a lane so overlapping bookings render side by side. */
    private function layoutDay(array $events): array
    {
        usort($events, fn ($a, $b) => $a['start'] <=> $b['start']);

        $clusters = [];
        $current = [];
        $clusterEnd = -1;
        foreach ($events as $e) {
            if ($current && $e['start'] >= $clusterEnd) {
                $clusters[] = $current;
                $current = [];
            }
            $current[] = $e;
            $clusterEnd = max($clusterEnd, $e['end']);
        }
        if ($current) {
            $clusters[] = $current;
        }

        $out = [];
        foreach ($clusters as $cluster) {
            $laneEnds = [];
            foreach ($cluster as &$e) {
                $lane = 0;
                while (isset($laneEnds[$lane]) && $laneEnds[$lane] > $e['start']) {
                    $lane++;
                }
                $laneEnds[$lane] = $e['end'];
                $e['lane'] = $lane;
            }
            unset($e);
            foreach ($cluster as $e) {
                $e['lanes'] = count($laneEnds);
                $out[] = $e;
            }
        }

        return $out;
    }
}
