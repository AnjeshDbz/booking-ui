@extends('layouts.admin')

@section('title', 'Dashboard')
@section('crumb', now()->format('l, j F Y'))
@section('page_title', 'Good ' . (now()->hour < 12 ? 'morning' : (now()->hour < 17 ? 'afternoon' : 'evening')) . '.')

@php $cur = $siteSettings->currency_symbol ?? '₹'; @endphp

@section('content')
<div class="stack">

    <div class="grid-stats grid-stats-6">
        <x-admin.stat label="Podcast bookings" :value="number_format($stats['total_appointments'])" icon="mic-vocal" :href="route('admin.appointments')" hint="All time" dark />
        <x-admin.stat label="Studio bookings" :value="number_format($studio['total'])" icon="door-open" :href="$studioReady ? route('admin.studio.bookings') : null" hint="All time" />
        <x-admin.stat label="Upcoming" :value="number_format($combined['upcoming'])" icon="calendar-clock" :href="route('admin.calendar')" :hint="$stats['upcoming_appointments'] . ' podcast · ' . $studio['upcoming'] . ' studio'" tone="confirmed" />
        <x-admin.stat label="Pending requests" :value="number_format($combined['pending'])" icon="hourglass" :href="route('admin.appointments', ['status' => 'pending'])" :hint="$stats['pending_appointments'] . ' podcast · ' . $studio['pending'] . ' studio'" tone="pending" />
        <x-admin.stat label="Confirmed" :value="number_format($combined['confirmed'])" icon="calendar-check" :hint="($combined['confirmed'] - $studio['confirmed']) . ' podcast · ' . $studio['confirmed'] . ' studio'" tone="confirmed" />
        <x-admin.stat label="Completed" :value="number_format($combined['completed'])" icon="check-check" :hint="$stats['completed_appointments'] . ' podcast · ' . $studio['completed'] . ' studio'" tone="completed" />
    </div>

    <div class="grid-2">
        {{-- Upcoming sessions (both types) --}}
        <section class="card" aria-labelledby="upHead">
            <div class="card-head">
                <h3 id="upHead">Upcoming sessions</h3>
                <div class="row">
                    <span class="legend-type"><span class="type-tag type-podcast">Podcast</span></span>
                    <span class="legend-type"><span class="type-tag type-studio">Studio</span></span>
                    <a href="{{ route('admin.calendar') }}" class="btn btn-ghost btn-sm">Calendar <i data-lucide="arrow-right"></i></a>
                </div>
            </div>
            @if($upcomingItems->isEmpty())
                <x-admin.empty icon="calendar-plus" title="Nothing on the calendar">
                    No upcoming sessions yet. New requests from the booking pages will appear here.
                    <x-slot:actions><button type="button" class="btn btn-primary btn-sm" onclick="openNewBooking()"><i data-lucide="plus"></i>Add a booking</button></x-slot:actions>
                </x-admin.empty>
            @else
                <div class="list">
                    @foreach($upcomingItems as $it)
                        @php $d = $it['at']; $isToday = $d->isSameDay(now(config('booking.timezone'))); @endphp
                        <button type="button" class="list-item" onclick='{{ $it['type'] === 'studio' ? 'openStudioBooking' : 'openBooking' }}(@json($it['payload']))'>
                            <span class="date-chip {{ $isToday ? 'today' : '' }}"><span class="m">{{ $isToday ? 'Today' : $d->format('M') }}</span><span class="dd">{{ $d->format('j') }}</span></span>
                            <span class="grow">
                                <span class="title" style="display:block">{{ $it['title'] }}</span>
                                <span class="sub" style="display:block">{{ $d->format('D') }} · {{ $it['sub'] }}</span>
                            </span>
                            <span class="type-tag type-{{ $it['type'] }}">{{ ucfirst($it['type']) }}</span>
                            <x-admin.status :status="$it['status']" />
                        </button>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Needs attention (both types) --}}
        <section class="card" aria-labelledby="attHead">
            <div class="card-head">
                <h3 id="attHead">Needs attention</h3>
                @php $attn = $staleRequests->count() + $pastOpen->count() + $studioStale->count() + $studioPastOpen->count(); @endphp
                @if($attn)<span class="badge-count">{{ $attn }}</span>@endif
            </div>
            @if(!$attn)
                <x-admin.empty icon="sparkles" title="All clear" compact>No overdue requests and no past sessions left open.</x-admin.empty>
            @else
                <div class="list">
                    @foreach($staleRequests as $a)
                        <button type="button" class="list-item" onclick='openBooking(@json($a->toAdminPayload()))'>
                            <span class="stat-icon" style="background:var(--st-pending-bg);color:var(--st-pending-fg)"><i data-lucide="hourglass"></i></span>
                            <span class="grow">
                                <span class="title" style="display:block">Approve or reject {{ $a->customer_name }}</span>
                                <span class="sub" style="display:block">Requested {{ $a->created_at?->diffForHumans() }} · {{ \Carbon\Carbon::parse($a->appointment_date)->format('j M') }}, {{ $a->appointment_time }}</span>
                            </span>
                            <span class="type-tag type-podcast">Podcast</span>
                        </button>
                    @endforeach
                    @foreach($studioStale as $b)
                        <button type="button" class="list-item" onclick='openStudioBooking(@json($b->toAdminPayload()))'>
                            <span class="stat-icon" style="background:var(--st-pending-bg);color:var(--st-pending-fg)"><i data-lucide="hourglass"></i></span>
                            <span class="grow">
                                <span class="title" style="display:block">Approve or reject {{ $b->customer_name }}</span>
                                <span class="sub" style="display:block">Requested {{ $b->created_at?->diffForHumans() }} · {{ $b->localStart()->format('j M, g:i A') }} · {{ $b->studio->name ?? '' }}</span>
                            </span>
                            <span class="type-tag type-studio">Studio</span>
                        </button>
                    @endforeach
                    @foreach($pastOpen as $a)
                        <button type="button" class="list-item" onclick='openBooking(@json($a->toAdminPayload()))'>
                            <span class="stat-icon"><i data-lucide="check-check"></i></span>
                            <span class="grow">
                                <span class="title" style="display:block">Mark {{ $a->customer_name }}'s session completed?</span>
                                <span class="sub" style="display:block">Was on {{ \Carbon\Carbon::parse($a->appointment_date)->format('j M') }}, {{ $a->appointment_time }} · still “confirmed”</span>
                            </span>
                            <span class="type-tag type-podcast">Podcast</span>
                        </button>
                    @endforeach
                    @foreach($studioPastOpen as $b)
                        <button type="button" class="list-item" onclick='openStudioBooking(@json($b->toAdminPayload()))'>
                            <span class="stat-icon"><i data-lucide="check-check"></i></span>
                            <span class="grow">
                                <span class="title" style="display:block">Mark {{ $b->customer_name }}'s studio session completed?</span>
                                <span class="sub" style="display:block">Was on {{ $b->localStart()->format('j M, g:i A') }} · still “confirmed”</span>
                            </span>
                            <span class="type-tag type-studio">Studio</span>
                        </button>
                    @endforeach
                </div>
            @endif
        </section>
    </div>

    {{-- Recent activity --}}
    <section class="card" aria-labelledby="recHead">
        <div class="card-head">
            <h3 id="recHead">Latest podcast requests</h3>
            <a href="{{ route('admin.appointments') }}" class="btn btn-ghost btn-sm">All bookings <i data-lucide="arrow-right"></i></a>
        </div>
        @if($recent_appointments->isEmpty())
            <x-admin.empty icon="inbox" title="No bookings yet">Share your booking page and requests will show up here.</x-admin.empty>
        @else
            <div class="table-wrap scrollbar-thin">
                <table class="tbl">
                    <thead>
                        <tr><th>Guest</th><th>Podcast / service</th><th>Session</th><th>Status</th><th>Payment</th><th class="num">Received</th></tr>
                    </thead>
                    <tbody>
                        @foreach($recent_appointments as $a)
                            <tr class="row-link" onclick='openBooking(@json($a->toAdminPayload()))'>
                                <td>
                                    <div class="cell-person">
                                        <span class="avatar avatar-sm">{{ $a->initials }}</span>
                                        <div><div class="name">{{ $a->customer_name }}</div><div class="sub">{{ $a->customer_email }}</div></div>
                                    </div>
                                </td>
                                <td>{{ $a->service->name ?? '—' }}</td>
                                <td class="cell-date"><div class="d">{{ \Carbon\Carbon::parse($a->appointment_date)->format('D, j M Y') }}</div><div class="t">{{ $a->appointment_time }}</div></td>
                                <td><x-admin.status :status="$a->status" /></td>
                                <td><x-admin.status :status="$a->payment_status" type="payment" /></td>
                                <td class="num muted small nowrap">{{ $a->created_at?->diffForHumans() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
@endsection
