<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\SystemSetting;
use App\Models\UserActivityLog;
use App\Services\ShortNoteProtectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Admin panel for short-note content protection.
 *
 * GET  /admin/short-note-protection/settings  current protection settings + event catalogue
 * PUT  /admin/short-note-protection/settings  validate + persist tuning (audited)
 * GET  /admin/short-note-protection/events    paginated protection event trail (filters)
 * GET  /admin/short-note-protection/students  per-student violation aggregates (paginated)
 *
 * All data comes from the existing user_activity_logs + system_settings
 * tables — no new storage. Writes are restricted to the allowlisted setting
 * keys and every change is audited.
 */
class ShortNoteProtectionController extends BaseController
{
    /** Tunable keys with their types and bounds (allowlist — nothing else is writable). */
    private const EDITABLE = [
        'short_note_protected_viewer_enabled' => 'bool',
        'short_note_watermark_enabled'        => 'bool',
        'short_note_watermark_text'           => 'string:100',
        'short_note_blur_on_focus_loss'       => 'bool',
        'short_note_copy_protection_enabled'  => 'bool',
        'short_note_print_disabled'           => 'bool',
        'short_note_download_disabled'        => 'bool',
        'short_note_rate_limit_per_minute'    => 'int:1-600',
        'short_note_escalation_warn_at'       => 'int:1-100',
        'short_note_escalation_lock_at'       => 'int:2-100',
    ];

    /** Student-side allowlist (must mirror StudentShortNoteController validation). */
    private const PROTECTION_EVENTS = [
        'copy_attempt', 'save_attempt', 'print_attempt', 'screenshot_attempt',
        'focus_loss', 'escape_blur_attempt', 'escalation_locked',
    ];

    public function settings(): JsonResponse
    {
        return $this->successResponse([
            'settings'    => ShortNoteProtectionService::settings(),
            'event_types' => self::PROTECTION_EVENTS,
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $incoming = (array) $request->input('settings', []);

        $errors = [];
        $clean = [];

        foreach ($incoming as $key => $value) {
            if (! isset(self::EDITABLE[$key])) {
                $errors[$key] = 'Unknown setting key.';
                continue;
            }

            $rule = self::EDITABLE[$key];

            if ($rule === 'bool') {
                if (! is_bool($value)) {
                    $errors[$key] = 'Must be a boolean.';
                    continue;
                }
                $clean[$key] = $value;
            } elseif (str_starts_with($rule, 'int:')) {
                [$min, $max] = array_map('intval', explode('-', explode(':', $rule)[1]));
                if (! is_numeric($value) || (int) $value < $min || (int) $value > $max) {
                    $errors[$key] = "Must be an integer between {$min} and {$max}.";
                    continue;
                }
                $clean[$key] = (int) $value;
            } else {
                $maxLen = (int) explode(':', $rule)[1];
                if (! is_string($value) || mb_strlen($value) > $maxLen) {
                    $errors[$key] = "Must be a string of at most {$maxLen} characters.";
                    continue;
                }
                $clean[$key] = $value;
            }
        }

        // Cross-field rule: lock threshold must not be lower than warn threshold.
        $warn = $clean['short_note_escalation_warn_at']
            ?? (int) ShortNoteProtectionService::settings()['short_note_escalation_warn_at'];
        $lock = $clean['short_note_escalation_lock_at']
            ?? (int) ShortNoteProtectionService::settings()['short_note_escalation_lock_at'];
        if ($lock < $warn) {
            $errors['short_note_escalation_lock_at'] = 'Lock threshold must be greater than or equal to the warn threshold.';
        }

        if ($errors !== []) {
            return $this->errorResponse('Validation failed.', 422, $errors);
        }

        foreach ($clean as $key => $value) {
            $stored = is_bool($value) ? ($value ? '1' : '0') : (string) $value;

            $existing = SystemSetting::withTrashed()->where('setting_key', $key)->first();

            if ($existing) {
                if ($existing->trashed()) {
                    $existing->restore();
                }
                $existing->setting_value = $stored;
                $existing->save();
            } else {
                SystemSetting::create([
                    'setting_key' => $key,
                    'setting_value' => $stored,
                    'description' => 'Short note protection setting (admin panel)',
                ]);
            }
        }

        // Audit trail: who changed what (keys + new values only).
        try {
            UserActivityLog::create([
                'user_id' => $request->user()->id,
                'activity_type' => 'short_note_protection_settings_updated',
                'description' => 'Updated short-note protection settings: ' . implode(', ', array_keys($clean)),
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 500),
                'metadata' => $clean,
            ]);
        } catch (\Throwable $e) {
            \Log::warning('short-note settings audit log failed', ['error' => $e->getMessage()]);
        }

        return $this->successResponse(
            ShortNoteProtectionService::settings(),
            'Protection settings updated.'
        );
    }

    /**
     * GET /admin/short-note-protection/events
     * Paginated protection-event trail from user_activity_logs.
     * Filters: activity_type (allowlisted short_note_*), user_id, note_id,
     * date range, search (user name/email or note title).
     */
    public function events(Request $request): JsonResponse
    {
        $request->validate([
            'per_page' => 'nullable|integer|min:1|max:100',
            'page' => 'nullable|integer|min:1',
            'activity_type' => 'nullable|string|max:80',
            'user_id' => 'nullable|integer|min:1',
            'note_id' => 'nullable|integer|min:1',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'search' => 'nullable|string|max:120',
        ]);

        $types = [
            'short_note_protection_event_copy_attempt',
            'short_note_protection_event_save_attempt',
            'short_note_protection_event_print_attempt',
            'short_note_protection_event_screenshot_attempt',
            'short_note_protection_event_focus_loss',
            'short_note_protection_event_escape_blur_attempt',
            'short_note_protection_event_escalation_locked',
            'short_note_reauth_failed',
            'short_note_reauthorized',
            'short_note_access_denied',
            'short_note_view',
            'short_note_download',
        ];

        $query = UserActivityLog::query()
            ->whereIn('activity_type', $types)
            ->orderByDesc('created_at');

        if ($type = $request->input('activity_type')) {
            $query->where('activity_type', $type);
        }
        if ($userId = $request->input('user_id')) {
            $query->where('user_id', (int) $userId);
        }
        if ($noteId = $request->input('note_id')) {
            $query->where('reference_id', (int) $noteId);
        }
        if ($from = $request->input('from')) {
            $query->where('created_at', '>=', $from);
        }
        if ($to = $request->input('to')) {
            $query->where('created_at', '<=', $to);
        }

        $paginator = $query
            ->with(['user:id,name,email', 'note:id,title'])
            ->paginate((int) $request->input('per_page', 25));

        $paginator->getCollection()->transform(function (UserActivityLog $row) {
            return [
                'id' => $row->id,
                'user_id' => $row->user_id,
                'user' => $row->user ? ['id' => $row->user->id, 'name' => $row->user->name, 'email' => $row->user->email] : null,
                'note_id' => $row->reference_id,
                'note_title' => $row->note?->title,
                'event_type' => $row->activity_type,
                'description' => $row->description,
                'ip_address' => $row->ip_address,
                'metadata' => $row->metadata,
                'created_at' => optional($row->created_at)->toIso8601String(),
            ];
        });

        return $this->successResponse($paginator->toArray());
    }

    /**
     * GET /admin/short-note-protection/students
     * Per-student violation aggregates over the protection-event trail,
     * ordered by risk (violation count), paginated. Search by name/email.
     */
    public function students(Request $request): JsonResponse
    {
        $request->validate([
            'per_page' => 'nullable|integer|min:1|max:100',
            'page' => 'nullable|integer|min:1',
            'search' => 'nullable|string|max:120',
        ]);

        $violationTypes = [
            'short_note_protection_event_copy_attempt',
            'short_note_protection_event_save_attempt',
            'short_note_protection_event_print_attempt',
            'short_note_protection_event_screenshot_attempt',
            'short_note_protection_event_focus_loss',
            'short_note_protection_event_escape_blur_attempt',
            'short_note_protection_event_escalation_locked',
            'short_note_reauth_failed',
        ];

        $query = DB::table('user_activity_logs')
            ->join('users', 'users.id', '=', 'user_activity_logs.user_id')
            ->whereIn('user_activity_logs.activity_type', $violationTypes)
            ->groupBy('user_activity_logs.user_id', 'users.name', 'users.email')
            ->select(
                'user_activity_logs.user_id',
                'users.name',
                'users.email',
                DB::raw('COUNT(*) as violations'),
                DB::raw('COUNT(DISTINCT user_activity_logs.reference_id) as distinct_notes'),
                DB::raw('SUM(CASE WHEN user_activity_logs.activity_type = "short_note_protection_event_escalation_locked" THEN 1 ELSE 0 END) as locks'),
                DB::raw('SUM(CASE WHEN user_activity_logs.activity_type = "short_note_reauth_failed" THEN 1 ELSE 0 END) as failed_reauths'),
                DB::raw('MAX(user_activity_logs.created_at) as last_violation_at')
            )
            ->orderByDesc('violations');

        if ($search = $request->input('search')) {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $search) . '%';
            $query->where(function ($q) use ($like) {
                $q->where('users.name', 'like', $like)->orWhere('users.email', 'like', $like);
            });
        }

        $paginator = $query->paginate((int) $request->input('per_page', 25));

        $rows = collect($paginator->items())->map(function ($row) {
            return [
                'user_id' => (int) $row->user_id,
                'name' => $row->name,
                'email' => $row->email,
                'violations' => (int) $row->violations,
                'distinct_notes' => (int) $row->distinct_notes,
                'locks' => (int) $row->locks,
                'failed_reauths' => (int) $row->failed_reauths,
                'last_violation_at' => $row->last_violation_at,
            ];
        })->values();

        return $this->successResponse([
            'data' => $rows,
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }
}
