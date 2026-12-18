@extends('layouts.admin')

@section('title', 'Studio Bookings')
@section('crumb', 'Bookings')
@section('page_title', 'Studio bookings')

@php
    $cur = $siteSettings->currency_symbol ?? '₹';
    $active = request('status', 'all');
    $tabs = ['all' => 'All', 'pending' => 'Pending', 'confirmed' => 'Confirmed', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
    $keep = fn ($over = []) => array_filter(array_merge(request()->only(['studio', 'from', 'to', 'search', 'sort']), ['status' => $active], $over), fn ($v) => $v !== null && $v !== '');
    $filtered = request()->hasAny(['studio', 'from', 'to', 'search']) && collect(request()->only(['studio', 'from', 'to', 'search']))->filter()->isNotEmpty();
@endphp

@section('content')
<section class="card">
    <div class="card-head">
        <nav class="tabs" aria-label="Filter by status">
            @foreach($tabs as $key => $label)
                @php $n = $key === 'all' ? $counts->sum() : ($counts[$key] ?? 0); @endphp
                <a href="{{ route('admin.studio.bookings', $keep(['status' => $key])) }}" class="tab {{ $active === $key ? 'active' : '' }}" @if($active === $key) aria-current="true" @endif>{{ $label }} <span class="n">{{ $n }}</span></a>
            @endforeach
        </nav>
        <button type="button" class="btn btn-primary btn-sm" onclick="openNewStudio()"><i data-lucide="plus"></i>New studio booking</button>
    </div>

    <form method="GET" action="{{ route('admin.studio.bookings') }}" class="card-body row" style="gap:.6rem;align-items:flex-end;border-bottom:1px solid var(--border)" role="search">
        <input type="hidden" name="status" value="{{ $active }}">
        <div>
            <label class="label" for="fStudio">Studio</label>
            <select id="fStudio" name="studio" class="select" style="min-height:38px">
                <option value="">All studios</option>
                @foreach($studios as $s)<option value="{{ $s->id }}" @selected(request('studio') == $s->id)>{{ $s->name }}</option>@endforeach
            </select>
        </div>
        <div><label class="label" for="fFrom">From</label><input type="date" id="fFrom" name="from" class="input" style="min-height:38px" value="{{ request('from') }}"></div>
        <div><label class="label" for="fTo">To</label><input type="date" id="fTo" name="to" class="input" style="min-height:38px" value="{{ request('to') }}"></div>
        <div style="flex:1;min-width:200px">
            <label class="label" for="fSearch">Search</label>
            <label class="search-field"><i data-lucide="search"></i><input type="search" id="fSearch" name="search" class="input" style="min-width:0" placeholder="Name, email, company or ST-reference" value="{{ request('search') }}"></label>
        </div>
        <div>
            <label class="label" for="fSort">Order</label>
            <select id="fSort" name="sort" class="select" style="min-height:38px">
                <option value="upcoming" @selected(request('sort', 'upcoming') === 'upcoming')>By session date</option>
                <option value="newest" @selected(request('sort') === 'newest')>Newest requests</option>
            </select>
        </div>
        <button type="submit" class="btn btn-ghost">Apply</button>
        @if($filtered)<a href="{{ route('admin.studio.bookings', ['status' => $active]) }}" class="btn btn-ghost btn-icon" title="Clear filters" aria-label="Clear filters"><i data-lucide="x"></i></a>@endif
    </form>

    @if($bookings->isEmpty())
        @if($filtered || $active !== 'all')
            <x-admin.empty icon="search-x" title="No matching studio bookings">Try different filters.
                <x-slot:actions><a href="{{ route('admin.studio.bookings') }}" class="btn btn-ghost btn-sm">Clear filters</a></x-slot:actions>
            </x-admin.empty>
        @else
            <x-admin.empty icon="door-open" title="No studio bookings yet">Requests from the studio booking page appear here. You can also add one by hand.
                <x-slot:actions><button type="button" class="btn btn-primary btn-sm" onclick="openNewStudio()"><i data-lucide="plus"></i>New studio booking</button></x-slot:actions>
            </x-admin.empty>
        @endif
    @else
        <div class="table-wrap scrollbar-thin">
            <table class="tbl">
                <thead><tr><th>Ref</th><th>Guest</th><th>Studio</th><th>Session</th><th>Status</th><th>Payment</th><th class="num">Total</th><th class="num"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                @foreach($bookings as $b)
                    @php $p = $b->toAdminPayload(); $s = $b->localStart(); @endphp
                    <tr>
                        <td class="mono muted nowrap">{{ $b->reference }}</td>
                        <td>
                            <button type="button" class="cell-person" style="background:none;border:0;padding:0;text-align:left;cursor:pointer;color:inherit;font:inherit" onclick='openStudioBooking(@json($p))'>
                                <span class="avatar avatar-sm">{{ $b->initials }}</span>
                                <span><span class="name" style="display:block">{{ $b->customer_name }}</span><span class="sub" style="display:block">{{ $b->company ?: $b->customer_email }}</span></span>
                            </button>
                        </td>
                        <td>{{ $b->studio->name ?? '—' }} @if($b->recording_requirements || $b->equipment_requirements || $b->notes)<i data-lucide="sticky-note" class="muted" style="width:13px;height:13px;vertical-align:-2px" title="Has requirements/notes"></i>@endif</td>
                        <td class="cell-date nowrap"><div class="d">{{ $s->format('D, j M Y') }}</div><div class="t">{{ $s->format('g:i A') }} – {{ $b->localEnd()->format('g:i A') }} · {{ \App\Models\Studio::durationLabel($b->duration_minutes) }}</div></td>
                        <td><x-admin.status :status="$b->status" /></td>
                        <td><x-admin.status :status="$b->payment_status" type="payment" /></td>
                        <td class="num nowrap" style="font-weight:600">{{ (float) $b->total_price > 0 ? $cur . number_format((float) $b->total_price, 0) : '—' }}</td>
                        <td>
                            <div class="actions">
                                @if($b->status === 'pending')
                                    <form action="{{ route('admin.studio.bookings.status', $b->id) }}" method="POST">@csrf @method('PATCH')<input type="hidden" name="status" value="confirmed"><button type="submit" class="icon-btn ok" title="Approve" aria-label="Approve {{ $b->reference }}"><i data-lucide="check"></i></button></form>
                                    <form action="{{ route('admin.studio.bookings.status', $b->id) }}" method="POST">@csrf @method('PATCH')<input type="hidden" name="status" value="cancelled"><button type="submit" class="icon-btn warn" title="Reject" aria-label="Reject {{ $b->reference }}"><i data-lucide="x"></i></button></form>
                                @elseif($b->status === 'confirmed')
                                    <form action="{{ route('admin.studio.bookings.status', $b->id) }}" method="POST">@csrf @method('PATCH')<input type="hidden" name="status" value="completed"><button type="submit" class="icon-btn ok" title="Mark completed" aria-label="Mark {{ $b->reference }} completed"><i data-lucide="check-check"></i></button></form>
                                    <form action="{{ route('admin.studio.bookings.status', $b->id) }}" method="POST" data-confirm="Cancel studio booking {{ $b->reference }}? The guest will be emailed." data-confirm-label="Cancel booking">@csrf @method('PATCH')<input type="hidden" name="status" value="cancelled"><button type="submit" class="icon-btn warn" title="Cancel" aria-label="Cancel {{ $b->reference }}"><i data-lucide="calendar-x-2"></i></button></form>
                                @endif
                                <button type="button" class="icon-btn" title="Edit / reschedule" aria-label="Edit {{ $b->reference }}" onclick='openEditStudio(@json($p))'><i data-lucide="pencil"></i></button>
                                <button type="button" class="icon-btn" title="View details" aria-label="View {{ $b->reference }}" onclick='openStudioBooking(@json($p))'><i data-lucide="panel-right-open"></i></button>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-foot">
            <span class="muted">Showing {{ $bookings->firstItem() }}–{{ $bookings->lastItem() }} of {{ $bookings->total() }} · times in studio time ({{ \App\Support\StudioAvailability::now()->format('T') }})</span>
            {{ $bookings->links() }}
        </div>
    @endif
</section>
@endsection
