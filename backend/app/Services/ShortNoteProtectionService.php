<?php

namespace App\Services;

use App\Models\StudyMaterial;
use App\Models\SystemSetting;
use App\Models\User;

/**
 * Protection policy + content hygiene for the student-facing Short Note viewer.
 *
 * All decisions are driven by the existing system_settings table (no new
 * settings infrastructure). Frontend deterrence (watermark, copy blocking,
 * blur-on-blur) is keyed off the flags returned here; the backend stays the
 * authority on WHO may read a note via EntitlementService + audience.
 */
class ShortNoteProtectionService
{
    /** Settings cache lifetime (seconds) — avoids a settings query per request. */
    private const SETTINGS_TTL = 60;

    public static function settings(): array
    {
        $defaults = [
            'short_note_protected_viewer_enabled' => true,
            'short_note_watermark_enabled' => true,
            'short_note_watermark_text' => 'OFIJAN PROTECTED CONTENT',
            'short_note_blur_on_focus_loss' => true,
            'short_note_copy_protection_enabled' => true,
            'short_note_print_disabled' => true,
            'short_note_download_disabled' => true,
            'short_note_rate_limit_per_minute' => 30,
            'short_note_escalation_warn_at' => 3,
            'short_note_escalation_lock_at' => 5,
        ];

        $settings = $defaults;

        try {
            $rows = SystemSetting::query()
                ->whereIn('setting_key', array_keys($defaults))
                ->pluck('setting_value', 'setting_key');
        } catch (\Throwable $e) {
            \Log::warning('ShortNoteProtectionService: settings unavailable, using defaults', ['error' => $e->getMessage()]);
            return $defaults;
        }

        foreach ($rows as $key => $value) {
            $settings[$key] = self::cast($value, $defaults[$key]);
        }

        return $settings;
    }

    /** One flag per setting for the viewer payload. */
    public static function flags(): array
    {
        $s = self::settings();

        return [
            'watermark_enabled' => (bool) $s['short_note_watermark_enabled'],
            'watermark_text' => (string) $s['short_note_watermark_text'],
            'blur_on_focus_loss' => (bool) $s['short_note_blur_on_focus_loss'],
            'copy_protection' => (bool) $s['short_note_copy_protection_enabled'],
            'print_disabled' => (bool) $s['short_note_print_disabled'],
            'download_disabled' => (bool) $s['short_note_download_disabled'],
            'escalation_warn_at' => max(1, (int) $s['short_note_escalation_warn_at']),
            'escalation_lock_at' => max(2, (int) $s['short_note_escalation_lock_at']),
        ];
    }

    /**
     * Authorize a user for a short note. Returns null when access is granted,
     * otherwise an [status, message] pair.
     *
     * @return array{0:int,1:string}|null
     */
    public static function authorize(?User $user, StudyMaterial $material): ?array
    {
        if ((string) $material->type !== 'short_note') {
            return [404, 'Short note not found.'];
        }

        if (!$material->is_active || (string) ($material->status ?? 'published') !== 'published') {
            return [404, 'Short note not found.'];
        }

        if (!EntitlementService::canAccess($user, $material->audience ?? 'public', $material)) {
            return [403, 'You do not have the required subscription plan to access this short note.'];
        }

        return null;
    }

    /**
     * Strip dangerous markup from stored rich content before it reaches the
     * student payload. Removes script/style/iframe/object/embed blocks,
     * event-handler attributes, javascript: URLs and disallowed tags.
     */
    public static function sanitize(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        // Remove entire dangerous element blocks (incl. their content).
        $html = preg_replace('#<(script|style|iframe|object|embed|form)\b[^>]*>.*?</\1\s*>#is', '', $html) ?? $html;
        // Remove self-closing / stray dangerous tags.
        $html = preg_replace('#<(script|style|iframe|object|embed|form)\b[^>]*/?>#i', '', $html) ?? $html;

        // Strip event-handler attributes (on*) and javascript:/data: URLs.
        $html = preg_replace('#\son\w+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html) ?? $html;
        $html = preg_replace('#(href|src)\s*=\s*(?:"\s*(?:javascript|vbscript|data)\s*:[^"]*"|\'\s*(?:javascript|vbscript|data)\s*:[^\']*\'|(?:javascript|vbscript|data)\s*:[^\s>]+)#i', '', $html) ?? $html;

        // Allow only the educational formatting subset.
        $allowed = '<p><br><strong><b><em><i><u><s><ul><ol><li><h1><h2><h3><h4><h5><h6>'
            .'<blockquote><code><pre><table><thead><tbody><tr><th><td><sup><sub><span><div><img><a>';

        $html = strip_tags($html, $allowed);

        // Images/links must point at http(s) only (data:/javascript: already removed).
        $html = preg_replace_callback(
            '#<(img|a)\b([^>]*)>#i',
            function ($m) {
                $tag = strtolower($m[1]);
                $attrs = $m[2];
                if ($tag === 'img') {
                    if (!preg_match('#\bsrc\s*=\s*["\']https?://#i', $attrs)) {
                        return '';
                    }
                    return '<img' . preg_replace('#\son\w+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $attrs) . '>';
                }
                if (!preg_match('#\bhref\s*=\s*["\']https?://#i', $attrs)) {
                    // Keep the text, drop the anchor wrapper.
                    return $attrs;
                }
                return '<a' . preg_replace('#\son\w+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $attrs) . ' rel="noopener noreferrer">';
            },
            $html
        ) ?? $html;

        return trim($html);
    }

    /** Log an access event via the existing UserActivityLog table. */
    public static function logAccess(User $user, StudyMaterial $material, string $event, string $ip, string $userAgent): void
    {
        try {
            \App\Models\UserActivityLog::create([
                'user_id' => $user->id,
                'activity_type' => 'short_note_' . $event,
                'reference_id' => $material->id,
                'description' => "Short note '{$material->title}' {$event}",
                'ip_address' => $ip,
                'user_agent' => substr($userAgent, 0, 500),
            ]);
        } catch (\Throwable $e) {
            \Log::warning('short note access log failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Extraction-pattern check: many distinct notes requested by one user in
     * a rolling window. Returns true when the pattern is suspicious. Does NOT
     * block — callers log/flag; thresholds are configurable.
     */
    public static function looksLikeExtraction(User $user, int $windowMinutes = 10, int $distinctNotesThreshold = 25): bool
    {
        try {
            $distinct = \App\Models\UserActivityLog::query()
                ->where('user_id', $user->id)
                ->where('activity_type', 'short_note_view')
                ->where('created_at', '>=', now()->subMinutes($windowMinutes))
                ->distinct('reference_id')
                ->count('reference_id');

            return $distinct >= $distinctNotesThreshold;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function cast($value, $default)
    {
        if (is_bool($default)) {
            return in_array($value, [true, 1, '1', 'true', 'on'], true);
        }
        if (is_int($default)) {
            return (int) $value;
        }

        return (string) $value;
    }
}
