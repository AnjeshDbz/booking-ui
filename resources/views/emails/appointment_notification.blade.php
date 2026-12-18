@extends('emails.layout')

@php
    $a = $appointment;
    $first = \Illuminate\Support\Str::of($a->customer_name)->trim()->explode(' ')->first();
    $date = \Carbon\Carbon::parse($a->appointment_date);
    $cur = $settings->currency_symbol ?? '₹';
    $price = $a->service ? $cur . number_format($a->service->price, 0) : null;
    $copy = [
        'created' => ['We’ve got your', 'request.', 'Thanks for booking a seat on <strong>' . e($a->service->name ?? 'the show') . '</strong>. We’ll review your request and confirm your session shortly.'],
        'confirmed' => ['You’re', 'booked.', 'Your session is confirmed. We can’t wait to have you on the show. A calendar invite is attached.'],
        'cancelled' => ['Session', 'cancelled.', 'Your session below has been cancelled. If that’s unexpected, or you’d like a new time, just reply to this email.'],
        'completed' => ['Thanks for', 'pulling up a chair.', 'It was great having you on the show. Thank you for your time and your story.'],
        'updated' => ['Your booking', 'was updated.', 'We’ve made a change to your session. Here are the latest details. An updated calendar invite is attached.'],
    ][$type] ?? ['Booking', 'update.', 'Here are the latest details of your session.'];
    $tone = ['created' => ['#FBEBC6', '#7A4E08', 'Pending'], 'confirmed' => ['#35322E', '#FFF8E5', 'Confirmed'], 'cancelled' => ['#F5DFDA', '#8E3229', 'Cancelled'], 'completed' => ['#E1EBDB', '#355E39', 'Completed'], 'updated' => ['#35322E', '#FFF8E5', ucfirst($a->status)]][$type] ?? ['#ECE5D3', '#5A5448', ucfirst($a->status)];
    $rows = [
        ['Reference', '#' . str_pad($a->id, 5, '0', STR_PAD_LEFT), null],
        ['Show', $a->service->name ?? '—', $a->service ? $a->service->duration . ' minute session' : null],
        ['When', $date->format('l, j F Y'), $a->appointment_time],
        ['Guest', $a->customer_name, $a->customer_email . ' · ' . $a->customer_phone],
    ];
    if ($price) {
        $rows[] = ['Fee', $price, $a->payment_status === 'paid' ? 'Paid' : ($a->payment_status === 'refunded' ? 'Refunded' : 'Not paid yet')];
    }
@endphp

@section('preheader'){{ strip_tags($copy[2]) }}@endsection

@section('body')
    <span style="display:inline-block;padding:6px 12px;border-radius:999px;background:{{ $tone[0] }};color:{{ $tone[1] }};font:700 11px/1 Helvetica,Arial,sans-serif;letter-spacing:.14em;text-transform:uppercase;">{{ $tone[2] }}</span>
    <h1 style="margin:18px 0 0;font:400 40px/1.05 Georgia,'Times New Roman',serif;color:#35322E;">
        {{ $copy[0] }} <span style="background:#D4C18F;border-radius:8px;padding:0 6px;font-style:italic;">{{ $copy[1] }}</span>
    </h1>
    <p style="margin:18px 0 0;font:400 16px/1.6 Helvetica,Arial,sans-serif;color:#35322E;">Hi {{ $first }},</p>
    <p style="margin:8px 0 0;font:400 16px/1.6 Helvetica,Arial,sans-serif;color:#625C52;">{!! $copy[2] !!}</p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:26px;border-top:1px solid #DCCFAE;">
        @foreach($rows as [$label, $value, $sub])
            <tr>
                <td valign="top" style="padding:14px 12px 14px 0;width:110px;border-bottom:1px solid #DCCFAE;font:700 11px/1.6 Helvetica,Arial,sans-serif;letter-spacing:.14em;text-transform:uppercase;color:#625C52;">{{ $label }}</td>
                <td valign="top" style="padding:14px 0;border-bottom:1px solid #DCCFAE;">
                    <div style="font:400 20px/1.25 Georgia,'Times New Roman',serif;color:#35322E;">{{ $value }}</div>
                    @if($sub)<div style="margin-top:3px;font:400 14px/1.5 Helvetica,Arial,sans-serif;color:#625C52;">{{ $sub }}</div>@endif
                </td>
            </tr>
        @endforeach
    </table>

    @if(in_array($type, ['confirmed', 'updated']) && $a->status !== 'cancelled')
        <p style="margin:22px 0 0;font:400 14px/1.6 Helvetica,Arial,sans-serif;color:#625C52;">Need to move your session? Reply to this email and we’ll help you find another slot.</p>
    @endif

    @php $web = config('services.website.url'); @endphp
    @if($web)
        <table role="presentation" cellpadding="0" cellspacing="0" style="margin-top:26px;"><tr>
            <td style="border-radius:999px;background:#35322E;">
                <a href="{{ $web }}" style="display:inline-block;padding:14px 24px;font:600 14px/1 Helvetica,Arial,sans-serif;color:#FFF8E5;text-decoration:none;">Visit our website →</a>
            </td>
        </tr></table>
    @endif
@endsection
