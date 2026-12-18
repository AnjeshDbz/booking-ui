<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline browser-security headers on every web response.
 * The CSP is deliberately conservative (inline scripts are still used in views):
 * it blocks framing by other sites, plugins, <base> hijacking and off-site form posts.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $h = $response->headers;

        $h->set('X-Frame-Options', 'SAMEORIGIN');
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(self "https://checkout.razorpay.com" "https://api.razorpay.com")');
        $h->set('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');

        // Scripts only from this site, Razorpay checkout and Cloudflare Turnstile (optional CAPTCHA).
        // 'unsafe-inline' is still needed for the inline scripts/handlers in the views.
        $csp = "default-src 'self' https: data: blob:; "
            . "script-src 'self' 'unsafe-inline' https://checkout.razorpay.com https://*.razorpay.com https://challenges.cloudflare.com; "
            . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
            . "font-src 'self' https://fonts.gstatic.com data:; "
            . "img-src 'self' data: https:; "
            . "frame-ancestors 'self'; object-src 'none'; base-uri 'self'; form-action 'self'";
        if ($request->isSecure()) {
            $csp .= '; upgrade-insecure-requests';
            $h->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        $h->set('Content-Security-Policy', $csp);

        // Never let browsers or proxies cache admin pages full of guest data.
        if ($request->is('admin', 'admin/*', 'confirmation/*')) {
            $h->set('Cache-Control', 'no-store, private');
        }

        $h->remove('X-Powered-By');

        return $response;
    }
}
