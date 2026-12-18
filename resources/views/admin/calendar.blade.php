@extends('layouts.admin')

@section('title', 'Calendar')
@section('crumb', 'Bookings')
@section('page_title', 'Calendar')

@php
    $hourPx = 80;
    $weekStart = $weekDates[0];
    $weekEnd = $weekDates[6];
    $rangeLabel = $weekStart->format('M') === $weekEnd->format('M')
        ? $weekStart->format('j') . '–' . $weekEnd->format('j F Y')
        : $weekStart->format('j M') . ' – ' . $weekEnd->format('j M Y');
    $now = now(config('booking.timezone', 'Asia/Kolkata')); // slot times are studio-local
    $nowMinutes = $now->hour * 60 + $now->minute;

    // One shape for both booking types.
    $calEvent = function (array $e) {
        if ($e['type'] === 'studio') {
            $b = $e['studio_booking'];
            return [
                'status' => $b->status, 'open' => 'openStudioBooking', 'payload' => $b->toAdminPayload(),
                'time' => $b->localStart()->format('g:i A'), 'name' => $b->customer_name,
                'sub' => ($b->studio->name ?? 'Studio') . ' · ' . \App\Models\Studio::durationLabel($b->duration_minutes),
            ];
        }
        $a = $e['appointment'];
        return [
            'status' => $a->status, 'open' => 'openBooking', 'payload' => $a->toAdminPayload(),
            'time' => $a->appointment_time, 'name' => $a->customer_name,
            'sub' => ($a->service->name ?? '—') . ' · ' . ($a->service->duration ?? '?') . ' min',
        ];
    };
    $showNow = $nowMinutes >= $startHour * 60 && $nowMinutes <= $endHour * 60;
    $hours = range($startHour, $endHour);
@endphp

@section('content')
<section class="card" style="overflow:hidden">
    <div class="cal-toolbar">
        <div class="row" style="gap:.75rem">
            <div class="row" style="gap:.25rem">
                <a href="{{ route('admin.calendar', array_filter(['date' => $weekStart->copy()->subWeek()->format('Y-m-d'), 'type' => $type !== 'all' ? $type : null])) }}" class="btn btn-ghost btn-icon" aria-label="Previous week"><i data-lucide="chevron-left"></i></a>
                <a href="{{ route('admin.calendar', array_filter(['date' => $weekStart->copy()->addWeek()->format('Y-m-d'), 'type' => $type !== 'all' ? $type : null])) }}" class="btn btn-ghost btn-icon" aria-label="Next week"><i data-lucide="chevron-right"></i></a>
            </div>
            <h2 class="cal-range">{{ $rangeLabel }}</h2>
            <a href="{{ route('admin.calendar') }}" class="btn btn-ghost btn-sm">Today</a>
            <form method="GET" action="{{ route('admin.calendar') }}" class="row" style="gap:.25rem">
                @if($type !== 'all')<input type="hidden" name="type" value="{{ $type }}">@endif
                <label class="sr-only" for="jump">Jump to date</label>
                <input type="date" id="jump" name="date" class="input" style="min-height:32px;width:auto;padding:.2rem .6rem;border-radius:999px;font-size:.8rem" value="{{ $date->format('Y-m-d') }}" onchange="this.form.submit()">
            </form>
        </div>
        <nav class="segmented" aria-label="Booking type">
            @foreach(['all' => 'All', 'podcast' => 'Podcast', 'studio' => 'Studio'] as $k => $label)
                <a href="{{ route('admin.calendar', array_filter(['date' => $date->format('Y-m-d'), 'type' => $k !== 'all' ? $k : null])) }}" class="tab {{ $type === $k ? 'active' : '' }}" @if($type === $k) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <div class="cal-legend" aria-label="Legend">
            <span class="type-tag type-podcast">Podcast</span>
            <span class="type-tag type-studio">Studio</span>
            <x-admin.status status="pending" />
            <x-admin.status status="confirmed" />
            <x-admin.status status="completed" />
            <x-admin.status status="cancelled" />
        </div>
    </div>

    {{-- Desktop / tablet: week grid --}}
    <div class="wk scrollbar-thin" style="--hour: {{ $hourPx }}px">
        <div class="wk-inner">
            <div class="wk-head">
                <div class="tz">{{ now(config('booking.timezone'))->format('T') }}</div>
                @foreach($weekDates as $i => $day)
                    <div class="wk-day {{ ($day->format('Y-m-d') === $now->format('Y-m-d')) ? 'today' : '' }}">
                        <div class="dn">{{ $day->format('D') }}</div>
                        <div class="dd">{{ $day->day }}</div>
                        @php $c = count($events[$i]); @endphp
                        <span class="cnt">{{ $c ? $c . ' ' . \Illuminate\Support\Str::plural('session', $c) : '' }}</span>
                    </div>
                @endforeach
            </div>
            <div class="wk-scroll scrollbar-thin">
                <div class="wk-body" style="height: {{ ($endHour - $startHour) * $hourPx + 24 }}px; padding-top: 12px">
                    <div class="wk-gutter" aria-hidden="true">
                        @foreach($hours as $h)
                            <span class="wk-hour-label" style="top: {{ ($h - $startHour) * $hourPx }}px">{{ \Carbon\Carbon::createFromTime($h)->format('g A') }}</span>
                        @endforeach
                    </div>
                    @foreach($weekDates as $i => $day)
                        <div class="wk-col {{ $day->isWeekend() ? 'weekend' : '' }} {{ ($day->format('Y-m-d') === $now->format('Y-m-d')) ? 'today' : '' }}"
                             ondblclick="calNew(event, '{{ $day->format('Y-m-d') }}')" title="Double-click to add a booking">
                            @if(($day->format('Y-m-d') === $now->format('Y-m-d')) && $showNow)
                                <div class="wk-now" style="top: {{ ($nowMinutes - $startHour * 60) / 60 * $hourPx }}px" aria-label="Current time"></div>
                            @endif
                            @foreach($events[$i] as $e)
                                @php
                                    $ev = $calEvent($e);
                                    $top = ($e['start'] - $startHour * 60) / 60 * $hourPx;
                                    $height = max(26, ($e['end'] - $e['start']) / 60 * $hourPx);
                                    $width = 100 / $e['lanes'];
                                @endphp
                                <button type="button" class="ev ev-{{ $ev['status'] }} ev-{{ $e['type'] }}"
                                        style="top: {{ $top }}px; height: {{ $height }}px; left: {{ $e['lane'] * $width }}%; width: {{ $width }}%"
                                        onclick='event.stopPropagation(); {{ $ev['open'] }}(@json($ev['payload']))'
                                        title="{{ ucfirst($e['type']) }} · {{ $ev['time'] }} · {{ $ev['name'] }} · {{ $ev['sub'] }}"
                                        aria-label="{{ ucfirst($e['type']) }} booking, {{ $ev['time'] }}, {{ $ev['name'] }}, {{ $ev['sub'] }}, {{ $ev['status'] }}">
                                    <span class="ev-in">
                                        @if($height < 52 && $e['lanes'] > 1)
                                            <span class="n">{{ $ev['name'] }}</span>
                                        @elseif($height < 52)
                                            <span class="n"><span class="t">{{ $ev['time'] }}</span> {{ $ev['name'] }}</span>
                                        @else
                                            <span class="t">{{ $e['type'] === 'studio' ? 'Studio · ' : '' }}{{ $ev['time'] }}</span>
                                            <span class="n">{{ $ev['name'] }}</span>
                                            @if($height > 66)<span class="s">{{ $ev['sub'] }}</span>@endif
                                        @endif
                                    </span>
                                </button>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    {{-- Phone: agenda list --}}
    <div class="agenda">
        @foreach($weekDates as $i => $day)
            <div class="agenda-day {{ ($day->format('Y-m-d') === $now->format('Y-m-d')) ? 'today' : '' }}">
                <h4>{{ ($day->format('Y-m-d') === $now->format('Y-m-d')) ? 'Today · ' : '' }}{{ $day->format('l, j M') }}</h4>
                @forelse($events[$i] as $e)
                    @php $ev = $calEvent($e); @endphp
                    <button type="button" class="list-item" onclick='{{ $ev['open'] }}(@json($ev['payload']))'>
                        <span class="nowrap" style="width:64px;font-weight:600;font-size:.82rem">{{ $ev['time'] }}</span>
                        <span class="grow">
                            <span class="title" style="display:block">{{ $ev['name'] }}</span>
                            <span class="sub" style="display:block">{{ $ev['sub'] }}</span>
                        </span>
                        <span class="type-tag type-{{ $e['type'] }}">{{ ucfirst($e['type']) }}</span>
                        <x-admin.status :status="$ev['status']" />
                    </button>
                @empty
                    <div class="none">No sessions</div>
                @endforelse
            </div>
        @endforeach
    </div>

    @if($appointments->isEmpty() && $studioBookings->isEmpty())
        <div class="card-foot" style="justify-content:center">
            <span class="muted">No sessions this week.</span>
            <button type="button" class="btn btn-ghost btn-sm" onclick="openNewBooking('{{ $weekStart->isPast() && !$weekEnd->isPast() ? now()->toDateString() : $weekStart->format('Y-m-d') }}')"><i data-lucide="plus"></i>Add one</button>
        </div>
    @endif
</section>
@endsection

@section('scripts')
<script>
    // Double-click an empty spot to start a booking on that day at the nearest slot.
    function calNew(ev, date) {
        const col = ev.currentTarget;
        const y = ev.clientY - col.getBoundingClientRect().top;
        const mins = {{ $startHour * 60 }} + Math.max(0, Math.round((y / {{ $hourPx }}) * 60 / 30) * 30);
        const h = Math.floor(mins / 60), m = mins % 60;
        const label = `${String(((h + 11) % 12) + 1).padStart(2, '0')}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`;
        openNewBooking(date, label);
    }
    // Scroll the grid to the first booking / current time.
    window.addEventListener('DOMContentLoaded', () => {
        const scroller = document.querySelector('.wk-scroll');
        const target = document.querySelector('.wk-now') || document.querySelector('.ev');
        if (scroller && target) scroller.scrollTop = Math.max(0, target.offsetTop - 80);
    });
</script>
@endsection
