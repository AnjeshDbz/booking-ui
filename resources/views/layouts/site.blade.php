@php
    $brand = $siteSettings->business_name ?? 'In A Swank Way!';
    $web = config('services.website.url');
    $waDigits = preg_replace('/\D+/', '', $siteSettings->business_phone ?? '');
    $whatsapp = strlen($waDigits) >= 10 ? 'https://wa.me/' . $waDigits : null;
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', 'Book a podcast session — ' . $brand)</title>
<meta name="description" content="@yield('description', 'Book a recording session on the ' . $brand . ' podcast. Pick your show, choose a slot and confirm in a few steps.')">
<meta name="theme-color" content="#FFF8E5">
<link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&amp;family=Space+Grotesk:wght@400;500;600;700&amp;display=swap">
<link rel="stylesheet" href="{{ asset('assets/site/site.css') }}">
<link rel="stylesheet" href="{{ asset('assets/site/booking.css') }}">
@yield('styles')
</head>
<body>
<div class="root" id="top" data-ref="root">
<svg class="grain" aria-hidden="true"><filter id="grainf"><feTurbulence type="fractalNoise" baseFrequency="0.85" numOctaves="3" stitchTiles="stitch"></feTurbulence></filter><rect width="100%" height="100%" filter="url(#grainf)"></rect></svg>

<nav class="nav" aria-label="Main"><div class="wrap">
    <a class="logo bk-logo" href="{{ $web ?: route('booking.index') }}"><img src="{{ asset('assets/site/logo.svg') }}" alt="{{ $brand }}" width="683" height="113"></a>
    @if($web)
        <a class="btn" href="{{ $web }}"><span class="roll"><span>← Back to website</span><span aria-hidden="true">← Back to website</span></span></a>
    @else
        <a class="btn" href="{{ route('booking.index') }}#book"><span class="roll"><span>Book a session</span><span aria-hidden="true">Book a session</span></span></a>
    @endif
</div></nav>

@yield('content')

@unless(View::hasSection('hide_footer'))
<footer class="foot dark"><div class="wrap">
    <span>© {{ date('Y') }} {{ $brand }}</span>
    <nav class="sitemap" aria-label="Footer">
        @if($web)
            <a href="{{ $web }}">Back to website</a>
        @endif
        <a href="{{ route('booking.index') }}#book">Book a session</a>
        @if($whatsapp)<a href="{{ $whatsapp }}">WhatsApp</a>@endif
        @if(!empty($siteSettings->business_email))<a href="mailto:{{ $siteSettings->business_email }}">{{ $siteSettings->business_email }}</a>@endif
        <a href="{{ route('login') }}">Studio login</a>
    </nav>
</div></footer>
@endunless

<div class="cur" data-ref="cur" aria-hidden="true"><span data-ref="curTxt">View</span></div>
</div>
<script src="{{ asset('assets/site/site.js') }}" defer></script>
@yield('scripts')
</body>
</html>
