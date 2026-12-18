{{-- Shared branded email shell (table layout + inline styles for email clients).
     Colours follow the website: cream #FFF8E5 / #F7EDD2, ink #35322E, gold #D4C18F, muted #625C52. --}}
@php
    $s = $settings ?? \App\Models\Setting::first();
    $brand = $s->business_name ?? config('app.name');
    $web = config('services.website.url');
    $appIsPublic = !preg_match('~//(localhost|127\.0\.0\.1)(:|/|$)~', (string) config('app.url'));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light only">
<title>{{ $brand }}</title>
</head>
<body style="margin:0;padding:0;background:#FFF8E5;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;">@yield('preheader')</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#FFF8E5;">
<tr><td align="center" style="padding:32px 16px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;font-family:'Space Grotesk',Helvetica,Arial,sans-serif;color:#35322E;">
        {{-- Wordmark --}}
        <tr><td style="padding:0 4px 20px;">
            <table role="presentation" cellpadding="0" cellspacing="0"><tr>
                <td style="width:36px;height:36px;border-radius:18px;background:#35322E;color:#FFF8E5;font:700 17px/36px Helvetica,Arial,sans-serif;text-align:center;">i!</td>
                <td style="padding-left:10px;font:700 20px/1 Helvetica,Arial,sans-serif;letter-spacing:-.01em;color:#35322E;">{{ \Illuminate\Support\Str::lower($brand) }}</td>
            </tr></table>
        </td></tr>

        {{-- Card --}}
        <tr><td style="background:#F7EDD2;border:1px solid #E7DCC0;border-radius:24px;padding:36px 32px;">
            @yield('body')
        </td></tr>

        {{-- Footer --}}
        <tr><td style="padding:24px 8px 0;font:400 13px/1.6 Helvetica,Arial,sans-serif;color:#625C52;text-align:center;">
            @if($s?->business_email)Questions? Just reply to this email or write to <a href="mailto:{{ $s->business_email }}" style="color:#35322E;">{{ $s->business_email }}</a>@if($s?->business_phone) · {{ $s->business_phone }}@endif<br>@endif
            @if($web)<a href="{{ $web }}" style="color:#35322E;">{{ preg_replace('~^https?://~', '', $web) }}</a><br>@endif
            © {{ date('Y') }} {{ $brand }}
        </td></tr>
    </table>
</td></tr>
</table>
</body>
</html>
