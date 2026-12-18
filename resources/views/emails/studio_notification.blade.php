@extends('emails.layout')

@php
    $b = $booking;
    $first = \Illuminate\Support\Str::of($b->customer_name)->trim()->explode(' ')->first();
    $s = $b->localStart(); $e = $b->localEnd();
    $cur = $settings->currency_symbol ?? '₹';
    $copy = [
        'received' => ['Studio request', 'received.', 'Thanks for your studio request. We’ll check the details and confirm shortly. Nothing is charged yet.'],
        'confirmed' => ['The studio is', 'yours.', 'Your studio session is confirmed. A calendar invite is attached.'],
        'updated' => ['Your booking', 'was updated.', 'We’ve made a change to your studio booking. Here are the latest details.'],
        'cancelled' => ['Studio booking', 'cancelled.', 'Your studio booking below has been cancelled. If that’s unexpected, or you’d like another time, just reply to this email.'],
        'completed' => ['Thanks for', 'recording with us.', 'We hope the session went brilliantly. Come back any time.'],
    ][$type] ?? ['Studio booking', 'update.', 'Here are the latest details.'];
    $tone = ['pending' => ['#FBEBC6', '#7A4E08'], 'confirmed' => ['#35322E', '#FFF8E5'], 'completed' => ['#E1EBDB', '#355E39'], 'cancelled' => ['#F5DFDA', '#8E3229']][$b->status] ?? ['#ECE5D3', '#5A5448'];
    $rows = [
        ['Reference', $b->reference, null],
        ['Studio', $b->studio->name ?? '—', \App\Models\Studio::durationLabel($b->duration_minutes)],
        ['When', $s->format('l, j F Y'), $s->format('g:i A') . ' – ' . $e->format('g:i A') . ' (' . $s->format('T') . ')'],
        ['Guest', $b->customer_name . ($b->company ? ' · ' . $b->company : ''), $b->customer_email . ' · ' . $b->customer_phone],
    ];
    if ((float) $b->total_price > 0) {
        $rows[] = ['Estimated total', $cur . number_format((float) $b->total_price, 0), $cur . number_format((float) $b->hourly_rate, 0) . ' per hour · ' . ($b->payment_status === 'paid' ? 'paid' : 'payable on confirmation')];
    }
@endphp

@section('preheader'){{ $copy[2] }}@endsection

@section('body')
    <span style="display:inline-block;padding:6px 12px;border-radius:999px;background:#A59875;color:#35322E;font:700 11px/1 Helvetica,Arial,sans-serif;letter-spacing:.14em;text-transform:uppercase;">Studio booking</span>
    <span style="display:inline-block;margin-left:6px;padding:6px 12px;border-radius:999px;background:{{ $tone[0] }};color:{{ $tone[1] }};font:700 11px/1 Helvetica,Arial,sans-serif;letter-spacing:.14em;text-transform:uppercase;">{{ ucfirst($b->status) }}</span>
    <h1 style="margin:18px 0 0;font:400 40px/1.05 Georgia,'Times New Roman',serif;color:#35322E;">
        {{ $copy[0] }} <span style="background:#D4C18F;border-radius:8px;padding:0 6px;font-style:italic;">{{ $copy[1] }}</span>
    </h1>
    <p style="margin:18px 0 0;font:400 16px/1.6 Helvetica,Arial,sans-serif;color:#35322E;">Hi {{ $first }},</p>
    <p style="margin:8px 0 0;font:400 16px/1.6 Helvetica,Arial,sans-serif;color:#625C52;">{{ $copy[2] }}</p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:26px;border-top:1px solid #DCCFAE;">
        @foreach($rows as [$label, $value, $sub])
            <tr>
                <td valign="top" style="padding:14px 12px 14px 0;width:120px;border-bottom:1px solid #DCCFAE;font:700 11px/1.6 Helvetica,Arial,sans-serif;letter-spacing:.14em;text-transform:uppercase;color:#625C52;">{{ $label }}</td>
                <td valign="top" style="padding:14px 0;border-bottom:1px solid #DCCFAE;">
                    <div style="font:400 20px/1.25 Georgia,'Times New Roman',serif;color:#35322E;">{{ $value }}</div>
                    @if($sub)<div style="margin-top:3px;font:400 14px/1.5 Helvetica,Arial,sans-serif;color:#625C52;">{{ $sub }}</div>@endif
                </td>
            </tr>
        @endforeach
    </table>

    @if(in_array($type, ['received', 'confirmed', 'updated']))
        <table role="presentation" cellpadding="0" cellspacing="0" style="margin-top:26px;"><tr>
            <td style="border-radius:999px;background:#35322E;">
                <a href="{{ $b->confirmationUrl() }}" style="display:inline-block;padding:14px 24px;font:600 14px/1 Helvetica,Arial,sans-serif;color:#FFF8E5;text-decoration:none;">View your booking →</a>
            </td>
        </tr></table>
    @endif
@endsection
