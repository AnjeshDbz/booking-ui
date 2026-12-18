@props(['icon' => 'inbox', 'title', 'compact' => false])
<div {{ $attributes->merge(['class' => 'empty' . ($compact ? ' compact' : '')]) }}>
    <div class="empty-icon"><i data-lucide="{{ $icon }}"></i></div>
    <h4>{{ $title }}</h4>
    @if(trim($slot))<p>{{ $slot }}</p>@endif
    {{ $actions ?? '' }}
</div>
