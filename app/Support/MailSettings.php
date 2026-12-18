<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/**
 * SMTP details saved in Admin → Settings → Email override the MAIL_* values in .env.
 * apply() runs once per request (AppServiceProvider) and again right after saving.
 */
class MailSettings
{
    /** Common providers: host, port, encryption. */
    public const PRESETS = [
        'hostinger' => ['Hostinger', 'smtp.hostinger.com', 465, 'ssl'],
        'gmail' => ['Gmail / Google Workspace', 'smtp.gmail.com', 587, 'tls'],
        'outlook' => ['Outlook / Microsoft 365', 'smtp.office365.com', 587, 'tls'],
        'zoho' => ['Zoho Mail (India)', 'smtp.zoho.in', 465, 'ssl'],
    ];

    public static function storable(): bool
    {
        try {
            return Schema::hasColumn('settings', 'mail_host');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Saved and switched on? */
    public static function active(?Setting $s = null): bool
    {
        $s ??= self::settings();

        return (bool) ($s?->mail_enabled && $s->mail_host && $s->mail_port);
    }

    public static function apply(?Setting $s = null): void
    {
        $s ??= self::settings();
        if (!self::active($s)) {
            return;
        }

        try {
            $password = $s->mail_password;
        } catch (\Throwable $e) {
            $password = null; // undecryptable (APP_KEY changed): re-enter in Settings
        }

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.scheme' => $s->mail_encryption === 'ssl' ? 'smtps' : 'smtp', // 'smtp' upgrades with STARTTLS when offered
            'mail.mailers.smtp.url' => null,
            'mail.mailers.smtp.host' => $s->mail_host,
            'mail.mailers.smtp.port' => (int) $s->mail_port,
            'mail.mailers.smtp.username' => $s->mail_username,
            'mail.mailers.smtp.password' => $password,
            'mail.mailers.smtp.timeout' => 15,
        ]);

        if ($s->mail_from_address) {
            config(['mail.from.address' => $s->mail_from_address]);
        }
        if ($s->mail_from_name) {
            config(['mail.from.name' => $s->mail_from_name]);
        }

        // Drop any mailer already built with the old settings.
        try {
            Mail::purge('smtp');
        } catch (\Throwable $e) {
        }
    }

    private static function settings(): ?Setting
    {
        try {
            return Setting::first();
        } catch (\Throwable $e) {
            return null; // e.g. before the first migration
        }
    }
}
