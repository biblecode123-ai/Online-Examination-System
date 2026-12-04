<?php

namespace App\Services\RealExam;

use App\Models\Exam;

/**
 * Typed access to an exam's real_exam_settings JSON, with platform defaults.
 * The backend is the authority: the CMS writes these values, students can
 * only read the public subset.
 */
final class RealExamSettings
{
    private array $data;

    public function __construct(private readonly Exam $exam)
    {
        $this->data = is_array($exam->real_exam_settings) ? $exam->real_exam_settings : [];
    }

    public static function defaults(): array
    {
        return [
            'attempt_limit' => 1,
            'violation_threshold' => 10,
            'auto_submit_on_threshold' => true,
            'randomize_questions' => true,
            'randomize_options' => true,
            'fullscreen_required' => true,
            'tab_switch_detection' => true,
            'copy_paste_detection' => true,
            'right_click_detection' => true,
            'multiple_tab_detection' => true,
            'network_disconnect_policy' => 'resume', // resume | submit
            'result_visibility' => 'score_only',     // score_only | full_review
            'escalation_warn_at' => 3,               // violations before the student is warned
            'escalation_lock_at' => 5,               // violations before the attempt locks (re-auth), when auto-submit is off
            'watermark_enabled' => true,             // identity watermark over exam content
            'watermark_text' => 'OFIJAN PROTECTED EXAM',
        ];
    }

    public function attemptLimit(): int
    {
        return max(1, (int) ($this->data['attempt_limit'] ?? self::defaults()['attempt_limit']));
    }

    public function violationThreshold(): int
    {
        return max(1, (int) ($this->data['violation_threshold'] ?? self::defaults()['violation_threshold']));
    }

    public function autoSubmitOnThreshold(): bool
    {
        return (bool) ($this->data['auto_submit_on_threshold'] ?? true);
    }

    public function randomizeQuestions(): bool
    {
        return (bool) ($this->data['randomize_questions'] ?? true);
    }

    public function randomizeOptions(): bool
    {
        return (bool) ($this->data['randomize_options'] ?? true);
    }

    public function fullscreenRequired(): bool
    {
        return (bool) ($this->data['fullscreen_required'] ?? true);
    }

    public function submitsOnDisconnect(): bool
    {
        return ($this->data['network_disconnect_policy'] ?? 'resume') === 'submit';
    }

    public function resultVisibility(): string
    {
        $visibility = $this->data['result_visibility'] ?? 'score_only';

        return in_array($visibility, ['score_only', 'full_review'], true)
            ? $visibility
            : 'score_only';
    }

    /** Violation score at which the student is warned (per-attempt). */
    public function escalationWarnAt(): int
    {
        return max(1, (int) ($this->data['escalation_warn_at'] ?? 3));
    }

    /** Violation score at which the attempt locks pending re-auth (per-attempt). */
    public function escalationLockAt(): int
    {
        return max(2, (int) ($this->data['escalation_lock_at'] ?? 5));
    }

    /** Identity watermark over exam content (screenshots stay attributable). */
    public function watermarkEnabled(): bool
    {
        return (bool) ($this->data['watermark_enabled'] ?? true);
    }

    public function watermarkText(): string
    {
        $text = (string) ($this->data['watermark_text'] ?? 'OFIJAN PROTECTED EXAM');

        return $text !== '' ? mb_substr($text, 0, 100) : 'OFIJAN PROTECTED EXAM';
    }
    /** Override map for event violation weights (event_type => weight). */
    public function violationWeights(): array
    {
        $w = $this->data['violation_weights'] ?? [];

        return is_array($w) ? $w : [];
    }

    public function weightFor(string $eventType, int $default): int
    {
        $w = $this->violationWeights();

        return isset($w[$eventType]) ? max(0, (int) $w[$eventType]) : $default;
    }

    /**
     * Public subset safe for the student payload — never includes weights,
     * thresholds policy internals, or anything security-relevant.
     */
    public function toPublicArray(): array
    {
        return [
            'fullscreen_required' => $this->fullscreenRequired(),
            'tab_switch_detection' => (bool) ($this->data['tab_switch_detection'] ?? true),
            'copy_paste_detection' => (bool) ($this->data['copy_paste_detection'] ?? true),
            'right_click_detection' => (bool) ($this->data['right_click_detection'] ?? true),
            'multiple_tab_detection' => (bool) ($this->data['multiple_tab_detection'] ?? true),
            'network_disconnect_policy' => $this->submitsOnDisconnect() ? 'submit' : 'resume',
            'result_visibility' => $this->resultVisibility(),
            'escalation_warn_at' => $this->escalationWarnAt(),
            'escalation_lock_at' => $this->escalationLockAt(),
            'watermark_enabled' => $this->watermarkEnabled(),
            'watermark_text' => $this->watermarkText(),
        ];
    }

    /**
     * Validate a CMS-supplied settings array. Returns [ok, errors].
     *
     * @return array{0:bool,1:array<string,string>}
     */
    public static function validate(array $input): array
    {
        $errors = [];
        $d = self::defaults();

        if (isset($input['attempt_limit']) && (!is_numeric($input['attempt_limit']) || (int) $input['attempt_limit'] < 1 || (int) $input['attempt_limit'] > 100)) {
            $errors['attempt_limit'] = 'attempt_limit must be an integer between 1 and 100.';
        }
        if (isset($input['violation_threshold']) && (!is_numeric($input['violation_threshold']) || (int) $input['violation_threshold'] < 1 || (int) $input['violation_threshold'] > 1000)) {
            $errors['violation_threshold'] = 'violation_threshold must be an integer between 1 and 1000.';
        }
        if (isset($input['network_disconnect_policy']) && ! in_array($input['network_disconnect_policy'], ['resume', 'submit'], true)) {
            $errors['network_disconnect_policy'] = 'network_disconnect_policy must be resume or submit.';
        }
        foreach (['escalation_warn_at' => [1, 100], 'escalation_lock_at' => [2, 100]] as $tKey => [$tMin, $tMax]) {
            if (isset($input[$tKey]) && (!is_numeric($input[$tKey]) || (int) $input[$tKey] < $tMin || (int) $input[$tKey] > $tMax)) {
                $errors[$tKey] = "{$tKey} must be an integer between {$tMin} and {$tMax}.";
            }
        }
        // Escalation thresholds must be ordered: lock never below warn.
        $warn = isset($input['escalation_warn_at']) ? (int) $input['escalation_warn_at'] : null;
        $lock = isset($input['escalation_lock_at']) ? (int) $input['escalation_lock_at'] : null;
        if ($warn !== null && $lock !== null && $lock < $warn) {
            $errors['escalation_lock_at'] = 'escalation_lock_at must be greater than or equal to escalation_warn_at.';
        }
        if (isset($input['result_visibility']) && ! in_array($input['result_visibility'], ['score_only', 'full_review'], true)) {
            $errors['result_visibility'] = 'result_visibility must be score_only or full_review.';
        }
        if (isset($input['watermark_enabled']) && ! is_bool($input['watermark_enabled'])) {
            $errors['watermark_enabled'] = 'watermark_enabled must be a boolean.';
        }
        if (isset($input['watermark_text']) && (! is_string($input['watermark_text']) || mb_strlen($input['watermark_text']) > 100)) {
            $errors['watermark_text'] = 'watermark_text must be a string of at most 100 characters.';
        }
        foreach (['auto_submit_on_threshold', 'randomize_questions', 'randomize_options', 'fullscreen_required', 'tab_switch_detection', 'copy_paste_detection', 'right_click_detection', 'multiple_tab_detection'] as $boolKey) {
            if (array_key_exists($boolKey, $input) && ! is_bool($input[$boolKey])) {
                $errors[$boolKey] = "{$boolKey} must be a boolean.";
            }
        }
        if (isset($input['violation_weights']) && ! is_array($input['violation_weights'])) {
            $errors['violation_weights'] = 'violation_weights must be an object of event_type => integer.';
        }

        // Unknown keys are dropped by the writer; only structure errors block.
        return [$errors === [], $errors];
    }

    /** Canonical payload written by the CMS: defaults + validated overrides. */
    public static function sanitize(array $input): array
    {
        [$ok] = self::validate($input);

        if (! $ok) {
            throw new \InvalidArgumentException('Invalid real exam settings.');
        }

        $out = [];
        foreach (array_keys(self::defaults()) as $key) {
            if (array_key_exists($key, $input)) {
                $out[$key] = $input[$key];
            }
        }
        if (array_key_exists('violation_weights', $input) && is_array($input['violation_weights'])) {
            $clean = [];
            foreach ($input['violation_weights'] as $type => $weight) {
                if (\App\Support\RealExamEventTypes::isValid((string) $type)) {
                    $clean[(string) $type] = max(0, (int) $weight);
                }
            }
            $out['violation_weights'] = $clean;
        }

        return $out;
    }
}
