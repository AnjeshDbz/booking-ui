@props(['label', 'value', 'icon' => null, 'hint' => null, 'href' => null, 'tone' => null, 'dark' => false])
@php $tag = $href ? 'a' : 'div'; @endphp
<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'stat' . ($dark ? ' dark-card' : '')]) }}>
    @if($tone)<span class="stat-tone" style="background: var(--st-{{ $tone }}-dot)"></span>@endif
    <div class="stat-top">
        <span class="stat-label">{{ $label }}</span>
        @if($icon)<span class="stat-icon"><i data-lucide="{{ $icon }}"></i></span>@endif
    </div>
    <div class="stat-value">{{ $value }}</div>
    @if($hint)<div class="stat-hint">{{ $hint }}</div>@endif
</{{ $tag }}>
