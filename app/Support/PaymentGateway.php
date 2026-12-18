<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Schema;

/**
 * Razorpay settings: keys saved in Admin → Settings win; otherwise the
 * RAZORPAY_KEY / RAZORPAY_SECRET values from .env (config/services.php) are used.
 */
class PaymentGateway
{
    private static ?bool $columns = null;

    /** Whether the payment-settings migration has run. */
    public static function storable(): bool
    {
        if (self::$columns === null) {
            try {
                self::$columns = Schema::hasColumn('settings', 'razorpay_key_id');
            } catch (\Throwable $e) {
                self::$columns = false;
            }
        }

        return self::$columns;
    }

    private static function settings(): ?Setting
    {
        return self::storable() ? Setting::first() : null;
    }

    /** Online payment switched on (default: on). */
    public static function enabled(): bool
    {
        $s = self::settings();

        return $s ? (bool) ($s->payment_enabled ?? true) : true;
    }

    public static function keyId(): ?string
    {
        return self::settings()?->razorpay_key_id ?: (config('services.razorpay.key') ?: null);
    }

    public static function secret(): ?string
    {
        try {
            $saved = self::settings()?->razorpay_key_secret;
        } catch (\Throwable $e) {
            $saved = null; // undecryptable (APP_KEY changed)
        }

        return $saved ?: (config('services.razorpay.secret') ?: null);
    }

    /** Razorpay webhook secret: saved in Settings, else RAZORPAY_WEBHOOK_SECRET in .env. */
    public static function webhookSecret(): ?string
    {
        try {
            $saved = self::storable() && \Illuminate\Support\Facades\Schema::hasColumn('settings', 'razorpay_webhook_secret')
                ? self::settings()?->razorpay_webhook_secret : null;
        } catch (\Throwable $e) {
            $saved = null;
        }

        return $saved ?: (config('services.razorpay.webhook_secret') ?: null);
    }

    public static function configured(): bool
    {
        return (bool) (self::keyId() && self::secret());
    }

    /** Take online payments right now? */
    public static function active(): bool
    {
        return self::enabled() && self::configured();
    }

    /** 'live', 'test' or null, from the key prefix. */
    public static function mode(): ?string
    {
        $key = (string) self::keyId();

        return str_starts_with($key, 'rzp_live_') ? 'live' : (str_starts_with($key, 'rzp_test_') ? 'test' : null);
    }

    /** Where the keys in use come from: 'dashboard', 'env' or null. */
    public static function source(): ?string
    {
        $s = self::settings();
        if ($s && $s->razorpay_key_id) {
            return 'dashboard';
        }

        return config('services.razorpay.key') ? 'env' : null;
    }

    /** "••••••3fA9" for display; never the secret itself. */
    public static function maskedSecret(): ?string
    {
        $secret = self::secret();

        return $secret ? str_repeat('•', 6) . substr($secret, -4) : null;
    }

    /** Tests can swap in a fake Razorpay client. */
    public static ?\Closure $apiResolver = null;

    public static function api(): object
    {
        if (self::$apiResolver) {
            return (self::$apiResolver)();
        }

        return new \Razorpay\Api\Api(self::keyId(), self::secret());
    }

    public static function reset(): void
    {
        self::$columns = null;
    }
}
