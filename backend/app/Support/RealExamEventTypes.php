<?php

namespace App\Support;

/**
 * Real Exam anti-cheating event catalog.
 *
 * Single source of truth for event identity, severity, and violation weight.
 * Weights are defaults; an exam may override them via real_exam_settings.
 */
final class RealExamEventTypes
{
    public const EXAM_STARTED = 'EXAM_STARTED';
    public const EXAM_RESUMED = 'EXAM_RESUMED';
    public const EXAM_SUBMITTED = 'EXAM_SUBMITTED';

    public const FULLSCREEN_ENTERED = 'FULLSCREEN_ENTERED';
    public const FULLSCREEN_EXITED = 'FULLSCREEN_EXITED';

    public const TAB_SWITCH = 'TAB_SWITCH';
    public const WINDOW_BLUR = 'WINDOW_BLUR';
    public const WINDOW_FOCUS = 'WINDOW_FOCUS';

    public const COPY_ATTEMPT = 'COPY_ATTEMPT';
    public const PASTE_ATTEMPT = 'PASTE_ATTEMPT';
    public const CUT_ATTEMPT = 'CUT_ATTEMPT';
    public const RIGHT_CLICK_ATTEMPT = 'RIGHT_CLICK_ATTEMPT';

    public const SCREENSHOT_ATTEMPT = 'SCREENSHOT_ATTEMPT';
    public const PRINT_ATTEMPT = 'PRINT_ATTEMPT';

    public const MULTIPLE_TAB_DETECTED = 'MULTIPLE_TAB_DETECTED';
    public const PAGE_REFRESH = 'PAGE_REFRESH';
    public const BROWSER_BACK = 'BROWSER_BACK';

    public const NETWORK_DISCONNECTED = 'NETWORK_DISCONNECTED';
    public const NETWORK_RECONNECTED = 'NETWORK_RECONNECTED';

    public const SESSION_DUPLICATION = 'SESSION_DUPLICATION';
    public const DEVTOOLS_SUSPECTED = 'DEVTOOLS_SUSPECTED';

    public const TIME_EXPIRED = 'TIME_EXPIRED';
    public const AUTO_SUBMITTED = 'AUTO_SUBMITTED';
    public const VIOLATION_THRESHOLD_REACHED = 'VIOLATION_THRESHOLD_REACHED';

    public const ESCALATION_WARNED = 'ESCALATION_WARNED';
    public const ESCALATION_LOCKED = 'ESCALATION_LOCKED';
    public const ESCALATION_REAUTHORIZED = 'ESCALATION_REAUTHORIZED';

    public const SEVERITY_INFO = 'info';
    public const SEVERITY_LOW = 'low';
    public const SEVERITY_MEDIUM = 'medium';
    public const SEVERITY_HIGH = 'high';
    public const SEVERITY_CRITICAL = 'critical';

    /**
     * [severity, default violation weight] per event type. Weight 0 means the
     * event is recorded for the audit trail only — low-level browser noise
     * (focus changes, network blips) never fails a student by itself.
     *
     * @return array<string, array{0:string,1:int}>
     */
    public static function catalog(): array
    {
        return [
            self::EXAM_STARTED => [self::SEVERITY_INFO, 0],
            self::EXAM_RESUMED => [self::SEVERITY_INFO, 0],
            self::EXAM_SUBMITTED => [self::SEVERITY_INFO, 0],
            self::FULLSCREEN_ENTERED => [self::SEVERITY_INFO, 0],
            self::FULLSCREEN_EXITED => [self::SEVERITY_MEDIUM, 1],
            self::TAB_SWITCH => [self::SEVERITY_MEDIUM, 1],
            self::WINDOW_BLUR => [self::SEVERITY_LOW, 0],
            self::WINDOW_FOCUS => [self::SEVERITY_INFO, 0],
            self::COPY_ATTEMPT => [self::SEVERITY_MEDIUM, 1],
            self::PASTE_ATTEMPT => [self::SEVERITY_MEDIUM, 1],
            self::CUT_ATTEMPT => [self::SEVERITY_MEDIUM, 1],
            self::RIGHT_CLICK_ATTEMPT => [self::SEVERITY_LOW, 0],
            self::SCREENSHOT_ATTEMPT => [self::SEVERITY_HIGH, 2],
            self::PRINT_ATTEMPT => [self::SEVERITY_MEDIUM, 1],
            self::MULTIPLE_TAB_DETECTED => [self::SEVERITY_HIGH, 3],
            self::PAGE_REFRESH => [self::SEVERITY_LOW, 0],
            self::BROWSER_BACK => [self::SEVERITY_LOW, 0],
            self::NETWORK_DISCONNECTED => [self::SEVERITY_INFO, 0],
            self::NETWORK_RECONNECTED => [self::SEVERITY_INFO, 0],
            self::SESSION_DUPLICATION => [self::SEVERITY_HIGH, 5],
            self::DEVTOOLS_SUSPECTED => [self::SEVERITY_MEDIUM, 1],
            self::TIME_EXPIRED => [self::SEVERITY_INFO, 0],
            self::AUTO_SUBMITTED => [self::SEVERITY_INFO, 0],
            self::VIOLATION_THRESHOLD_REACHED => [self::SEVERITY_CRITICAL, 0],
            self::ESCALATION_WARNED => [self::SEVERITY_MEDIUM, 0],
            self::ESCALATION_LOCKED => [self::SEVERITY_HIGH, 0],
            self::ESCALATION_REAUTHORIZED => [self::SEVERITY_INFO, 0],
        ];
    }

    public static function isValid(string $type): bool
    {
        return array_key_exists($type, self::catalog());
    }

    /** @return array{0:string,1:int} [severity, defaultWeight] */
    public static function meta(string $type): array
    {
        return self::catalog()[$type] ?? [self::SEVERITY_LOW, 0];
    }
}
