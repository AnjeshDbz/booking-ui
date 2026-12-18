@extends('emails.layout')

@php
    $b = $booking;
    $s = $b->localStart(); $e = $b->localEnd();
    $cur = $settings->currency_symbol ?? '₹';
    $rows = [
        ['Guest', $b->customer_name . ($b->company ? ' · ' . $b->company : ''), $b->customer_email . ' · ' . $b->customer_phone],
        ['Studio', $b->studio->name ?? '—', \App\Models\Studio::durationLabel($b->duration_minutes)],
        ['When', $s->format('l, j F Y'), $s->format('g:i A') . ' – ' . $e->format('g:i A')],
        ['Total', (float) $b->total_price > 0 ? $cur . number_format((float) $b->total_price, 0) : 'No price set', null],
        ['Reference', $b->reference, null],
    ];
    if ($b->recording_requirements) { $rows[] = ['Recording', $b->recording_requirements, null]; }
    if ($b->equipment_requirements) { $rows[] = ['Equipment', $b->equipment_requirements, null]; }
    if ($b->notes) { $rows[] = ['Notes', $b->notes, null]; }
@endphp

@section('preheader'){{ $b->customer_name }} requested {{ $b->studio->name ?? 'the studio' }} for {{ $s->format('j M, g:i A') }}.@endsection

@section('body')
    <span style="display:inline-block;padding:6px 12px;border-radius:999px;background:#A59875;color:#35322E;font:700 11px/1 Helvetica,Arial,sans-serif;letter-spacing:.14em;text-transform:uppercase;">Studio · needs approval</span>
    <h1 style="margin:18px 0 0;font:400 36px/1.05 Georgia,'Times New Roman',serif;color:#35322E;">New studio <span style="background:#D4C18F;border-radius:8px;padding:0 6px;font-style:italic;">request.</span></h1>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:22px;border-top:1px solid #DCCFAE;">
        @foreach($rows as [$label, $value, $sub])
            <tr>
                <td valign="top" style="padding:12px 12px 12px 0;width:110px;border-bottom:1px solid #DCCFAE;font:700 11px/1.6 Helvetica,Arial,sans-serif;letter-spacing:.14em;text-transform:uppercase;color:#625C52;">{{ $label }}</td>
                <td valign="top" style="padding:12px 0;border-bottom:1px solid #DCCFAE;">
                    <div style="font:400 17px/1.35 Georgia,'Times New Roman',serif;color:#35322E;white-space:pre-wrap;">{{ $value }}</div>
                    @if($sub)<div style="margin-top:3px;font:400 14px/1.5 Helvetica,Arial,sans-serif;color:#625C52;">{{ $sub }}</div>@endif
                </td>
            </tr>
        @endforeach
    </table>

    <table role="presentation" cellpadding="0" cellspacing="0" style="margin-top:24px;"><tr>
        <td style="border-radius:999px;background:#35322E;">
            <a href="{{ route('admin.studio.bookings', ['search' => $b->reference]) }}" style="display:inline-block;padding:14px 24px;font:600 14px/1 Helvetica,Arial,sans-serif;color:#FFF8E5;text-decoration:none;">Approve or reject →</a>
        </td>
    </tr></table>
@endsection
