<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

/**
 * Admin activity trail → storage/logs/audit-YYYY-MM-DD.log (JSON lines, kept 180 days).
 * Never pass secrets (passwords, API keys) in $context.
 */
class Audit
{
    public static function log(string $action, array $context = []): void
    {
        try {
            $user = auth()->user();
            $request = request();
            Log::channel('audit')->info($action, array_merge([
                'user_id' => $user?->id,
                'user' => $user?->email,
                'role' => $user?->role,
                'ip' => $request?->ip(),
                'agent' => mb_substr((string) $request?->userAgent(), 0, 160),
            ], $context));
        } catch (\Throwable $e) {
            report($e); // logging must never break the action itself
        }
    }

    /** Most recent entries, newest first (for the Team page). */
    public static function recent(int $limit = 50): array
    {
        $files = glob(storage_path('logs/audit-*.log')) ?: [];
        rsort($files); // date-named, so newest file first
        $out = [];
        foreach ($files as $file) {
            $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            foreach (array_reverse($lines) as $line) {
                $row = json_decode($line, true);
                if (!is_array($row)) {
                    continue;
                }
                $out[] = [
                    'time' => $row['datetime'] ?? null,
                    'action' => $row['message'] ?? '',
                    'context' => $row['context'] ?? [],
                ];
                if (count($out) >= $limit) {
                    return $out;
                }
            }
        }

        return $out;
    }
}
