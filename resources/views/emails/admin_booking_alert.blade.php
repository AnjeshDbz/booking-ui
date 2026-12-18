@extends('emails.layout')

@php
    $a = $appointment;
    $date = \Carbon\Carbon::parse($a->appointment_date);
    $cur = $settings->currency_symbol ?? '₹';
    $paid = $a->payment_status === 'paid';
    $rows = [
        ['Guest', $a->customer_name, $a->customer_email . ' · ' . $a->customer_phone],
        ['Show', $a->service->name ?? '—', $a->service ? $a->service->duration . ' min' : null],
        ['When', $date->format('l, j F Y'), $a->appointment_time],
        ['Payment', $a->service ? $cur . number_format($a->service->price, 0) : '—', $paid ? 'Paid online' : 'Not paid'],
        ['Reference', '#' . str_pad($a->id, 5, '0', STR_PAD_LEFT), ucfirst($a->status)],
    ];
    $adminUrl = route('admin.appointments', ['search' => $a->customer_email]);
@endphp

@section('preheader'){{ $a->customer_name }} booked {{ $a->service->name ?? 'a session' }} for {{ $date->format('j M') }}, {{ $a->appointment_time }}.@endsection

@section('body')
    <span style="display:inline-block;padding:6px 12px;border-radius:999px;background:{{ $paid ? '#E1EBDB' : '#FBEBC6' }};color:{{ $paid ? '#355E39' : '#7A4E08' }};font:700 11px/1 Helvetica,Arial,sans-serif;letter-spacing:.14em;text-transform:uppercase;">{{ $paid ? 'Paid booking' : 'Needs approval' }}</span>
    <h1 style="margin:18px 0 0;font:400 36px/1.05 Georgia,'Times New Roman',serif;color:#35322E;">New <span style="background:#D4C18F;border-radius:8px;padding:0 6px;font-style:italic;">booking.</span></h1>
    <p style="margin:14px 0 0;font:400 16px/1.6 Helvetica,Arial,sans-serif;color:#625C52;">
        {{ $paid ? 'A guest booked and paid online. The session is confirmed.' : 'A guest sent a booking request. Approve or reject it in the dashboard.' }}
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:22px;border-top:1px solid #DCCFAE;">
        @foreach($rows as [$label, $value, $sub])
            <tr>
                <td valign="top" style="padding:12px 12px 12px 0;width:110px;border-bottom:1px solid #DCCFAE;font:700 11px/1.6 Helvetica,Arial,sans-serif;letter-spacing:.14em;text-transform:uppercase;color:#625C52;">{{ $label }}</td>
                <td valign="top" style="padding:12px 0;border-bottom:1px solid #DCCFAE;">
                    <div style="font:400 19px/1.25 Georgia,'Times New Roman',serif;color:#35322E;">{{ $value }}</div>
                    @if($sub)<div style="margin-top:3px;font:400 14px/1.5 Helvetica,Arial,sans-serif;color:#625C52;">{{ $sub }}</div>@endif
                </td>
            </tr>
        @endforeach
    </table>

    <table role="presentation" cellpadding="0" cellspacing="0" style="margin-top:24px;"><tr>
        <td style="border-radius:999px;background:#35322E;">
            <a href="{{ $adminUrl }}" style="display:inline-block;padding:14px 24px;font:600 14px/1 Helvetica,Arial,sans-serif;color:#FFF8E5;text-decoration:none;">Open in dashboard →</a>
        </td>
    </tr></table>
    <p style="margin:14px 0 0;font:400 13px/1.6 Helvetica,Arial,sans-serif;color:#625C52;">Reply to this email to write to the guest directly.</p>
@endsection
