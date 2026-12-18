<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Wrong passwords (or codes) allowed per account + address before a lockout. */
    private const MAX_ATTEMPTS = 5;
    private const LOCKOUT_SECONDS = 60;

    /** Passwords that are always treated as weak, whatever their length. */
    private const COMMON = ['password', 'password1', 'password123', 'admin', 'admin123', 'admin@123', '12345678', '123456789', '1234567890', 'qwerty123', 'letmein', 'welcome1', 'changeme'];

    public function showLogin()
    {
        if (Auth::check()) {
            return redirect()->route('admin.dashboard');
        }
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $key = $this->throttleKey($credentials['email'], $request);
        $this->ensureNotLockedOut($key, $credentials['email']);

        // Check the password without signing in yet (2FA may still be required).
        if (!Auth::validate($credentials)) {
            RateLimiter::hit($key, self::LOCKOUT_SECONDS);
            Audit::log('auth.failed', ['email' => $credentials['email']]);

            // Same message whether the email exists or not (no account enumeration).
            return back()->withErrors([
                'email' => 'The provided credentials do not match our records.',
            ])->onlyInput('email');
        }

        RateLimiter::clear($key);
        $user = User::where('email', $credentials['email'])->firstOrFail();
        $weak = $this->isWeak($credentials['password']);

        if ($user->hasTwoFactor()) {
            $request->session()->put('login.2fa', [
                'id' => $user->id,
                'remember' => $request->boolean('remember'),
                'weak' => $weak,
                'expires' => now()->addMinutes(5)->timestamp,
            ]);

            return redirect()->route('login.two-factor');
        }

        return $this->completeLogin($request, $user, $request->boolean('remember'), $weak);
    }

    public function showTwoFactor(Request $request)
    {
        if (!$this->pendingTwoFactor($request)) {
            return redirect()->route('login');
        }

        return view('auth.two-factor');
    }

    public function verifyTwoFactor(Request $request)
    {
        $pending = $this->pendingTwoFactor($request);
        if (!$pending) {
            return redirect()->route('login')->withErrors(['email' => 'Your sign-in expired. Please start again.']);
        }

        $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = User::find($pending['id']);
        $key = 'login-2fa:' . $pending['id'] . '|' . $request->ip();
        $this->ensureNotLockedOut($key, $user?->email, 'code');

        $code = trim((string) $request->input('code'));
        $ok = false;
        if ($user && $user->hasTwoFactor()) {
            if (Totp::verify($user->two_factor_secret, $code)) {
                $ok = true;
            } else {
                // One-time recovery code: valid once, then removed.
                $codes = $user->two_factor_recovery_codes ?? [];
                $match = collect($codes)->first(fn ($c) => hash_equals($c, Str::lower($code)));
                if ($match) {
                    $user->forceFill(['two_factor_recovery_codes' => array_values(array_diff($codes, [$match]))])->save();
                    Audit::log('auth.recovery_code_used', ['email' => $user->email, 'remaining' => count($codes) - 1]);
                    $ok = true;
                }
            }
        }

        if (!$ok) {
            RateLimiter::hit($key, self::LOCKOUT_SECONDS);
            Audit::log('auth.2fa_failed', ['email' => $user?->email]);

            return back()->withErrors(['code' => 'That code is not correct. Check your authenticator app and try again.']);
        }

        RateLimiter::clear($key);
        $request->session()->forget('login.2fa');

        return $this->completeLogin($request, $user, (bool) $pending['remember'], (bool) $pending['weak']);
    }

    public function logout(Request $request)
    {
        Audit::log('auth.logout');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('booking.index');
    }

    // ---------------------------------------------------------------- helpers

    private function completeLogin(Request $request, User $user, bool $remember, bool $weak)
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();
        Audit::log('auth.login', ['two_factor' => $user->hasTwoFactor()]);

        // Forced password change is off on a local copy (APP_ENV=local) for easy testing; on everywhere else.
        if ($weak && !app()->environment('local')) {
            // Locked to "My account" until the password is changed (see EnsureStrongPassword).
            $request->session()->put('must_change_password', true);
            Audit::log('auth.weak_password');

            return redirect()->route('admin.account')
                ->with('error', 'Your password is too easy to guess. Please choose a new one to continue.');
        }

        return redirect()->intended(route('admin.dashboard'));
    }

    private function pendingTwoFactor(Request $request): ?array
    {
        $p = $request->session()->get('login.2fa');
        if (!$p || ($p['expires'] ?? 0) < now()->timestamp) {
            $request->session()->forget('login.2fa');

            return null;
        }

        return $p;
    }

    private function throttleKey(string $email, Request $request): string
    {
        return 'login:' . Str::lower($email) . '|' . $request->ip();
    }

    private function ensureNotLockedOut(string $key, ?string $email, string $field = 'email'): void
    {
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);
            Audit::log('auth.locked_out', ['email' => $email]);
            throw ValidationException::withMessages([
                $field => "Too many attempts. Please try again in {$seconds} seconds.",
            ]);
        }
    }

    private function isWeak(string $password): bool
    {
        return in_array(Str::lower($password), self::COMMON, true)
            || Validator::make(['p' => $password], ['p' => [Password::defaults()]])->fails();
    }
}
