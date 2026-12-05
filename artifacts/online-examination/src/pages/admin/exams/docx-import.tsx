import { useEffect, useMemo, useRef, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  AlertTriangle,
  Ban,
  Check,
  Download,
  FileText,
  FileUp,
  Loader2,
  Pencil,
  Plus,
  RotateCcw,
  Trash2,
  X,
} from 'lucide-react';
import {
  docxImportApi,
  type DocxDraftRow,
  type DocxImportRow,
  type DocxImportRunResult,
  type DocxQuestionDraft,
} from '../../../lib/endpoints';
import { ApiError } from '../../../lib/api';
import { ErrorBox, Status } from '../../../components/shell';
import { RouteUnavailable, isRouteMissing } from '../../../components/route-unavailable';
import { DIFFICULTY_OPTIONS, QUESTION_TYPE_LABEL, SUPPORTED_QUESTION_TYPES } from './logic';
import type { AdminRealExam } from '../../../lib/types';

const ACCEPT = '.docx';
const MAX_MB = 20;

function draftState(draft: DocxDraftRow): { label: string; tone: 'green' | 'amber' | 'purple' | 'red' | 'neutral' | 'blue' } {
  if (draft.status === 'imported') return { label: 'Imported', tone: 'blue' };
  if (draft.status === 'skipped') return { label: 'Skipped', tone: 'neutral' };
  if (draft.status === 'failed') return { label: 'Not imported', tone: 'red' };
  return draft.problems.length === 0
    ? { label: 'Valid', tone: 'green' }
    : { label: 'Needs review', tone: 'amber' };
}

function fmtSize(bytes?: number | null): string {
  const value = Number(bytes) || 0;
  if (value >= 1024 * 1024) return `${(value / (1024 * 1024)).toFixed(1)} MB`;
  if (value >= 1024) return `${Math.round(value / 1024)} KB`;
  return `${value} B`;
}

function fmtDate(value?: string | null): string {
  if (!value) return '—';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? '—' : date.toLocaleString();
}

interface EditState {
  payload: DocxQuestionDraft;
  columnA: string;
  columnB: string;
  pairs: string;
}

function editStateFrom(draft: DocxDraftRow): EditState {
  const matching = draft.payload.matching;
  return {
    payload: JSON.parse(JSON.stringify(draft.payload)) as DocxQuestionDraft,
    columnA: (matching?.column_a ?? []).join('\n'),
    columnB: (matching?.column_b ?? []).join('\n'),
    pairs: (matching?.pairs ?? []).map((pair) => `${pair.left} - ${pair.right}`).join('\n'),
  };
}

function matchingFromEdit(edit: EditState) {
  const columnA = edit.columnA.split('\n').map((line) => line.trim()).filter(Boolean);
  const columnB = edit.columnB.split('\n').map((line) => line.trim()).filter(Boolean);
  const pairs = edit.pairs
    .split('\n')
    .map((line) => line.trim())
    .map((line) => {
      const match = line.match(/^(\d{1,3})\s*[-–—:]\s*([A-Za-z])$/);
      return match ? { left: Number(match[1]), right: match[2].toUpperCase() } : null;
    })
    .filter((pair): pair is { left: number; right: string } => pair !== null);

  return { column_a: columnA, column_b: columnB, pairs };
}

/**
 * Upload a Word document, review what the extractor found, correct it, and
 * import the approved questions into this examination.
 *
 * The dialog never saves anything on its own: drafts live on the backend until
 * "Import" is pressed, which is also what the server enforces.
 */
export function DocxImportDialog({ exam, onClose }: { exam: AdminRealExam; onClose: () => void }) {
  const queryClient = useQueryClient();
  const fileInput = useRef<HTMLInputElement>(null);

  const [file, setFile] = useState<File | null>(null);
  const [importRow, setImportRow] = useState<DocxImportRow | null>(null);
  const [selected, setSelected] = useState<number[]>([]);
  const [edit, setEdit] = useState<{ id: number; state: EditState } | null>(null);
  const [busy, setBusy] = useState<string | null>(null);
  const [error, setError] = useState<Error | null>(null);
  /** Endpoint the server proved it does not implement (404/405/501). */
  const [missingEndpoint, setMissingEndpoint] = useState<{ method: string; endpoint: string } | null>(null);
  const [result, setResult] = useState<DocxImportRunResult | null>(null);

  const historyQuery = useQuery({
    queryKey: ['docx-import-history', exam.id],
    queryFn: ({ signal }) => docxImportApi.history(exam.id, signal),
    staleTime: 10_000,
  });

  useEffect(() => {
    if (!importRow) return;
    setSelected(
      (importRow.questions ?? [])
        .filter((draft) => draft.status === 'draft' && draft.can_import)
        .map((draft) => draft.id),
    );
  }, [importRow]);

  const drafts = importRow?.questions ?? [];
  const stats = importRow?.stats ?? {};
  const pending = drafts.filter((draft) => draft.status === 'draft');
  const approvedCount = drafts.filter((draft) => draft.status === 'draft' && draft.problems.length === 0).length;

  const totals = useMemo(
    () => ({
      detected: Number(stats.detected ?? drafts.length),
      valid: Number(stats.valid ?? 0),
      needsReview: Number(stats.needs_review ?? 0),
      missingAnswers: Number(stats.missing_answers ?? 0),
      duplicates: Number(stats.possible_duplicates ?? 0),
      points: Number(stats.total_points ?? 0),
      passages: Number(stats.passages ?? 0),
      images: Number(stats.images ?? 0),
      sections: Number(stats.sections ?? 0),
    }),
    [stats, drafts.length],
  );

  const run = async (
    label: string,
    task: () => Promise<void>,
    unavailable?: { method: string; endpoint: string },
  ) => {
    setBusy(label);
    setError(null);
    setMissingEndpoint(null);
    try {
      await task();
    } catch (caught) {
      // A missing route is not a bad document: name the endpoint instead of
      // showing the generic "could not read the document" style error.
      if (unavailable && isRouteMissing(caught)) {
        setMissingEndpoint(unavailable);
      } else {
        setError(caught instanceof Error ? caught : new Error('Something went wrong.'));
      }
    } finally {
      setBusy(null);
    }
  };

  const downloadTemplate = () =>
    run('template', async () => {
      const blob = await docxImportApi.template();
      const url = URL.createObjectURL(blob);
      const anchor = document.createElement('a');
      anchor.href = url;
      anchor.download = 'Ofijan-Question-Import-Template.docx';
      document.body.appendChild(anchor);
      anchor.click();
      anchor.remove();
      URL.revokeObjectURL(url);
    }, { method: 'GET', endpoint: '/v1/teacher/docx-imports/template' });

  const upload = () => {
    if (!file) return;
    void run('upload', async () => {
      let row: DocxImportRow;
      try {
        row = await docxImportApi.upload(exam.id, file);
      } catch (caught) {
        const duplicate =
          caught instanceof ApiError &&
          caught.status === 409 &&
          caught.errors?.code?.[0] === 'duplicate_upload';
        if (!duplicate) throw caught;

        const existing = caught.errors?.original_filename?.[0];
        if (
          !window.confirm(
            `This file was already uploaded${existing ? ` as "${existing}"` : ''}. Upload it again and review the extracted questions?`,
          )
        ) {
          return;
        }

        row = await docxImportApi.upload(exam.id, file, { force: true });
      }
      setImportRow(row);
      setResult(null);
      setEdit(null);
      if (row.status === 'failed') {
        setError(new Error(row.error || 'The document could not be read.'));
      }
      void historyQuery.refetch();
    }, { method: 'POST', endpoint: `/v1/teacher/real-exams/${exam.id}/docx-imports` });
  };

  const openImport = (id: number) =>
    run('open', async () => {
      const row = await docxImportApi.show(id);
      setImportRow(row);
      setResult(null);
      setEdit(null);
    }, { method: 'GET', endpoint: `/v1/teacher/docx-imports/${id}` });

  const saveDraft = () => {
    if (!importRow || !edit) return;
    const payload = edit.state.payload;
    const changes: Partial<DocxQuestionDraft> = {
      question_text: payload.question_text,
      question_type: payload.question_type,
      points: payload.points,
      difficulty: payload.difficulty ?? null,
      answer: payload.answer ?? null,
      explanation: payload.explanation ?? null,
      expected_answer: payload.expected_answer ?? null,
      options: payload.options,
      images: payload.images,
      section: payload.section ?? null,
      passage: payload.passage ?? null,
    };
    if (payload.question_type === 'matching') changes.matching = matchingFromEdit(edit.state);

    void run('save', async () => {
      const updated = await docxImportApi.updateDraft(importRow.id, edit.id, changes);
      setImportRow((current) =>
        current
          ? { ...current, questions: (current.questions ?? []).map((draft) => (draft.id === updated.id ? updated : draft)) }
          : current,
      );
      setSelected((current) => (updated.problems.length === 0 ? [...new Set([...current, updated.id])] : current.filter((id) => id !== updated.id)));
      setEdit(null);
    }, { method: 'PATCH', endpoint: `/v1/teacher/docx-imports/${importRow.id}/questions/${edit.id}` });
  };

  const toggleSkip = (draft: DocxDraftRow) => {
    if (!importRow) return;
    const importId = importRow.id;
    void run(`skip-${draft.id}`, async () => {
      const updated = await docxImportApi.setSkipped(importId, draft.id, draft.status !== 'skipped');
      setImportRow((current) =>
        current
          ? { ...current, questions: (current.questions ?? []).map((row) => (row.id === updated.id ? updated : row)) }
          : current,
      );
      setSelected((current) =>
        updated.status === 'draft' ? [...new Set([...current, updated.id])] : current.filter((id) => id !== updated.id),
      );
    }, {
      method: 'POST',
      endpoint: `/v1/teacher/docx-imports/${importId}/questions/${draft.id}/${draft.status !== 'skipped' ? 'skip' : 'restore'}`,
    });
  };

  const importSelected = () => {
    if (!importRow) return;
    void run('import', async () => {
      const response = await docxImportApi.run(importRow.id, { question_ids: selected });
      setResult(response);
      setImportRow(response.import);
      setEdit(null);
      queryClient.invalidateQueries({ queryKey: ['admin-exam-questions', exam.id] });
      queryClient.invalidateQueries({ queryKey: ['admin-exam-detail', exam.id] });
      queryClient.invalidateQueries({ queryKey: ['admin-exams'] });
      void historyQuery.refetch();
    }, { method: 'POST', endpoint: `/v1/teacher/docx-imports/${importRow.id}/import` });
  };

  const toggleSelected = (id: number) =>
    setSelected((current) => (current.includes(id) ? current.filter((value) => value !== id) : [...current, id]));

  const selectAllValid = () =>
    setSelected(drafts.filter((draft) => draft.status === 'draft' && draft.problems.length === 0).map((draft) => draft.id));

  return (
    <div className="dialog-scrim" role="presentation">
      <div
        className="dialog dialog-xwide"
        role="dialog"
        aria-modal="true"
        aria-label="Import questions from Word"
        data-testid="dialog-docx-import"
      >
        <div className="dialog-head">
          <div>
            <h3>Import questions from Word</h3>
            <p className="text-muted docx-dialog-sub">
              Extracted questions are drafts — nothing is added to this examination until you import them.
            </p>
          </div>
          <button type="button" className="icon-button" onClick={onClose} aria-label="Close">
            <X size={16} />
          </button>
        </div>

        <div className="dialog-body">
          <div className="docx-dropzone-row">
            <div className="docx-dropzone">
              <FileUp size={20} />
              <div>
                <strong>{file ? file.name : 'Choose a .docx document'}</strong>
                <small className="text-muted">
                  {file
                    ? `${fmtSize(file.size)} selected`
                    : `Word documents only · up to ${MAX_MB} MB · one document per upload`}
                </small>
              </div>
              <input
                ref={fileInput}
                type="file"
                accept={ACCEPT}
                className="docx-file-input"
                onChange={(event) => {
                  setFile(event.target.files?.[0] ?? null);
                  setError(null);
                  setResult(null);
                }}
                data-testid="input-docx-file"
              />
              <button
                type="button"
                className="button button-secondary button-sm"
                onClick={() => fileInput.current?.click()}
                disabled={Boolean(busy)}
              >
                Browse
              </button>
            </div>
            <div className="docx-dropzone-actions">
              <button
                type="button"
                className="button button-secondary button-sm"
                onClick={() => void downloadTemplate()}
                disabled={Boolean(busy)}
                data-testid="button-download-template"
              >
                <Download size={14} /> {busy === 'template' ? 'Preparing…' : 'Download template'}
              </button>
              <button
                type="button"
                className="button button-primary button-sm"
                onClick={upload}
                disabled={!file || Boolean(busy)}
                data-testid="button-extract-docx"
              >
                {busy === 'upload' ? <Loader2 size={14} className="spin" /> : <FileText size={14} />}
                {busy === 'upload' ? 'Reading document…' : 'Extract questions'}
              </button>
            </div>
          </div>

          {missingEndpoint && (
            <RouteUnavailable method={missingEndpoint.method} endpoint={missingEndpoint.endpoint} />
          )}

          <ErrorBox error={error} testId="docx-import-error" />

          {!importRow && (
            <div className="docx-history">
              <h4>Recent uploads</h4>
              {historyQuery.isLoading ? (
                <p className="text-muted">Loading upload history…</p>
              ) : !missingEndpoint && historyQuery.isError && isRouteMissing(historyQuery.error) ? (
                <RouteUnavailable
                  method="GET"
                  endpoint={`/v1/teacher/real-exams/${exam.id}/docx-imports`}
                />
              ) : (historyQuery.data ?? []).length === 0 ? (
                <p className="text-muted">
                  No Word document has been imported into this examination yet. Download the template to
                  get the exact question format.
                </p>
              ) : (
                <ul className="docx-history-list">
                  {(historyQuery.data ?? []).map((row) => (
                    <li key={row.id}>
                      <div>
                        <strong>{row.original_filename}</strong>
                        <small className="text-muted">
                          {fmtDate(row.created_at)} · {fmtSize(row.size)} · {row.status}
                        </small>
                      </div>
                      <button
                        type="button"
                        className="button button-quiet button-sm"
                        onClick={() => void openImport(row.id)}
                        disabled={Boolean(busy)}
                      >
                        Open
                      </button>
                    </li>
                  ))}
                </ul>
              )}
            </div>
          )}

          {importRow && (
            <>
              <div className="docx-summary">
                <SummaryTile label="Detected" value={totals.detected} />
                <SummaryTile label="Valid" value={totals.valid} tone="green" />
                <SummaryTile label="Needs review" value={totals.needsReview} tone="amber" />
                <SummaryTile label="Missing answers" value={totals.missingAnswers} tone={totals.missingAnswers ? 'red' : undefined} />
                <SummaryTile label="Duplicates" value={totals.duplicates} tone={totals.duplicates ? 'red' : undefined} />
                <SummaryTile label="Total marks" value={totals.points} />
                <SummaryTile label="Passages" value={totals.passages} />
                <SummaryTile label="Images" value={totals.images} />
                <SummaryTile label="Sections" value={totals.sections} />
              </div>

              <div className="docx-source-line">
                <span>
                  <FileText size={14} /> {importRow.original_filename}
                </span>
                <span className="text-muted">
                  {fmtSize(importRow.size)} · extracted {fmtDate(importRow.created_at)}
                </span>
                {importRow.status === 'partial' || importRow.status === 'imported' ? (
                  <Status tone="blue">{importRow.status === 'partial' ? 'Partly imported' : 'Imported'}</Status>
                ) : null}
              </div>

              {importRow.error && <div className="docx-callout docx-callout-red">{importRow.error}</div>}
              {importRow.repeat_upload && (
                <div className="docx-callout docx-callout-amber">
                  <strong>Repeat upload</strong>
                  <p>
                    This document was uploaded before. Questions that already exist in this examination are
                    marked as duplicates and are not selected for import.
                  </p>
                </div>
              )}
              {importRow.warnings.length > 0 && (
                <div className="docx-callout docx-callout-amber">
                  <strong>Document notes</strong>
                  <ul>
                    {importRow.warnings.slice(0, 8).map((warning) => (
                      <li key={warning}>{warning}</li>
                    ))}
                  </ul>
                </div>
              )}

              <div className="docx-toolbar">
                <span className="text-muted">
                  {drafts.length} question{drafts.length === 1 ? '' : 's'} · {approvedCount} ready ·{' '}
                  {selected.length} selected
                </span>
                <div className="button-group">
                  <button type="button" className="button button-quiet button-sm" onClick={() => setSelected([])}>
                    Clear
                  </button>
                  <button type="button" className="button button-quiet button-sm" onClick={selectAllValid}>
                    Select all valid
                  </button>
                  <button
                    type="button"
                    className="button button-primary button-sm"
                    onClick={importSelected}
                    disabled={selected.length === 0 || Boolean(busy)}
                    data-testid="button-import-docx"
                  >
                    {busy === 'import' ? <Loader2 size={14} className="spin" /> : <Check size={14} />}
                    {busy === 'import' ? 'Importing…' : `Import ${selected.length} selected`}
                  </button>
                </div>
              </div>

              {result && (
                <div className="docx-callout docx-callout-green" data-testid="docx-import-result">
                  <strong>
                    {result.summary.imported} of {result.summary.detected} question
                    {result.summary.detected === 1 ? '' : 's'} imported
                  </strong>
                  <ul>
                    {result.summary.skipped > 0 && <li>{result.summary.skipped} skipped (already present or set aside).</li>}
                    {result.summary.failed > 0 && <li>{result.summary.failed} still need corrections.</li>}
                    {result.summary.remaining > 0 && (
                      <li>{result.summary.remaining} question{result.summary.remaining === 1 ? '' : 's'} left in review.</li>
                    )}
                    {result.import.imported_at && <li>Imported {fmtDate(result.import.imported_at)}.</li>}
                  </ul>
                </div>
              )}

              {pending.length === 0 && drafts.length > 0 && !result && (
                <p className="text-muted">Every draft from this document has been handled.</p>
              )}

              <div className="docx-review-list">
                {drafts.map((draft) => (
                  <DraftCard
                    key={draft.id}
                    draft={draft}
                    selected={selected.includes(draft.id)}
                    busy={Boolean(busy)}
                    editing={edit?.id === draft.id ? edit.state : null}
                    onToggleSelected={() => toggleSelected(draft.id)}
                    onStartEdit={() => setEdit({ id: draft.id, state: editStateFrom(draft) })}
                    onCancelEdit={() => setEdit(null)}
                    onChangeEdit={(state) => setEdit({ id: draft.id, state })}
                    onSave={saveDraft}
                    onToggleSkip={() => void toggleSkip(draft)}
                  />
                ))}
              </div>
            </>
          )}
        </div>

        <div className="dialog-actions">
          <span className="text-muted docx-actions-note">
            Review every flagged question — imported questions appear on the Questions tab immediately.
          </span>
          <button type="button" className="button button-secondary" onClick={onClose}>
            Close
          </button>
        </div>
      </div>
    </div>
  );
}

function SummaryTile({
  label,
  value,
  tone,
}: {
  label: string;
  value: number;
  tone?: 'green' | 'amber' | 'red';
}) {
  return (
    <div className={`docx-tile${tone ? ` docx-tile-${tone}` : ''}`}>
      <strong>{Number.isFinite(value) ? value : 0}</strong>
      <small>{label}</small>
    </div>
  );
}

function DraftCard({
  draft,
  selected,
  busy,
  editing,
  onToggleSelected,
  onStartEdit,
  onCancelEdit,
  onChangeEdit,
  onSave,
  onToggleSkip,
}: {
  draft: DocxDraftRow;
  selected: boolean;
  busy: boolean;
  editing: EditState | null;
  onToggleSelected: () => void;
  onStartEdit: () => void;
  onCancelEdit: () => void;
  onChangeEdit: (state: EditState) => void;
  onSave: () => void;
  onToggleSkip: () => void;
}) {
  const state = draftState(draft);
  const payload = draft.payload;
  const imported = draft.status === 'imported';
  const skipped = draft.status === 'skipped';
  const typeLabel = QUESTION_TYPE_LABEL[payload.question_type] ?? payload.question_type;

  return (
    <article
      className={`docx-card${selected ? ' docx-card-selected' : ''}${skipped || imported ? ' docx-card-muted' : ''}`}
      data-testid={`docx-draft-${draft.position}`}
    >
      <header className="docx-card-head">
        <label className="docx-card-select">
          <input
            type="checkbox"
            checked={selected}
            disabled={busy || imported || skipped}
            onChange={onToggleSelected}
            aria-label={`Select question ${draft.position}`}
          />
          <span className="docx-card-number">{draft.position}</span>
        </label>
        <div className="docx-card-titles">
          <div className="docx-card-badges">
            <Status tone={state.tone}>{state.label}</Status>
            <span className="docx-type-badge">{typeLabel}</span>
            <span className="docx-meta-chip">{payload.points} pt{payload.points === 1 ? '' : 's'}</span>
            {payload.difficulty && <span className="docx-meta-chip">{payload.difficulty}</span>}
            {payload.section?.title && <span className="docx-meta-chip">{payload.section.title}</span>}
          </div>
          {!editing && <p className="docx-card-text">{payload.question_text || '(no question text)'}</p>}
        </div>
        <div className="docx-card-actions">
          {!imported && (
            <button
              type="button"
              className="icon-button"
              onClick={editing ? onCancelEdit : onStartEdit}
              aria-label={editing ? 'Cancel editing' : 'Edit question'}
              disabled={busy}
            >
              {editing ? <X size={15} /> : <Pencil size={15} />}
            </button>
          )}
          {!imported && (
            <button
              type="button"
              className="icon-button"
              onClick={onToggleSkip}
              aria-label={skipped ? 'Restore question' : 'Skip question'}
              disabled={busy}
            >
              {skipped ? <RotateCcw size={15} /> : <Ban size={15} />}
            </button>
          )}
        </div>
      </header>

      {draft.problems.length > 0 && !editing && (
        <ul className="docx-problems">
          {draft.problems.map((problem) => (
            <li key={`${problem.code}-${problem.message}`}>
              <AlertTriangle size={13} /> {problem.message}
            </li>
          ))}
        </ul>
      )}

      {draft.error && <p className="docx-callout docx-callout-red">{draft.error}</p>}

      {payload.passage && !editing && (
        <div className="docx-passage">
          {payload.passage.title && <strong>{payload.passage.title}</strong>}
          <small className="text-muted">Shared reading passage</small>
          <p>{payload.passage.content}</p>
        </div>
      )}

      {payload.images.length > 0 && !editing && (
        <div className="docx-images">
          {payload.images.map((image, index) => (
            <figure key={`${image.source ?? 'image'}-${index}`}>
              {image.preview_url ? (
                <img src={image.preview_url} alt={image.alt ?? `Question ${draft.position} image ${index + 1}`} />
              ) : (
                <div className="docx-image-missing">
                  <AlertTriangle size={14} /> Missing image
                </div>
              )}
              {image.caption && <figcaption>{image.caption}</figcaption>}
            </figure>
          ))}
        </div>
      )}

      {!editing && payload.options.length > 0 && (
        <ul className="docx-options">
          {payload.options.map((option) => (
            <li key={`${option.label}-${option.text}`} className={option.is_correct ? 'docx-option-correct' : undefined}>
              <span className="docx-option-label">{option.label}</span>
              <span>{option.text}</span>
              {option.is_correct && <Check size={14} />}
            </li>
          ))}
        </ul>
      )}

      {!editing && payload.question_type === 'matching' && payload.matching && (
        <div className="docx-matching">
          <div>
            <strong>Column A</strong>
            <ol>
              {payload.matching.column_a.map((item) => (
                <li key={item}>{item}</li>
              ))}
            </ol>
          </div>
          <div>
            <strong>Column B</strong>
            <ol type="A">
              {payload.matching.column_b.map((item) => (
                <li key={item}>{item}</li>
              ))}
            </ol>
          </div>
          <div>
            <strong>Matches</strong>
            <p>{payload.matching.pairs.map((pair) => `${pair.left} – ${pair.right}`).join(', ')}</p>
          </div>
        </div>
      )}

      {!editing && (payload.answer || payload.expected_answer) && (
        <p className="docx-answer">
          <strong>Answer:</strong> {payload.answer || payload.expected_answer}
        </p>
      )}
      {!editing && payload.explanation && (
        <p className="docx-explanation text-muted">
          <strong>Explanation:</strong> {payload.explanation}
        </p>
      )}

      {editing && (
        <div className="docx-editor">
          <label className="docx-field">
            <span>Question text</span>
            <textarea
              rows={3}
              value={editing.payload.question_text}
              onChange={(event) =>
                onChangeEdit({ ...editing, payload: { ...editing.payload, question_text: event.target.value } })
              }
            />
          </label>

          <div className="docx-editor-row">
            <label className="docx-field">
              <span>Type</span>
              <select
                value={editing.payload.question_type}
                onChange={(event) =>
                  onChangeEdit({ ...editing, payload: { ...editing.payload, question_type: event.target.value } })
                }
              >
                {SUPPORTED_QUESTION_TYPES.map((type) => (
                  <option key={type.value} value={type.value}>
                    {type.label}
                  </option>
                ))}
              </select>
            </label>
            <label className="docx-field">
              <span>Points</span>
              <input
                type="number"
                min={1}
                value={editing.payload.points}
                onChange={(event) =>
                  onChangeEdit({
                    ...editing,
                    payload: { ...editing.payload, points: Math.max(1, Number(event.target.value) || 1) },
                  })
                }
              />
            </label>
            <label className="docx-field">
              <span>Difficulty</span>
              <select
                value={editing.payload.difficulty ?? ''}
                onChange={(event) =>
                  onChangeEdit({
                    ...editing,
                    payload: { ...editing.payload, difficulty: event.target.value || null },
                  })
                }
              >
                <option value="">Not set</option>
                {DIFFICULTY_OPTIONS.map((option) => (
                  <option key={option.value} value={option.value}>
                    {option.label}
                  </option>
                ))}
              </select>
            </label>
            <label className="docx-field">
              <span>Section</span>
              <input
                value={editing.payload.section?.title ?? ''}
                placeholder="No section"
                onChange={(event) =>
                  onChangeEdit({
                    ...editing,
                    payload: {
                      ...editing.payload,
                      section: event.target.value.trim() ? { title: event.target.value } : null,
                    },
                  })
                }
              />
            </label>
          </div>

          {(editing.payload.question_type === 'multiple_choice' || editing.payload.question_type === 'true_false') && (
            <div className="docx-editor-options">
              <span className="docx-field-label">Answer options — mark exactly one correct</span>
              {editing.payload.options.map((option, index) => (
                <div className="docx-option-row" key={index}>
                  <span className="docx-option-label">{option.label}</span>
                  <input
                    value={option.text}
                    onChange={(event) => {
                      const options = [...editing.payload.options];
                      options[index] = { ...option, text: event.target.value };
                      onChangeEdit({ ...editing, payload: { ...editing.payload, options } });
                    }}
                  />
                  <label className="docx-option-radio">
                    <input
                      type="radio"
                      name={`correct-${draft.id}`}
                      checked={option.is_correct}
                      onChange={() => {
                        const options = editing.payload.options.map((row, rowIndex) => ({
                          ...row,
                          is_correct: rowIndex === index,
                        }));
                        onChangeEdit({ ...editing, payload: { ...editing.payload, options } });
                      }}
                    />
                    Correct
                  </label>
                  <button
                    type="button"
                    className="icon-button"
                    aria-label="Remove option"
                    onClick={() => {
                      const options = editing.payload.options
                        .filter((_, rowIndex) => rowIndex !== index)
                        .map((row, rowIndex) => ({ ...row, label: String.fromCharCode(65 + rowIndex) }));
                      onChangeEdit({ ...editing, payload: { ...editing.payload, options } });
                    }}
                  >
                    <Trash2 size={14} />
                  </button>
                </div>
              ))}
              <button
                type="button"
                className="button button-quiet button-sm"
                onClick={() => {
                  const index = editing.payload.options.length;
                  const options = [
                    ...editing.payload.options,
                    { label: String.fromCharCode(65 + index), text: '', is_correct: editing.payload.options.length === 0 },
                  ];
                  onChangeEdit({ ...editing, payload: { ...editing.payload, options } });
                }}
              >
                <Plus size={14} /> Add option
              </button>
            </div>
          )}

          {editing.payload.question_type === 'true_false' && (
            <label className="docx-field">
              <span>Correct answer</span>
              <select
                value={editing.payload.answer ?? ''}
                onChange={(event) =>
                  onChangeEdit({ ...editing, payload: { ...editing.payload, answer: event.target.value } })
                }
              >
                <option value="">Not set</option>
                <option value="True">True</option>
                <option value="False">False</option>
              </select>
            </label>
          )}

          {editing.payload.question_type === 'blank' && (
            <label className="docx-field">
              <span>Expected answer</span>
              <input
                value={editing.payload.answer ?? ''}
                onChange={(event) =>
                  onChangeEdit({ ...editing, payload: { ...editing.payload, answer: event.target.value } })
                }
              />
            </label>
          )}

          {editing.payload.question_type === 'matching' && (
            <div className="docx-editor-row docx-matching-editor">
              <label className="docx-field">
                <span>Column A (one per line)</span>
                <textarea
                  rows={4}
                  value={editing.columnA}
                  onChange={(event) => onChangeEdit({ ...editing, columnA: event.target.value })}
                />
              </label>
              <label className="docx-field">
                <span>Column B (one per line)</span>
                <textarea
                  rows={4}
                  value={editing.columnB}
                  onChange={(event) => onChangeEdit({ ...editing, columnB: event.target.value })}
                />
              </label>
              <label className="docx-field">
                <span>Matches (1 - A)</span>
                <textarea
                  rows={4}
                  value={editing.pairs}
                  onChange={(event) => onChangeEdit({ ...editing, pairs: event.target.value })}
                />
              </label>
            </div>
          )}

          {editing.payload.question_type === 'essay' && (
            <label className="docx-field">
              <span>Marking guidance / expected answer</span>
              <textarea
                rows={3}
                value={editing.payload.expected_answer ?? ''}
                onChange={(event) =>
                  onChangeEdit({
                    ...editing,
                    payload: { ...editing.payload, expected_answer: event.target.value || null },
                  })
                }
              />
            </label>
          )}

          {editing.payload.passage && (
            <div className="docx-editor-row docx-passage-editor">
              <label className="docx-field">
                <span>Passage title</span>
                <input
                  value={editing.payload.passage.title ?? ''}
                  onChange={(event) =>
                    onChangeEdit({
                      ...editing,
                      payload: {
                        ...editing.payload,
                        passage: { ...editing.payload.passage!, title: event.target.value || null },
                      },
                    })
                  }
                />
              </label>
              <label className="docx-field">
                <span>Passage content (shared by every question that uses it)</span>
                <textarea
                  rows={5}
                  value={editing.payload.passage.content}
                  onChange={(event) =>
                    onChangeEdit({
                      ...editing,
                      payload: {
                        ...editing.payload,
                        passage: { ...editing.payload.passage!, content: event.target.value },
                      },
                    })
                  }
                />
              </label>
            </div>
          )}

          <label className="docx-field">
            <span>Explanation</span>
            <textarea
              rows={2}
              value={editing.payload.explanation ?? ''}
              onChange={(event) =>
                onChangeEdit({
                  ...editing,
                  payload: { ...editing.payload, explanation: event.target.value || null },
                })
              }
            />
          </label>

          {editing.payload.images.length > 0 && (
            <div className="docx-editor-images">
              <span className="docx-field-label">Images</span>
              {editing.payload.images.map((image, index) => (
                <div className="docx-editor-image" key={`${image.source ?? 'img'}-${index}`}>
                  {image.preview_url ? (
                    <img src={image.preview_url} alt={image.alt ?? `Image ${index + 1}`} />
                  ) : (
                    <span className="docx-image-missing">Missing</span>
                  )}
                  <button
                    type="button"
                    className="button button-quiet button-sm"
                    onClick={() =>
                      onChangeEdit({
                        ...editing,
                        payload: {
                          ...editing.payload,
                          images: editing.payload.images.filter((_, rowIndex) => rowIndex !== index),
                        },
                      })
                    }
                  >
                    <Trash2 size={13} /> Remove
                  </button>
                </div>
              ))}
            </div>
          )}

          <div className="docx-editor-actions">
            <button type="button" className="button button-secondary button-sm" onClick={onCancelEdit}>
              Cancel
            </button>
            <button
              type="button"
              className="button button-primary button-sm"
              onClick={onSave}
              disabled={busy}
              data-testid={`button-save-draft-${draft.position}`}
            >
              <Check size={14} /> Save changes
            </button>
          </div>
        </div>
      )}
    </article>
  );
}

