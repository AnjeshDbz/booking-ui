<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\BookingMailer;
use App\Support\PaymentGateway;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/** php artisan app:security-check — run before going live and after config changes. */
class SecurityCheck extends Command
{
    protected $signature = 'app:security-check';

    protected $description = 'Check configuration, accounts and files for common security problems';

    private array $rows = [];

    public function handle(): int
    {
        $prod = app()->environment('production');

        $this->check(!config('app.debug') || !$prod, $prod ? 'FAIL' : 'WARN', 'APP_DEBUG is off',
            'Debug pages expose code and secrets. Set APP_DEBUG=false (forced off in production anyway).', !config('app.debug'));
        $this->check($prod, 'WARN', 'APP_ENV is production', 'Set APP_ENV=production on the live server.');
        $this->check(filled(config('app.key')), 'FAIL', 'APP_KEY is set', 'Run php artisan key:generate (saved secrets are encrypted with it).');
        $this->check(str_starts_with((string) config('app.url'), 'https://'), $prod ? 'FAIL' : 'WARN', 'APP_URL uses https', 'Set APP_URL=https://your-domain.');
        $this->check((bool) config('session.secure'), $prod ? 'FAIL' : 'WARN', 'Session cookie is https-only', 'Set SESSION_SECURE_COOKIE=true.');
        $this->check(config('session.http_only') !== false, 'FAIL', 'Session cookie is HttpOnly', 'Set SESSION_HTTP_ONLY=true.');
        $this->check(in_array(config('session.same_site'), ['lax', 'strict'], true), 'WARN', 'Session cookie SameSite', 'Set SESSION_SAME_SITE=lax.');
        $this->check(!in_array(strtolower((string) config('logging.channels.single.level', config('logging.level'))), ['debug'], true) || !$prod, 'WARN', 'LOG_LEVEL not debug in production', 'Set LOG_LEVEL=warning.');

        $db = config('database.connections.' . config('database.default'));
        if (in_array($db['driver'] ?? '', ['mysql', 'mariadb', 'pgsql'], true)) {
            $this->check(($db['username'] ?? '') !== 'root', $prod ? 'FAIL' : 'WARN', 'Database user is not root', 'Create a dedicated database user for the app.');
            $this->check(filled($db['password'] ?? null), $prod ? 'FAIL' : 'WARN', 'Database password is set', 'Use a strong DB_PASSWORD.');
        }

        // Team accounts
        $common = ['password', 'password1', 'password123', 'admin', 'admin123', 'admin@123', '12345678', '123456789', 'qwerty123', 'letmein', 'welcome1', 'changeme'];
        $weak = User::all()->filter(fn ($u) => collect($common)->contains(fn ($p) => Hash::check($p, $u->password)));
        $this->check($weak->isEmpty(), 'FAIL', 'No team account uses a common password',
            'Change the password for: ' . $weak->pluck('email')->implode(', ') . ' (they are forced to on next sign-in).');
        $without2fa = User::where('role', 'admin')->whereNull('two_factor_confirmed_at')->pluck('email');
        $this->check($without2fa->isEmpty(), 'WARN', 'Admins use two-factor sign-in', 'Turn it on in My account for: ' . $without2fa->implode(', '));

        // Payments & mail
        if (PaymentGateway::enabled()) {
            $this->check(PaymentGateway::mode() === 'live' || !$prod, 'WARN', 'Razorpay live keys in production', 'Test keys take no real money.');
            $this->check((bool) PaymentGateway::webhookSecret(), 'WARN', 'Razorpay webhook secret set', 'Settings → Payment gateway → Payment webhook.');
        }
        $this->check(BookingMailer::delivering(), 'WARN', 'Emails are actually sent (not just logged)', 'Settings → Email (SMTP).');
        $this->check(filled(config('services.turnstile.secret_key')), 'INFO', 'CAPTCHA (Turnstile) on the booking form', 'Optional: add TURNSTILE_SITE_KEY / TURNSTILE_SECRET_KEY.');

        // Files that must never sit next to the app
        $risky = collect(array_merge(glob(base_path('*.zip')) ?: [], glob(base_path('*.sql')) ?: [], glob(base_path('*.sql.gz')) ?: []))
            ->map(fn ($f) => basename($f));
        $this->check($risky->isEmpty(), 'FAIL', 'No backups/archives in the project folder', 'Move these out: ' . $risky->implode(', '));
        $publicLeaks = collect(['.env', '.git', 'composer.json', 'database.sqlite'])->filter(fn ($f) => file_exists(public_path($f)));
        $this->check($publicLeaks->isEmpty(), 'FAIL', 'Nothing sensitive inside public/', 'Remove from public/: ' . $publicLeaks->implode(', '));

        $this->table(['Result', 'Check', 'What to do'], $this->rows);
        $fails = collect($this->rows)->where(0, '<fg=red>FAIL</>')->count();
        $this->line($fails ? "<fg=red>{$fails} problem(s) to fix.</>" : '<fg=green>No blocking problems found.</>');
        $this->line('Also run: php composer.phar audit');

        return $fails ? self::FAILURE : self::SUCCESS;
    }

    private function check(bool $ok, string $level, string $what, string $fix, ?bool $displayOk = null): void
    {
        $ok = $displayOk ?? $ok;
        $label = $ok ? '<fg=green>PASS</>' : ['FAIL' => '<fg=red>FAIL</>', 'WARN' => '<fg=yellow>WARN</>', 'INFO' => '<fg=cyan>INFO</>'][$level];
        $this->rows[] = [$label, $what, $ok ? '' : $fix];
    }
}
