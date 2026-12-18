@extends('layouts.site')

@section('title', 'Studio booking ' . $booking->reference . ' — ' . ($siteSettings->business_name ?? 'In A Swank Way!'))

@php
    $cur = $siteSettings->currency_symbol ?? '₹';
    $s = $booking->localStart(); $e = $booking->localEnd();
    $first = \Illuminate\Support\Str::of($booking->customer_name)->trim()->explode(' ')->first();
    $status = $booking->status;
    $headline = ['pending' => ['Request', 'received.'], 'confirmed' => ['You’re', 'booked.'], 'completed' => ['Thanks for', 'recording.'], 'cancelled' => ['Booking', 'cancelled.']][$status] ?? ['Studio', 'booking.'];
    $stamp = ['pending' => 'Awaiting confirmation', 'confirmed' => 'Confirmed', 'completed' => 'Completed', 'cancelled' => 'Cancelled'][$status] ?? ucfirst($status);
@endphp

@section('content')
<header class="hero phero">
    <div class="wrap">
        <div class="cf">
            <p class="crumb no-print"><span class="dot"></span><a href="{{ route('studio.index') }}">Studio booking</a><span aria-hidden="true">/</span><span>{{ $booking->reference }}</span></p>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:24px;flex-wrap:wrap">
                <h1 class="big" style="font-size:clamp(44px,8vw,112px)">
                    <span class="ln"><span class="in">{{ $headline[0] }}</span></span>
                    <span class="ln"><span class="in" style="animation-delay:.12s"><span class="stk">{{ $headline[1] }}</span></span></span>
                </h1>
                <span class="cf-stamp" style="font-size:13px">{{ $stamp }}</span>
            </div>
            <p class="hero-sub">
                @if($status === 'pending')
                    Thanks, {{ $first }}. We’ve received your studio request and will confirm it shortly. Nothing has been charged.
                @elseif($status === 'confirmed')
                    Thanks, {{ $first }}. Your studio session is confirmed. See you there!
                @elseif($status === 'cancelled')
                    This booking has been cancelled. Get in touch if you’d like to book another time.
                @else
                    Thanks for recording with us, {{ $first }}.
                @endif
                @if(\App\Support\BookingMailer::delivering())<br>A copy has been sent to <strong>{{ $booking->customer_email }}</strong>.@endif
            </p>

            <div class="cf-card">
                <dl class="bk-review">
                    <div class="bk-rv"><dt>Reference</dt><dd><span class="big-v">{{ $booking->reference }}</span><span class="small-v">Keep this for any questions about your booking.</span></dd></div>
                    <div class="bk-rv"><dt>Studio</dt><dd><span class="big-v">{{ $booking->studio->name }}</span><span class="small-v">{{ \App\Models\Studio::durationLabel($booking->duration_minutes) }}</span></dd></div>
                    <div class="bk-rv"><dt>When</dt><dd><span class="big-v">{{ $s->format('l, j F Y') }}</span><span class="small-v">{{ $s->format('g:i A') }} – {{ $e->format('g:i A') }} (studio time, {{ $s->format('T') }})</span></dd></div>
                    <div class="bk-rv"><dt>Guest</dt><dd><span class="big-v">{{ $booking->customer_name }}</span><span class="small-v">{{ $booking->company ? $booking->company . ' · ' : '' }}{{ $booking->customer_email }} · {{ $booking->customer_phone }}</span></dd></div>
                    @if($booking->recording_requirements || $booking->equipment_requirements || $booking->notes)
                        <div class="bk-rv"><dt>Requirements</dt><dd><span class="small-v" style="white-space:pre-wrap">{{ collect(['Recording' => $booking->recording_requirements, 'Equipment' => $booking->equipment_requirements, 'Notes' => $booking->notes])->filter()->map(fn ($v, $k) => "$k: $v")->implode("\n") }}</span></dd></div>
                    @endif
                </dl>
                <div class="bk-total"><span>Estimated total</span><strong>{{ (float) $booking->total_price > 0 ? $cur . number_format((float) $booking->total_price, 0) : 'On request' }}</strong></div>
            </div>

            <div class="ctas no-print">
                <button type="button" class="btn" onclick="window.print()"><span class="roll"><span>Print</span><span aria-hidden="true">Print</span></span></button>
                <a class="btn btn-ghost" href="{{ route('studio.index') }}"><span class="roll"><span>Book another session</span><span aria-hidden="true">Book another session</span></span></a>
            </div>
        </div>
    </div>
</header>
@endsection

@section('styles')
<style>
@media print { .nav, .foot, .cur, .grain, .no-print { display: none !important } .root, body { background: #fff !important } .big .in { animation: none !important } }
</style>
@endsection
