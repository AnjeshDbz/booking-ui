@props(['status', 'type' => 'booking'])
@php
    $status = $status ?: 'pending';
    $labels = [
        'booking' => ['pending' => 'Pending', 'confirmed' => 'Confirmed', 'completed' => 'Completed', 'cancelled' => 'Cancelled'],
        'payment' => ['unpaid' => 'Unpaid', 'paid' => 'Paid', 'refunded' => 'Refunded'],
    ];
@endphp
<span {{ $attributes->merge(['class' => 'badge badge-' . $status]) }}>{{ $labels[$type][$status] ?? ucfirst($status) }}</span>
