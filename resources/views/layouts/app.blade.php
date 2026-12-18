<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <title>@yield('title', ($siteSettings->business_name ?? 'In A Swank Way!') . ' — Book a session')</title>
    <meta name="theme-color" content="#FFF8E5">
    <meta name="description" content="Choose your service and schedule an appointment in seconds.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/styles.css') }}">
    <script src="{{ asset('assets/vendor/lucide-1.94.0.min.js') }}"></script>
    @yield('styles')
</head>
<body>
<header class="glass" style="position:sticky;top:0;z-index:30;border-bottom:1px solid var(--border)">
    <div class="container-app" style="display:flex;align-items:center;justify-content:space-between;height:64px">
        <a href="{{ route('booking.index') }}" style="display:flex;align-items:center;gap:.55rem;font-weight:800;font-size:1.15rem" class="gradient-text">
            <span style="width:32px;height:32px;border-radius:.75rem;background:linear-gradient(135deg, var(--primary), var(--primary-deep));color:#fff;display:inline-flex;align-items:center;justify-content:center;box-shadow:var(--shadow-primary)"><i data-lucide="calendar-check-2" style="width:18px;height:18px"></i></span>
            <span class="serif" style="font-size:1.45rem;font-weight:400">{{ $siteSettings->business_name ?? 'In A Swank Way!' }}</span>
        </a>
        <nav style="display:flex;align-items:center;gap:.4rem">
            <a href="{{ route('admin.dashboard') }}" class="btn btn-ghost" style="padding:.45rem .75rem"><i data-lucide="layout-dashboard" style="width:16px;height:16px"></i><span style="display:none">Admin</span></a>
            <button class="btn btn-ghost" onclick="toggleTheme()" aria-label="Toggle theme" style="padding:.45rem"><i data-lucide="sun-moon" style="width:18px;height:18px"></i></button>
            <a href="#book" class="btn btn-primary">Book Now</a>
        </nav>
    </div>
</header>

@yield('content')

<footer style="padding:2rem 0;text-align:center;border-top:1px solid var(--border);color:var(--muted);font-size:.85rem">
    © {{ date('Y') }} {{ $siteSettings->business_name ?? 'In A Swank Way!' }}
</footer>

<script src="{{ asset('assets/app.js') }}"></script>
@yield('scripts')
<script>
    window.addEventListener('DOMContentLoaded', () => {
        if (window.lucide) lucide.createIcons();
    });
</script>
</body>
</html>
