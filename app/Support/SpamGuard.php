<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Anti-spam checks for public forms:
 *  - honeypot field `company_website` must stay empty,
 *  - encrypted `_started` stamp: form open ≥ 3 s and ≤ 12 h,
 *  - Cloudflare Turnstile when TURNSTILE_SECRET_KEY is set.
 */
class SpamGuard
{
    public static function stamp(): string
    {
        return Crypt::encryptString((string) now()->timestamp);
    }

    /** null = OK, otherwise a message for the visitor. */
    public static function check(Request $request): ?string
    {
        if ($request->filled('company_website') || !self::timingOk($request->input('_started'))) {
            return 'Please refresh the page and try again.';
        }
        if (config('services.turnstile.secret_key') && !self::turnstileOk($request)) {
            return 'Please complete the “I’m human” check and try again.';
        }

        return null;
    }

    private static function timingOk(?string $stamp): bool
    {
        if (!$stamp) {
            return false;
        }
        try {
            $elapsed = now()->timestamp - (int) Crypt::decryptString($stamp);
        } catch (DecryptException $e) {
            return false;
        }

        return $elapsed >= 3 && $elapsed <= 12 * 3600;
    }

    private static function turnstileOk(Request $request): bool
    {
        $token = (string) $request->input('cf-turnstile-response');
        if ($token === '' || strlen($token) > 2048) {
            return false;
        }
        try {
            return (bool) Http::asForm()->timeout(8)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => config('services.turnstile.secret_key'), 'response' => $token, 'remoteip' => $request->ip(),
            ])->json('success');
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }
}
