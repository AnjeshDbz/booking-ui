@extends('layouts.admin')

@section('title', 'Bookings')
@section('crumb', 'Bookings')
@section('page_title', 'Booking management')

@php
    $cur = $siteSettings->currency_symbol ?? '₹';
    $active = request('status', 'all');
    $tabs = ['all' => 'All', 'pending' => 'Pending', 'confirmed' => 'Confirmed', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
    $total = $statusCounts->sum();
@endphp

@section('content')
<section class="card">
    <div class="card-head">
        <nav class="tabs" aria-label="Filter by status">
            @foreach($tabs as $key => $label)
                @php $n = $key === 'all' ? $total : ($statusCounts[$key] ?? 0); @endphp
                <a href="{{ route('admin.appointments', array_filter(['status' => $key, 'search' => request('search')])) }}"
                   class="tab {{ $active === $key ? 'active' : '' }}" @if($active === $key) aria-current="true" @endif>
                    {{ $label }} <span class="n">{{ $n }}</span>
                </a>
            @endforeach
        </nav>

        <form action="{{ route('admin.appointments') }}" method="GET" class="row" role="search">
            <input type="hidden" name="status" value="{{ $active }}">
            <label class="search-field">
                <span class="sr-only">Search bookings</span>
                <i data-lucide="search"></i>
                <input type="search" name="search" class="input" placeholder="Name, email or phone…" value="{{ request('search') }}">
            </label>
            <button type="submit" class="btn btn-ghost">Search</button>
            @if(request('search'))
                <a href="{{ route('admin.appointments', ['status' => $active]) }}" class="btn btn-ghost btn-icon" title="Clear search" aria-label="Clear search"><i data-lucide="x"></i></a>
            @endif
        </form>
    </div>

    @if($appointments->isEmpty())
        @if(request('search') || $active !== 'all')
            <x-admin.empty icon="search-x" title="No matching bookings">
                Nothing {{ $active !== 'all' ? 'with status “' . $active . '”' : '' }}{{ request('search') ? ' matches “' . request('search') . '”' : '' }}.
                <x-slot:actions><a href="{{ route('admin.appointments') }}" class="btn btn-ghost btn-sm">Clear filters</a></x-slot:actions>
            </x-admin.empty>
        @else
            <x-admin.empty icon="calendar-plus" title="No bookings yet">
                Guests book from your public page, or you can add one by hand.
                <x-slot:actions><button type="button" class="btn btn-primary btn-sm" onclick="openNewBooking()"><i data-lucide="plus"></i>New booking</button></x-slot:actions>
            </x-admin.empty>
        @endif
    @else
        <div class="table-wrap scrollbar-thin">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Ref</th>
                        <th>Guest</th>
                        <th>Podcast / service</th>
                        <th>Session</th>
                        <th>Status</th>
                        <th>Payment</th>
                        <th class="num">Amount</th>
                        <th class="num"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($appointments as $a)
                        @php $p = $a->toAdminPayload(); @endphp
                        <tr>
                            <td class="mono muted">{{ $a->ref }}</td>
                            <td>
                                <button type="button" class="cell-person" style="background:none;border:0;padding:0;text-align:left;cursor:pointer;color:inherit;font:inherit" onclick='openBooking(@json($p))'>
                                    <span class="avatar avatar-sm">{{ $a->initials }}</span>
                                    <span><span class="name" style="display:block">{{ $a->customer_name }}</span><span class="sub" style="display:block">{{ $a->customer_email }}</span></span>
                                </button>
                            </td>
                            <td>
                                {{ $a->service->name ?? '—' }}
                                @if($a->notes)<i data-lucide="sticky-note" class="muted" style="width:13px;height:13px;vertical-align:-2px" title="Has notes"></i>@endif
                            </td>
                            <td class="cell-date nowrap"><div class="d">{{ \Carbon\Carbon::parse($a->appointment_date)->format('D, j M Y') }}</div><div class="t">{{ $a->appointment_time }}@if($a->service) · {{ $a->service->duration }} min @endif</div></td>
                            <td><x-admin.status :status="$a->status" /></td>
                            <td><x-admin.status :status="$a->payment_status" type="payment" /></td>
                            <td class="num nowrap" style="font-weight:600">{{ $cur }}{{ number_format($a->service->price ?? 0, 0) }}</td>
                            <td>
                                <div class="actions">
                                    @if($a->status === 'pending')
                                        <form action="{{ route('admin.appointments.updateStatus', $a->id) }}" method="POST">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="status" value="confirmed">
                                            <button type="submit" class="icon-btn ok" title="Approve" aria-label="Approve {{ $a->ref }}"><i data-lucide="check"></i></button>
                                        </form>
                                        <form action="{{ route('admin.appointments.updateStatus', $a->id) }}" method="POST">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="status" value="cancelled">
                                            <button type="submit" class="icon-btn warn" title="Reject" aria-label="Reject {{ $a->ref }}"><i data-lucide="x"></i></button>
                                        </form>
                                    @elseif($a->status === 'confirmed')
                                        <form action="{{ route('admin.appointments.updateStatus', $a->id) }}" method="POST">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="status" value="completed">
                                            <button type="submit" class="icon-btn ok" title="Mark completed" aria-label="Mark {{ $a->ref }} completed"><i data-lucide="check-check"></i></button>
                                        </form>
                                    @endif
                                    @if($a->payment_status === 'unpaid' && $a->status !== 'cancelled')
                                        <form action="{{ route('admin.payments.updateStatus', $a->id) }}" method="POST" class="admin-only">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="payment_status" value="paid">
                                            <button type="submit" class="icon-btn ok" title="Mark as paid" aria-label="Mark {{ $a->ref }} paid"><i data-lucide="indian-rupee"></i></button>
                                        </form>
                                    @endif
                                    <button type="button" class="icon-btn" title="Edit" aria-label="Edit {{ $a->ref }}" onclick='openEditBooking(@json($p))'><i data-lucide="pencil"></i></button>
                                    <button type="button" class="icon-btn" title="View details" aria-label="View {{ $a->ref }}" onclick='openBooking(@json($p))'><i data-lucide="panel-right-open"></i></button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-foot">
            <span class="muted">Showing {{ $appointments->firstItem() }}–{{ $appointments->lastItem() }} of {{ $appointments->total() }}</span>
            {{ $appointments->links() }}
        </div>
    @endif
</section>
@endsection
