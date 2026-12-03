import { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'wouter';
import {
  AlertCircle,
  ArrowRight,
  CheckCircle2,
  Database,
  Info,
  RotateCcw,
  Save,
  Shield,
} from 'lucide-react';
import { Button, ConfirmDialog, ErrorBox, PageTitle } from '../../components/shell';
import { autosaveApi, DEFAULT_AUTOSAVE_SETTINGS } from '../../lib/endpoints';
import {
  SECURITY_FLAGS,
  applyExamSecuritySettings,
  previewExamSecurityApply,
  readExamSecuritySettings,
  writeExamSecuritySettings,
  DEFAULT_EXAM_SECURITY_SETTINGS,
  type ApplySecurityPreview,
  type ApplySecurityResult,
} from '../../lib/examSecurity';
import type { AdminRealExam, AdminRealExamSettings, AutosaveSettings } from '../../lib/types';

export function AdminSettings() {
  const queryClient = useQueryClient();
  const [activeTab, setActiveTab] = useState<'autosave' | 'security'>('autosave');

  // Global exam security policy (set once, applied to every examination)
  const [securitySettings, setSecuritySettings] = useState<AdminRealExamSettings>(() =>
    readExamSecuritySettings(),
  );
  const [applyResult, setApplyResult] = useState<ApplySecurityResult | null>(null);
  const [confirmApplyOpen, setConfirmApplyOpen] = useState(false);
  const [applyPreview, setApplyPreview] = useState<ApplySecurityPreview | null>(null);

  // Form State for Autosave & Recovery Settings
  const [formSettings, setFormSettings] = useState<AutosaveSettings>({
    ...DEFAULT_AUTOSAVE_SETTINGS,
  });
  const [isDirty, setIsDirty] = useState(false);
  const [saveSuccess, setSaveSuccess] = useState(false);
  const [validationError, setValidationError] = useState<string | null>(null);

  // Fetch persisted settings from backend (with automatic fallback to local storage)
  const settingsQuery = useQuery({
    queryKey: ['admin-autosave-settings'],
    queryFn: ({ signal }) => autosaveApi.getActive(undefined, signal),
    staleTime: 30_000,
  });

  // Sync form state when remote/cached data loads
  useEffect(() => {
    if (settingsQuery.data) {
      setFormSettings({
        ...DEFAULT_AUTOSAVE_SETTINGS,
        ...settingsQuery.data,
      });
      setIsDirty(false);
    }
  }, [settingsQuery.data]);

  // Mutation to save settings
  const saveMutation = useMutation({
    mutationFn: async (updated: Partial<AutosaveSettings>) => {
      return autosaveApi.save(updated);
    },
    onSuccess: (saved) => {
      queryClient.setQueryData(['admin-autosave-settings'], saved);
      setFormSettings(saved);
      setIsDirty(false);
      setSaveSuccess(true);
      const timer = setTimeout(() => setSaveSuccess(false), 4000);
      return () => clearTimeout(timer);
    },
  });

  // Update a setting field with validation
  const updateField = <K extends keyof AutosaveSettings>(key: K, value: AutosaveSettings[K]) => {
    setFormSettings((prev) => ({ ...prev, [key]: value }));
    setIsDirty(true);
    setSaveSuccess(false);
    setValidationError(null);
  };

  // Preset profiles
  const applyPreset = (presetName: 'default' | 'lab' | 'fast') => {
    if (presetName === 'default') {
      setFormSettings({
        ...DEFAULT_AUTOSAVE_SETTINGS,
      });
    } else if (presetName === 'lab') {
      setFormSettings((prev) => ({
        ...prev,
        active: true,
        time_based_enabled: true,
        time_interval_seconds: 60,
        answer_count_enabled: true,
        answer_count_threshold: 8,
        max_batch_size: 50,
        retry_initial_delay_ms: 8000,
        local_essay_debounce_seconds: 4,
        offline_recovery_enabled: true,
      }));
    } else if (presetName === 'fast') {
      setFormSettings((prev) => ({
        ...prev,
        active: true,
        time_based_enabled: true,
        time_interval_seconds: 15,
        answer_count_enabled: true,
        answer_count_threshold: 2,
        max_batch_size: 15,
        retry_initial_delay_ms: 3000,
        local_essay_debounce_seconds: 2,
        offline_recovery_enabled: true,
      }));
    }
    setIsDirty(true);
    setSaveSuccess(false);
    setValidationError(null);
  };

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    if (saveMutation.isPending) return;

    // Validation bounds check
    if (formSettings.time_interval_seconds < 5 || formSettings.time_interval_seconds > 3600) {
      setValidationError('Synchronization interval must be between 5 and 3600 seconds.');
      return;
    }
    if (formSettings.answer_count_threshold < 1 || formSettings.answer_count_threshold > 100) {
      setValidationError('Changed-answer trigger must be between 1 and 100 answers.');
      return;
    }
    if (formSettings.max_batch_size < 1 || formSettings.max_batch_size > 200) {
      setValidationError('Maximum answers per batch must be between 1 and 200 answers.');
      return;
    }
    const retrySec = Math.round(formSettings.retry_initial_delay_ms / 1000);
    if (retrySec < 1 || retrySec > 60) {
      setValidationError('Initial retry delay must be between 1 and 60 seconds.');
      return;
    }
    const debounceSec = formSettings.local_essay_debounce_seconds ?? 3;
    if (debounceSec < 1 || debounceSec > 30) {
      setValidationError('Local essay debounce must be between 1 and 30 seconds.');
      return;
    }

    setValidationError(null);
    saveMutation.mutate(formSettings);
  };

  const handleResetToDefaults = () => {
    setFormSettings({ ...DEFAULT_AUTOSAVE_SETTINGS });
    setIsDirty(true);
    setValidationError(null);
  };

  const updateSecurityField = <K extends keyof AdminRealExamSettings>(
    key: K,
    value: AdminRealExamSettings[K],
  ) => {
    const next = { ...securitySettings, [key]: value } as AdminRealExamSettings;
    setSecuritySettings(next);
    // The policy is kept on this console as it is edited; applying it to the
    // examinations is the separate, explicit action below.
    writeExamSecuritySettings(next);
    setApplyResult(null);
  };

  const resetSecurityDefaults = () => {
    const next = { ...DEFAULT_EXAM_SECURITY_SETTINGS };
    setSecuritySettings(next);
    writeExamSecuritySettings(next);
    setApplyResult(null);
  };

  // Clicking apply first counts what would change, then asks for confirmation.
  const previewApplyMutation = useMutation({
    mutationFn: () => {
      writeExamSecuritySettings(securitySettings);
      return previewExamSecurityApply();
    },
    onSuccess: (preview) => {
      if (preview.editable === 0) {
        setApplyPreview(null);
        setApplyResult({ applied: 0, skipped: preview.skipped, failed: [] });
        return;
      }
      setApplyPreview(preview);
      setApplyResult(null);
      setConfirmApplyOpen(true);
    },
  });

  const applySecurityMutation = useMutation({
    mutationFn: (exams: AdminRealExam[]) =>
      applyExamSecuritySettings(securitySettings, exams),
    onSuccess: (result) => {
      setConfirmApplyOpen(false);
      setApplyPreview(null);
      setApplyResult(result);
      queryClient.invalidateQueries({ queryKey: ['admin-exams'] });
    },
    onError: () => {
      setConfirmApplyOpen(false);
    },
  });

  return (
    <>
      <PageTitle
        eyebrow="SYSTEM CONFIGURATION"
        title="Settings & Governance"
        detail="Manage student answer autosave, IndexedDB recovery, synchronization policies, and examination security."
      />

      {/* Navigation Tabs */}
      <div className="dept-pills-nav" style={{ marginBottom: 24 }}>
        <button
          type="button"
          className={`dept-pill-btn ${activeTab === 'autosave' ? 'active' : ''}`}
          onClick={() => setActiveTab('autosave')}
          data-testid="tab-settings-autosave"
        >
          <Database size={15} />
          <span>Exam Autosave &amp; Recovery</span>
          <span className="dept-pill-badge">Primary</span>
        </button>

        <button
          type="button"
          className={`dept-pill-btn ${activeTab === 'security' ? 'active' : ''}`}
          onClick={() => setActiveTab('security')}
          data-testid="tab-settings-security"
        >
          <Shield size={15} />
          <span>Exam Security</span>
        </button>
      </div>

      {/* =========================================================================
          SECTION 1: EXAM AUTOSAVE & RECOVERY
          ========================================================================= */}
      {activeTab === 'autosave' && (
        <section className="admin-panel">
          <div className="admin-panel-header">
            <div>
              <h2>Autosave &amp; recovery</h2>
              <small className="text-muted">One configuration, used by every attempt.</small>
            </div>
            <Link href="/admin/exams" className="text-link">
              Browse all exams <ArrowRight size={14} />
            </Link>
          </div>
          <div className="admin-panel-body">
            {saveSuccess && (
              <div className="policy-result" role="status" data-testid="banner-save-success">
                <CheckCircle2 size={18} />
                <div>
                  <strong>Autosave settings saved.</strong>
                  <small>Attempts that are already open keep the settings they started with.</small>
                </div>
              </div>
            )}

            {validationError && (
              <div
                className="policy-result policy-result-warning"
                role="alert"
                data-testid="banner-validation-error"
              >
                <AlertCircle size={18} />
                <div>
                  <strong>Check these values.</strong>
                  <small>{validationError}</small>
                </div>
              </div>
            )}

            {settingsQuery.isError && (
              <ErrorBox
                error={settingsQuery.error}
                retryLabel="Reload from server"
                onRetry={() => void settingsQuery.refetch()}
              />
            )}

            <form onSubmit={handleSave}>
              <div className="policy-presets">
                <span className="policy-presets-label">Start from a preset</span>
                <div className="policy-buttons">
                  <button
                    type="button"
                    className="button button-secondary button-sm"
                    onClick={() => applyPreset('default')}
                    title="30s interval, 5 changed answers, 25 per batch"
                  >
                    Standard
                  </button>
                  <button
                    type="button"
                    className="button button-secondary button-sm"
                    onClick={() => applyPreset('lab')}
                    title="60s interval, 8 changed answers, 50 per batch"
                  >
                    Computer lab
                  </button>
                  <button
                    type="button"
                    className="button button-secondary button-sm"
                    onClick={() => applyPreset('fast')}
                    title="15s interval, 2 changed answers, 15 per batch"
                  >
                    Low latency
                  </button>
                </div>
              </div>

              <div className="policy-list">
                <label className="policy-row">
                  <span className="policy-copy">
                    <strong>Automatic answer synchronisation</strong>
                    <small>
                      Answers are sent to the server in batches while the student writes. Turned
                      off, they stay in the browser until the attempt is submitted.
                    </small>
                  </span>
                  <input
                    type="checkbox"
                    checked={formSettings.active && formSettings.time_based_enabled}
                    onChange={(e) => {
                      updateField('active', e.target.checked);
                      updateField('time_based_enabled', e.target.checked);
                    }}
                    data-testid="input-auto-sync"
                  />
                </label>

                <label className="policy-row">
                  <span className="policy-copy">
                    <strong>Sync early after a run of changes</strong>
                    <small>
                      A batch goes out as soon as this many answers change, without waiting for the
                      interval.
                    </small>
                  </span>
                  <input
                    type="checkbox"
                    checked={formSettings.answer_count_enabled}
                    onChange={(e) => updateField('answer_count_enabled', e.target.checked)}
                    data-testid="input-answer-count"
                  />
                </label>

                <label className="policy-row">
                  <span className="policy-copy">
                    <strong>Keep answers in this browser</strong>
                    <small>
                      Every answer is written to the student's local IndexedDB, so a crash, refresh
                      or power cut does not cost the attempt.
                    </small>
                  </span>
                  <input
                    type="checkbox"
                    checked={formSettings.offline_recovery_enabled !== false}
                    onChange={(e) => updateField('offline_recovery_enabled', e.target.checked)}
                    data-testid="input-offline-recovery"
                  />
                </label>
              </div>

              <div className="policy-fields">
                <div className="form-group">
                  <label htmlFor="setting-sync-interval">Sync interval</label>
                  <input
                    id="setting-sync-interval"
                    type="number"
                    min={5}
                    max={3600}
                    step={5}
                    value={formSettings.time_interval_seconds}
                    onChange={(e) =>
                      updateField('time_interval_seconds', Number(e.target.value) || 30)
                    }
                    data-testid="input-sync-interval"
                  />
                  <small className="field-hint">
                    Seconds between batch writes. 30s is a good default; raise it for labs with
                    hundreds of students.
                  </small>
                </div>

                <div className="form-group">
                  <label htmlFor="setting-answer-trigger">Changed-answer trigger</label>
                  <input
                    id="setting-answer-trigger"
                    type="number"
                    min={1}
                    max={100}
                    value={formSettings.answer_count_threshold}
                    onChange={(e) =>
                      updateField('answer_count_threshold', Number(e.target.value) || 5)
                    }
                    data-testid="input-answer-trigger"
                  />
                  <small className="field-hint">
                    Answers changed before an early batch is sent. Default 5.
                  </small>
                </div>

                <div className="form-group">
                  <label htmlFor="setting-max-batch">Answers per batch</label>
                  <input
                    id="setting-max-batch"
                    type="number"
                    min={1}
                    max={200}
                    step={5}
                    value={formSettings.max_batch_size}
                    onChange={(e) => updateField('max_batch_size', Number(e.target.value) || 25)}
                    data-testid="input-max-batch"
                  />
                  <small className="field-hint">
                    Most answers in one request. Larger queues are split into consecutive batches.
                  </small>
                </div>

                <div className="form-group">
                  <label htmlFor="setting-retry-delay">First retry delay</label>
                  <input
                    id="setting-retry-delay"
                    type="number"
                    min={1}
                    max={60}
                    value={Math.round(formSettings.retry_initial_delay_ms / 1000)}
                    onChange={(e) =>
                      updateField('retry_initial_delay_ms', (Number(e.target.value) || 5) * 1000)
                    }
                    data-testid="input-retry-delay"
                  />
                  <small className="field-hint">
                    Seconds before a failed batch is retried. Later retries back off exponentially
                    with jitter.
                  </small>
                </div>

                <div className="form-group">
                  <label htmlFor="setting-essay-debounce">Essay save delay</label>
                  <input
                    id="setting-essay-debounce"
                    type="number"
                    min={1}
                    max={30}
                    step={0.5}
                    value={formSettings.local_essay_debounce_seconds ?? 3}
                    onChange={(e) =>
                      updateField('local_essay_debounce_seconds', Number(e.target.value) || 3)
                    }
                    data-testid="input-essay-debounce"
                  />
                  <small className="field-hint">
                    Seconds after typing stops before an essay answer is committed locally.
                  </small>
                </div>
              </div>

              <div className="policy-actions">
                <div className="policy-note">
                  <Info size={15} />
                  <span>
                    {isDirty
                      ? 'Unsaved changes. Save to apply them to attempts that start from now on.'
                      : 'Saved and in use. Changes apply to attempts that start from now on.'}
                  </span>
                </div>

                <div className="policy-buttons">
                  <button
                    type="button"
                    className="button button-secondary"
                    onClick={handleResetToDefaults}
                  >
                    <RotateCcw size={14} /> Reset to defaults
                  </button>

                  <Button
                    variant="secondary"
                    onClick={() => {
                      if (settingsQuery.data) {
                        setFormSettings({
                          ...DEFAULT_AUTOSAVE_SETTINGS,
                          ...settingsQuery.data,
                        });
                        setIsDirty(false);
                        setValidationError(null);
                      }
                    }}
                    disabled={!isDirty || saveMutation.isPending}
                  >
                    Discard changes
                  </Button>

                  <Button
                    variant="primary"
                    type="submit"
                    disabled={saveMutation.isPending || !isDirty}
                    testId="button-save-autosave-settings"
                  >
                    <Save size={15} />
                    {saveMutation.isPending ? 'Saving…' : 'Save changes'}
                  </Button>
                </div>
              </div>
            </form>
          </div>
        </section>
      )}

      {/* =========================================================================
          SECTION 2: GLOBAL EXAM SECURITY POLICY
          ========================================================================= */}
      {activeTab === 'security' && (
        <section className="admin-panel">
          <div className="admin-panel-header">
            <div>
              <h2>Exam security policy</h2>
              <small className="text-muted">One policy, used by every examination.</small>
            </div>
            <Link href="/admin/exams" className="text-link">
              Browse all exams <ArrowRight size={14} />
            </Link>
          </div>
          <div className="admin-panel-body">
            {applyResult && (
              <div
                className={`policy-result ${applyResult.failed.length > 0 ? 'policy-result-warning' : ''}`}
                role="status"
                data-testid="banner-security-applied"
              >
                {applyResult.failed.length > 0 ? <AlertCircle size={18} /> : <CheckCircle2 size={18} />}
                <div>
                  <strong>
                    {applyResult.applied === 0
                      ? 'No exams were updated.'
                      : applyResult.applied === 1
                        ? 'Policy applied to 1 exam.'
                        : `Policy applied to ${applyResult.applied} exams.`}
                  </strong>
                  {applyResult.skipped > 0 && (
                    <small>
                      {applyResult.skipped === 1
                        ? '1 exam was skipped because it has already started.'
                        : `${applyResult.skipped} exams were skipped because they have already started.`}
                    </small>
                  )}
                  {applyResult.failed.length > 0 && (
                    <ul className="blocker-list">
                      {applyResult.failed.map((failure) => (
                        <li key={failure.examId}>
                          #{failure.examId} {failure.title}: {failure.message}
                        </li>
                      ))}
                    </ul>
                  )}
                </div>
              </div>
            )}

            <ErrorBox error={applySecurityMutation.error} testId="security-apply-error" />
            <ErrorBox error={previewApplyMutation.error} testId="security-preview-error" />

            <div className="policy-list">
              {SECURITY_FLAGS.map(({ key, label, hint }) => (
                <label key={key} className="policy-row">
                  <span className="policy-copy">
                    <strong>{label}</strong>
                    <small>{hint}</small>
                  </span>
                  <input
                    type="checkbox"
                    checked={Boolean(securitySettings[key])}
                    onChange={(e) => updateSecurityField(key, e.target.checked)}
                    data-testid={`checkbox-setting-${key}`}
                  />
                </label>
              ))}
            </div>

            {securitySettings.watermark_enabled && (
              <div className="form-group policy-watermark">
                <label htmlFor="setting-watermark">Watermark text</label>
                <input
                  id="setting-watermark"
                  type="text"
                  value={String(securitySettings.watermark_text ?? '')}
                  onChange={(e) => updateSecurityField('watermark_text', e.target.value)}
                  data-testid="input-setting-watermark"
                />
                <small className="field-hint">
                  Printed over the paper alongside the student's name.
                </small>
              </div>
            )}

            <div className="policy-fields">
              <div className="form-group">
                <label htmlFor="setting-policy">On network disconnect</label>
                <select
                  id="setting-policy"
                  className="select"
                  value={String(securitySettings.network_disconnect_policy ?? 'resume')}
                  onChange={(e) =>
                    updateSecurityField(
                      'network_disconnect_policy',
                      e.target.value as 'resume' | 'submit',
                    )
                  }
                >
                  <option value="resume">Resume the attempt</option>
                  <option value="submit">Submit the attempt</option>
                </select>
                <small className="field-hint">
                  Whether a dropped connection pauses the attempt or submits it.
                </small>
              </div>

              <div className="form-group">
                <label htmlFor="setting-visibility">Result visibility</label>
                <select
                  id="setting-visibility"
                  className="select"
                  value={String(securitySettings.result_visibility ?? 'score_only')}
                  onChange={(e) =>
                    updateSecurityField(
                      'result_visibility',
                      e.target.value as 'score_only' | 'full_review',
                    )
                  }
                >
                  <option value="score_only">Score only</option>
                  <option value="full_review">Full review</option>
                </select>
                <small className="field-hint">
                  What students see after they submit.
                </small>
              </div>
            </div>

            <div className="policy-actions">
              <div className="policy-note">
                <Info size={15} />
                <span>
                  Changes are saved on this console and new exams inherit them automatically.
                  Applying replaces the policy on every exam that has not started; started
                  exams keep their own.
                </span>
              </div>

              <div className="policy-buttons">
                <button
                  type="button"
                  className="button button-secondary"
                  onClick={resetSecurityDefaults}
                  disabled={applySecurityMutation.isPending || previewApplyMutation.isPending}
                >
                  <RotateCcw size={14} /> Reset to defaults
                </button>

                <Button
                  variant="primary"
                  onClick={() => previewApplyMutation.mutate()}
                  disabled={applySecurityMutation.isPending || previewApplyMutation.isPending}
                  testId="button-apply-security-settings"
                >
                  <Shield size={15} />
                  {previewApplyMutation.isPending
                    ? 'Checking exams…'
                    : applySecurityMutation.isPending
                      ? 'Applying…'
                      : 'Apply to all exams'}
                </Button>
              </div>
            </div>
          </div>

          <ConfirmDialog
            open={confirmApplyOpen}
            title="Apply this policy to all exams?"
            message={
              applyPreview ? (
                <>
                  <p>
                    The security policy will replace the settings on{' '}
                    <strong>
                      {applyPreview.editable} {applyPreview.editable === 1 ? 'exam' : 'exams'}
                    </strong>{' '}
                    that {applyPreview.editable === 1 ? 'has' : 'have'} not started yet.
                  </p>
                  {applyPreview.skipped > 0 && (
                    <p>
                      {applyPreview.skipped}{' '}
                      {applyPreview.skipped === 1 ? 'exam has' : 'exams have'} already started or
                      finished, so {applyPreview.skipped === 1 ? 'it keeps' : 'they keep'} the policy
                      already in use.
                    </p>
                  )}
                  <p>Attempts already in progress are not interrupted.</p>
                </>
              ) : null
            }
            confirmLabel={
              applyPreview
                ? `Apply to ${applyPreview.editable} ${applyPreview.editable === 1 ? 'exam' : 'exams'}`
                : 'Apply'
            }
            busy={applySecurityMutation.isPending}
            onConfirm={() => {
              if (applyPreview) applySecurityMutation.mutate(applyPreview.exams);
            }}
            onCancel={() => {
              setConfirmApplyOpen(false);
              setApplyPreview(null);
            }}
            testId="confirm-apply-security"
          />
        </section>
      )}
    </>
  );
}