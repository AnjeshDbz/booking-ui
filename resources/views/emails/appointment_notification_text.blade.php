@php
    $a = $appointment;
    $first = \Illuminate\Support\Str::of($a->customer_name)->trim()->explode(' ')->first();
    $cur = $settings->currency_symbol ?? '₹';
    $lead = [
        'created' => 'We’ve received your booking request and will confirm your session shortly.',
        'confirmed' => 'Your session is confirmed. A calendar invite is attached.',
        'cancelled' => 'Your session has been cancelled. Reply to this email if you’d like a new time.',
        'completed' => 'Thanks for being on the show!',
        'updated' => 'Your booking was updated. Here are the latest details.',
    ][$type] ?? 'Here are the latest details of your session.';
@endphp
Hi {{ $first }},

{{ $lead }}

Reference: #{{ str_pad($a->id, 5, '0', STR_PAD_LEFT) }}
Show:      {{ $a->service->name ?? '—' }}{{ $a->service ? ' (' . $a->service->duration . ' min)' : '' }}
When:      {{ \Carbon\Carbon::parse($a->appointment_date)->format('l, j F Y') }}, {{ $a->appointment_time }}
@if($a->service)
Fee:       {{ $cur }}{{ number_format($a->service->price, 0) }} ({{ $a->payment_status === 'paid' ? 'paid' : 'not paid yet' }})
@endif

Questions? Just reply to this email.
{{ $settings->business_name ?? config('app.name') }}
