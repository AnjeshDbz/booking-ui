@extends('layouts.site')

@section('title', 'You’re booked — ' . ($siteSettings->business_name ?? 'In A Swank Way!'))

@php
    $cur = $siteSettings->currency_symbol ?? '₹';
    $date = \Carbon\Carbon::parse($appointment->appointment_date);
    $paid = $appointment->payment_status === 'paid';
@endphp

@section('content')
<header class="hero phero">
    <div class="wrap">
        <div class="cf">
            <p class="crumb no-print"><span class="dot"></span><a href="{{ route('booking.index') }}">Book a session</a><span aria-hidden="true">/</span><span>Confirmation</span></p>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:24px;flex-wrap:wrap">
                <h1 class="big" style="font-size:clamp(44px,8vw,112px)">
                    <span class="ln"><span class="in">You’re</span></span>
                    <span class="ln"><span class="in" style="animation-delay:.12s"><span class="stk">{{ $paid ? 'booked.' : 'almost in.' }}</span></span></span>
                </h1>
                <span class="cf-stamp">{{ $paid ? 'On air soon' : 'Pending' }}</span>
            </div>
            <p class="hero-sub">
                @if($paid)
                    Thanks, {{ \Illuminate\Support\Str::of($appointment->customer_name)->explode(' ')->first() }}. Your payment went through and your session is confirmed. Keep this page for your records.
                @else
                    Thanks, {{ \Illuminate\Support\Str::of($appointment->customer_name)->explode(' ')->first() }}. We’ve received your request.
                    {{ \App\Support\PaymentGateway::enabled() ? 'It will be confirmed once payment is complete.' : 'We’ll be in touch to confirm your session and payment details.' }}
                @endif
                @if(\App\Support\BookingMailer::delivering())
                    <br>A copy is on its way to <strong>{{ $appointment->customer_email }}</strong>.
                @endif
            </p>

            <div class="cf-card">
                <dl class="bk-review">
                    <div class="bk-rv"><dt>Reference</dt><dd><span class="big-v">#{{ str_pad($appointment->id, 5, '0', STR_PAD_LEFT) }}</span></dd></div>
                    <div class="bk-rv"><dt>Show</dt><dd><span class="big-v">{{ $appointment->service->name }}</span><span class="small-v">{{ $appointment->service->duration }} minute session</span></dd></div>
                    <div class="bk-rv"><dt>When</dt><dd><span class="big-v">{{ $date->format('l, j F Y') }}</span><span class="small-v">{{ $appointment->appointment_time }}</span></dd></div>
                    <div class="bk-rv"><dt>Guest</dt><dd><span class="big-v">{{ $appointment->customer_name }}</span><span class="small-v">{{ $appointment->customer_email }} · {{ $appointment->customer_phone }}</span></dd></div>
                </dl>
                <div class="bk-total"><span>{{ $paid ? 'Paid' : 'Amount due' }}</span><strong>{{ $cur }}{{ number_format($appointment->service->price, 0) }}</strong></div>
            </div>

            <div class="ctas no-print">
                <button type="button" class="btn" onclick="window.print()"><span class="roll"><span>Print receipt</span><span aria-hidden="true">Print receipt</span></span></button>
                <a class="btn btn-ghost" href="{{ route('booking.index') }}#book"><span class="roll"><span>Book another session</span><span aria-hidden="true">Book another session</span></span></a>
            </div>
        </div>
    </div>
</header>
@endsection

@section('styles')
<style>
@media print {
    .nav, .foot, .cur, .grain, .no-print { display: none !important }
    .root, body { background: #fff !important }
    .cf-card { border-color: #ccc }
    .big .in { animation: none !important }
}
</style>
@endsection
