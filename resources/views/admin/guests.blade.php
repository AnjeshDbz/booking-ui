@extends('layouts.admin')

@section('title', 'Customers & Guests')
@section('crumb', 'Bookings')
@section('page_title', 'Customers & guests')

@php $cur = $siteSettings->currency_symbol ?? '₹'; @endphp

@section('content')
<div class="page-head" style="margin-top:-.5rem">
    <p>{{ number_format($totalGuests) }} {{ \Illuminate\Support\Str::plural('customer', $totalGuests) }} across podcast and studio bookings, grouped by email address.</p>
    <form action="{{ route('admin.guests') }}" method="GET" class="row" role="search">
        <label class="search-field">
            <span class="sr-only">Search customers</span>
            <i data-lucide="search"></i>
            <input type="search" name="search" class="input" placeholder="Name, email, phone, company…" value="{{ request('search') }}">
        </label>
        <button type="submit" class="btn btn-ghost">Search</button>
    </form>
</div>

<div class="{{ $selected ? 'grid-2' : '' }}">
    <section class="card" style="overflow:hidden;align-self:start">
        @if($guests->isEmpty())
            <x-admin.empty icon="users" :title="request('search') ? 'No matching customers' : 'No customers yet'">
                {{ request('search') ? 'Try a different name, email or phone number.' : 'Customers appear here after their first booking.' }}
            </x-admin.empty>
        @else
            <div class="table-wrap scrollbar-thin">
                <table class="tbl">
                    <thead>
                        <tr><th>Customer</th><th>Phone</th><th>Bookings</th><th class="num">Paid</th><th>Last session</th></tr>
                    </thead>
                    <tbody>
                        @foreach($guests as $g)
                            @php
                                $initials = collect(preg_split('/\s+/', trim($g->customer_name)))->filter()->take(2)->map(fn ($n) => mb_strtoupper(mb_substr($n, 0, 1)))->implode('');
                                $isSel = $selected && strcasecmp($selected->customer_email, $g->customer_email) === 0;
                                $url = route('admin.guests', array_filter(['guest' => $g->customer_email, 'search' => request('search'), 'page' => request('page')]));
                            @endphp
                            <tr class="row-link" data-href="{{ $url }}" onclick="location.href=this.dataset.href" @if($isSel) style="background:var(--surface-2)" @endif>
                                <td>
                                    <a href="{{ $url }}" class="cell-person">
                                        <span class="avatar avatar-sm {{ $isSel ? 'avatar-ink' : '' }}">{{ $initials }}</span>
                                        <span><span class="name" style="display:block">{{ $g->customer_name }}</span><span class="sub" style="display:block">{{ $g->company ? $g->company . ' · ' : '' }}{{ $g->customer_email }}</span></span>
                                    </a>
                                </td>
                                <td class="nowrap muted">{{ $g->customer_phone }}</td>
                                <td>
                                    <div class="row" style="gap:.3rem">
                                        @if($g->podcast_count)<span class="type-tag type-podcast">{{ $g->podcast_count }} podcast</span>@endif
                                        @if($g->studio_count)<span class="type-tag type-studio">{{ $g->studio_count }} studio</span>@endif
                                    </div>
                                    @if($g->completed_count)<span class="muted small">{{ $g->completed_count }} completed</span>@endif
                                </td>
                                <td class="num nowrap">{{ $cur }}{{ number_format($g->total_paid, 0) }}</td>
                                <td class="nowrap">{{ \Carbon\Carbon::parse($g->last_date)->format('j M Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-foot">
                <span class="muted">Showing {{ $guests->firstItem() }}–{{ $guests->lastItem() }} of {{ $guests->total() }}</span>
                {{ $guests->links() }}
            </div>
        @endif
    </section>

    @if($selected)
        <aside class="card" style="align-self:start" aria-labelledby="gName">
            <div class="card-head">
                <div class="row" style="gap:.8rem">
                    <span class="avatar avatar-lg avatar-ink">{{ $selected->initials }}</span>
                    <div>
                        <h3 id="gName" class="serif" style="font-size:1.8rem;font-weight:400;line-height:1">{{ $selected->customer_name }}</h3>
                        <div class="muted small" style="margin-top:.3rem">{{ $selected->company ? $selected->company . ' · ' : '' }}Customer since {{ $history->min('created_at')?->format('M Y') }}</div>
                    </div>
                </div>
                <a href="{{ route('admin.guests', array_filter(['search' => request('search'), 'page' => request('page')])) }}" class="btn btn-ghost btn-icon" aria-label="Close customer"><i data-lucide="x"></i></a>
            </div>
            <div class="card-body" style="display:grid;gap:1rem">
                <div class="row">
                    <a href="mailto:{{ $selected->customer_email }}" class="btn btn-ghost btn-sm"><i data-lucide="mail"></i>{{ $selected->customer_email }}</a>
                    <a href="tel:{{ $selected->customer_phone }}" class="btn btn-ghost btn-sm"><i data-lucide="phone"></i>{{ $selected->customer_phone }}</a>
                </div>
                <div class="grid-stats" style="grid-template-columns:repeat(3,1fr);gap:.6rem">
                    <div class="stat" style="padding:.8rem;box-shadow:none"><span class="stat-label">Podcast</span><span class="stat-value" style="font-size:1.9rem">{{ $history->where('type', 'podcast')->count() }}</span></div>
                    <div class="stat" style="padding:.8rem;box-shadow:none"><span class="stat-label">Studio</span><span class="stat-value" style="font-size:1.9rem">{{ $history->where('type', 'studio')->count() }}</span></div>
                    <div class="stat" style="padding:.8rem;box-shadow:none"><span class="stat-label">Paid</span><span class="stat-value" style="font-size:1.9rem">{{ $cur }}{{ number_format($history->sum('paid'), 0) }}</span></div>
                </div>
                <div class="row">
                    <button type="button" class="btn btn-primary btn-sm"
                            onclick='openNewBooking(); setTimeout(() => { const f = document.getElementById("bookingForm"); f.customer_name.value = @json($selected->customer_name); f.customer_email.value = @json($selected->customer_email); f.customer_phone.value = @json($selected->customer_phone); }, 0)'>
                        <i data-lucide="mic-vocal"></i>New podcast booking
                    </button>
                    @if(\Illuminate\Support\Facades\Schema::hasTable('studios'))
                    <button type="button" class="btn btn-ghost btn-sm"
                            onclick='openNewStudio(); setTimeout(() => { const f = document.getElementById("studioBookingForm"); f.customer_name.value = @json($selected->customer_name); f.customer_email.value = @json($selected->customer_email); f.customer_phone.value = @json($selected->customer_phone); f.company.value = @json($selected->company ?? ""); }, 0)'>
                        <i data-lucide="door-open"></i>New studio booking
                    </button>
                    @endif
                </div>
            </div>
            <div class="nav-label" style="padding:0 1.35rem .5rem">Booking history</div>
            <div class="list" style="border-top:1px solid var(--border)">
                @foreach($history as $h)
                    @php $d = $h['at']; @endphp
                    <button type="button" class="list-item" onclick='{{ $h['open'] }}(@json($h['payload']))'>
                        <span class="date-chip"><span class="m">{{ $d->format('M y') }}</span><span class="dd">{{ $d->format('j') }}</span></span>
                        <span class="grow">
                            <span class="title" style="display:block">{{ $h['title'] }}</span>
                            <span class="sub" style="display:block">{{ $h['sub'] }}</span>
                        </span>
                        <span class="type-tag type-{{ $h['type'] }}">{{ ucfirst($h['type']) }}</span>
                        <x-admin.status :status="$h['status']" />
                    </button>
                @endforeach
            </div>
        </aside>
    @endif
</div>
@endsection
