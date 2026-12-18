@extends('layouts.admin')

@section('title', 'Payments')
@section('crumb', 'Setup')
@section('page_title', 'Payments')

@php
    $cur = $siteSettings->currency_symbol ?? '₹';
    $active = request('payment_status', 'all');
    $tabs = ['all' => 'All', 'unpaid' => 'Unpaid', 'paid' => 'Paid', 'refunded' => 'Refunded'];
@endphp

@section('content')
<div class="stack">
    <div class="grid-stats">
        <x-admin.stat label="Total revenue" :value="$cur . number_format($stats['total_revenue'], 0)" icon="wallet" hint="All paid bookings" dark />
        <x-admin.stat label="Paid this month" :value="$cur . number_format($stats['paid_this_month'], 0)" icon="trending-up" :hint="'Sessions in ' . now()->format('F')" tone="completed" />
        <x-admin.stat label="Awaiting payment" :value="$cur . number_format($stats['pending_revenue'], 0)" icon="hourglass" hint="Unpaid, not cancelled" tone="pending" :href="route('admin.payments', ['payment_status' => 'unpaid'])" />
    </div>

    <section class="card">
        <div class="card-head">
            <nav class="tabs" aria-label="Filter by payment status">
                @foreach($tabs as $key => $label)
                    <a href="{{ route('admin.payments', array_filter(['payment_status' => $key, 'search' => request('search')])) }}" class="tab {{ $active === $key ? 'active' : '' }}" @if($active === $key) aria-current="true" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            <form action="{{ route('admin.payments') }}" method="GET" class="row" role="search">
                <input type="hidden" name="payment_status" value="{{ $active }}">
                <label class="search-field">
                    <span class="sr-only">Search payments</span>
                    <i data-lucide="search"></i>
                    <input type="search" name="search" class="input" placeholder="Guest name or email…" value="{{ request('search') }}">
                </label>
                <button type="submit" class="btn btn-ghost">Search</button>
            </form>
        </div>

        @if($payments->isEmpty())
            <x-admin.empty icon="receipt" title="No payments found">
                {{ request('search') || $active !== 'all' ? 'Nothing matches these filters.' : 'Payments appear once guests start booking.' }}
            </x-admin.empty>
        @else
            <div class="table-wrap scrollbar-thin">
                <table class="tbl">
                    <thead>
                        <tr><th>Ref</th><th>Guest</th><th>Podcast / service</th><th>Session</th><th>Booking</th><th>Payment</th><th class="num">Amount</th><th class="num"><span class="sr-only">Actions</span></th></tr>
                    </thead>
                    <tbody>
                        @foreach($payments as $payment)
                            <tr>
                                <td class="mono muted">{{ $payment->ref }}</td>
                                <td>
                                    <button type="button" class="cell-person" style="background:none;border:0;padding:0;text-align:left;cursor:pointer;color:inherit;font:inherit" onclick='openBooking(@json($payment->toAdminPayload()))'>
                                        <span class="avatar avatar-sm">{{ $payment->initials }}</span>
                                        <span><span class="name" style="display:block">{{ $payment->customer_name }}</span><span class="sub" style="display:block">{{ $payment->customer_email }}</span></span>
                                    </button>
                                </td>
                                <td>{{ $payment->service->name ?? '—' }}</td>
                                <td class="cell-date nowrap"><div class="d">{{ \Carbon\Carbon::parse($payment->appointment_date)->format('j M Y') }}</div><div class="t">{{ $payment->appointment_time }}</div></td>
                                <td><x-admin.status :status="$payment->status" /></td>
                                <td><x-admin.status :status="$payment->payment_status" type="payment" /></td>
                                <td class="num nowrap" style="font-weight:600">{{ $cur }}{{ number_format($payment->service->price ?? 0, 0) }}</td>
                                <td>
                                    <div class="actions admin-only">
                                        @if($payment->payment_status == 'unpaid')
                                            <form action="{{ route('admin.payments.updateStatus', $payment->id) }}" method="POST">
                                                @csrf @method('PATCH')
                                                <input type="hidden" name="payment_status" value="paid">
                                                <button type="submit" class="btn btn-ghost btn-sm"><i data-lucide="check"></i>Mark paid</button>
                                            </form>
                                        @elseif($payment->payment_status == 'paid')
                                            <form action="{{ route('admin.payments.updateStatus', $payment->id) }}" method="POST">
                                                @csrf @method('PATCH')
                                                <input type="hidden" name="payment_status" value="refunded">
                                                <button type="submit" class="icon-btn" title="Mark as refunded" aria-label="Mark {{ $payment->ref }} refunded"><i data-lucide="undo-2"></i></button>
                                            </form>
                                            <form action="{{ route('admin.payments.updateStatus', $payment->id) }}" method="POST" data-confirm="Mark {{ $payment->ref }} as unpaid again?" data-confirm-label="Mark unpaid">
                                                @csrf @method('PATCH')
                                                <input type="hidden" name="payment_status" value="unpaid">
                                                <button type="submit" class="icon-btn warn" title="Mark as unpaid" aria-label="Mark {{ $payment->ref }} unpaid"><i data-lucide="x"></i></button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-foot">
                <span class="muted">Showing {{ $payments->firstItem() }}–{{ $payments->lastItem() }} of {{ $payments->total() }}</span>
                {{ $payments->links() }}
            </div>
        @endif
    </section>
</div>
@endsection
