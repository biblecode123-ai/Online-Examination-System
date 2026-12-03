/**
 * Global examination security policy.
 *
 * The policy is configured once on /admin/settings (instead of per exam) and is
 * then written to every examination through the existing per-exam settings
 * field, so the backend enforces the same rules on every attempt.
 */
import { adminExamApi, type AdminExamInput } from './endpoints';
import type { AdminRealExam, AdminRealExamSettings } from './types';

const LOCAL_KEY = 'ofijan.exam_security_settings.v1';

export const DEFAULT_EXAM_SECURITY_SETTINGS: AdminRealExamSettings = {
  fullscreen_required: true,
  tab_switch_detection: true,
  copy_paste_detection: true,
  right_click_detection: true,
  multiple_tab_detection: true,
  watermark_enabled: true,
  watermark_text: 'OFIJAN PROTECTED EXAM',
  network_disconnect_policy: 'resume',
  result_visibility: 'score_only',
};

/** On/off protections, described the same way on every screen that shows them. */
export const SECURITY_FLAGS: {
  key: keyof AdminRealExamSettings;
  label: string;
  hint: string;
}[] = [
  {
    key: 'fullscreen_required',
    label: 'Require fullscreen',
    hint: 'Leaving fullscreen is recorded as a violation.',
  },
  {
    key: 'tab_switch_detection',
    label: 'Detect tab switching',
    hint: 'Logs every move to another tab or window.',
  },
  {
    key: 'copy_paste_detection',
    label: 'Block copy and paste',
    hint: 'Question text cannot be copied during the exam.',
  },
  {
    key: 'right_click_detection',
    label: 'Block right click',
    hint: 'Disables the browser menu on the exam paper.',
  },
  {
    key: 'multiple_tab_detection',
    label: 'Detect multiple tabs',
    hint: 'Flags the same account open in another tab.',
  },
  {
    key: 'watermark_enabled',
    label: 'Watermark with student identity',
    hint: 'Prints the student name across the paper.',
  },
];

/**
 * The settings an exam actually enforces: whatever is stored on it, with the
 * platform defaults filling every value the exam does not override.
 */
export function effectiveExamSecuritySettings(
  settings?: AdminRealExamSettings | null,
): AdminRealExamSettings {
  return { ...DEFAULT_EXAM_SECURITY_SETTINGS, ...(settings ?? {}) };
}

/** One setting where an exam and the global policy disagree. */
export interface PolicyDifference {
  label: string;
  examValue: string;
  globalValue: string;
}

/** Human wording for a policy value, shared by every read-only view. */
function describePolicyValue(key: string, value: unknown): string {
  if (key === 'network_disconnect_policy') {
    return value === 'submit' ? 'Submit the attempt' : 'Resume the attempt';
  }
  if (key === 'result_visibility') {
    return value === 'full_review' ? 'Full review' : 'Score only';
  }
  if (key === 'watermark_text') return String(value ?? '—');
  return value ? 'On' : 'Off';
}

const POLICY_LABELS: Record<string, string> = {
  ...Object.fromEntries(SECURITY_FLAGS.map((flag) => [String(flag.key), flag.label])),
  network_disconnect_policy: 'On network disconnect',
  result_visibility: 'Result visibility',
  watermark_text: 'Watermark text',
};

/**
 * Compare what an exam actually enforces with the global policy. An empty
 * array means the exam is running the latest policy.
 */
export function compareExamSecurityPolicy(
  examSettings: AdminRealExamSettings | null | undefined,
  globalPolicy: AdminRealExamSettings,
): PolicyDifference[] {
  const effective = effectiveExamSecuritySettings(examSettings);
  const keys = [
    ...SECURITY_FLAGS.map((flag) => String(flag.key)),
    'network_disconnect_policy',
    'result_visibility',
    'watermark_text',
  ];

  return keys
    // The watermark text does not apply while the watermark itself is off.
    .filter((key) => key !== 'watermark_text' || Boolean(effective.watermark_enabled))
    .filter((key) => effective[key] !== globalPolicy[key])
    .map((key) => ({
      label: POLICY_LABELS[key] ?? key,
      examValue: describePolicyValue(key, effective[key]),
      globalValue: describePolicyValue(key, globalPolicy[key]),
    }));
}

/** Read the saved global policy, falling back to the recommended defaults. */
export function readExamSecuritySettings(): AdminRealExamSettings {
  try {
    const raw = localStorage.getItem(LOCAL_KEY);
    if (raw) {
      const parsed = JSON.parse(raw) as AdminRealExamSettings;
      if (parsed && typeof parsed === 'object') {
        return { ...DEFAULT_EXAM_SECURITY_SETTINGS, ...parsed };
      }
    }
  } catch {
    /* ignore storage errors */
  }
  return { ...DEFAULT_EXAM_SECURITY_SETTINGS };
}

/** Persist the global policy for this admin console. */
export function writeExamSecuritySettings(settings: AdminRealExamSettings): void {
  try {
    localStorage.setItem(LOCAL_KEY, JSON.stringify(settings));
  } catch {
    /* ignore storage errors */
  }
}

export interface ApplySecurityResult {
  applied: number;
  skipped: number;
  failed: { examId: number; title: string; message: string }[];
}

/** True when an exam carries the given policy values (missing settings = unknown). */
function carriesPolicy(
  actual: AdminRealExamSettings | null | undefined,
  policy: AdminRealExamSettings,
): boolean | null {
  if (!actual || typeof actual !== 'object') return null;
  return Object.entries(policy).every(([key, value]) => actual[key] === value);
}

/**
 * Create an examination that is born with the current global policy, so a new
 * exam never starts life with weaker protections than the ones configured on
 * /admin/settings. The create endpoint accepts `settings`; if the response
 * shows the policy did not stick, it is written once more via PATCH.
 */
export async function createExamWithSecurityPolicy(
  input: AdminExamInput,
): Promise<AdminRealExam> {
  const settings = readExamSecuritySettings();
  const exam = await adminExamApi.createExam({ ...input, settings });

  if (carriesPolicy(exam.settings, settings) !== false) return exam;

  try {
    return await adminExamApi.updateExam(exam.id, { settings });
  } catch (error) {
    console.warn('New exam was created without the global security policy:', error);
    return exam;
  }
}

/** An exam can still be edited only while it has not started. */
export function isExamEditable(exam: AdminRealExam): boolean {
  if (exam.started_at && exam.started_at !== 'null') return false;
  if (exam.completed_at && exam.completed_at !== 'null') return false;
  return !['running', 'completed', 'cancelled', 'archived'].includes(exam.lifecycle_status ?? '');
}

/** What an apply run would touch, so the admin can be told before it happens. */
export interface ApplySecurityPreview {
  exams: AdminRealExam[];
  editable: number;
  skipped: number;
}

/** Count the exams an apply run would change, without writing anything. */
export async function previewExamSecurityApply(): Promise<ApplySecurityPreview> {
  const { items } = await adminExamApi.listExams();
  const editable = items.filter(isExamEditable).length;
  return { exams: items, editable, skipped: items.length - editable };
}

/**
 * Write the global policy into every editable examination. Started/completed
 * exams are skipped because the backend rejects settings changes on them.
 * Pass the exams from a preview to avoid listing them a second time.
 */
export async function applyExamSecuritySettings(
  settings: AdminRealExamSettings,
  exams?: AdminRealExam[],
): Promise<ApplySecurityResult> {
  const items = exams ?? (await adminExamApi.listExams()).items;
  const result: ApplySecurityResult = { applied: 0, skipped: 0, failed: [] };

  for (const exam of items) {
    if (!isExamEditable(exam)) {
      result.skipped += 1;
      continue;
    }
    try {
      await adminExamApi.updateExam(exam.id, { settings });
      result.applied += 1;
    } catch (error) {
      result.failed.push({
        examId: exam.id,
        title: exam.exam_title,
        message: error instanceof Error ? error.message : 'Could not update this exam.',
      });
    }
  }

  return result;
}
