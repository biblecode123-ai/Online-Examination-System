import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertCircle, CheckCircle2, Download, FileText } from 'lucide-react';
import { downloadBlob, teachingInvigilationApi } from '../../lib/invigilator';
import { ApiError } from '../../lib/api';

const dateTime = (value?: string | null) => {
  if (!value) return '—';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? '—' : date.toLocaleString();
};

const REPORT_STATUSES = [
  'pending_submission',
  'submitted',
  'under_review',
  'clarification_requested',
  'acknowledged',
];

export function TeacherSupervisionReports() {
  const queryClient = useQueryClient();
  const [examId, setExamId] = useState<number | null>(null);
  const [status, setStatus] = useState('');
  const [openId, setOpenId] = useState<number | null>(null);
  const [comment, setComment] = useState('');
  const [message, setMessage] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

  const examsQuery = useQuery({ queryKey: ['teaching-invigilation-exams'], queryFn: () => teachingInvigilationApi.exams() });
  const reportsQuery = useQuery({
    queryKey: ['teaching-reports', examId, status],
    queryFn: () =>
      teachingInvigilationApi.reports({
        exam_id: examId ?? undefined,
        status: status || undefined,
      }),
  });

  const detailQuery = useQuery({
    queryKey: ['teaching-report', openId],
    queryFn: () => teachingInvigilationApi.report(openId as number),
    enabled: Boolean(openId),
  });

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: ['teaching-reports'] });
    queryClient.invalidateQueries({ queryKey: ['teaching-report', openId] });
  };

  const acknowledgeMutation = useMutation({
    mutationFn: (id: number) => teachingInvigilationApi.acknowledge(id, comment || undefined),
    onSuccess: () => {
      setMessage({ type: 'success', text: 'Report acknowledged.' });
      refresh();
    },
    onError: (error: unknown) => {
      setMessage({ type: 'error', text: error instanceof ApiError ? error.message : 'Could not acknowledge the report.' });
    },
  });

  const clarificationMutation = useMutation({
    mutationFn: (id: number) => teachingInvigilationApi.requestClarification(id, comment),
    onSuccess: () => {
      setMessage({ type: 'success', text: 'Clarification requested. The invigilator was notified.' });
      refresh();
    },
    onError: (error: unknown) => {
      setMessage({ type: 'error', text: error instanceof ApiError ? error.message : 'Could not request clarification.' });
    },
  });

  const reviewMutation = useMutation({
    mutationFn: (id: number) => teachingInvigilationApi.reviewReport(id, comment),
    onSuccess: () => {
      setMessage({ type: 'success', text: 'Review comment saved. The report stays as submitted.' });
      refresh();
    },
    onError: (error: unknown) => {
      setMessage({ type: 'error', text: error instanceof ApiError ? error.message : 'Could not save the review comment.' });
    },
  });

  const pdfMutation = useMutation({
    mutationFn: (id: number) => teachingInvigilationApi.reportPdf(id),
    onSuccess: (blob) => downloadBlob(blob, 'supervision-report.pdf'),
    onError: (error: unknown) => {
      setMessage({ type: 'error', text: error instanceof ApiError ? error.message : 'Could not download the report.' });
    },
  });

  const rows = reportsQuery.data?.items ?? [];
  const detail = detailQuery.data;

  return (
    <div className="page">
      <div className="page-header">
        <h1>Invigilator reports</h1>
        <p>Supervision reports for your examinations. You can review and acknowledge them, but not change them.</p>
      </div>

      {message && (
        <div className={`notice-banner ${message.type === 'error' ? 'notice-danger' : 'notice-success'}`} style={{ marginBottom: '1.25rem' }}>
          {message.type === 'error' ? <AlertCircle size={18} /> : <CheckCircle2 size={18} />}
          <span>{message.text}</span>
        </div>
      )}

      <div className="card" style={{ marginBottom: '1.5rem' }}>
        <div className="card-body">
          <div className="form-row" style={{ display: 'flex', gap: '0.75rem', flexWrap: 'wrap' }}>
            <div className="form-group" style={{ flex: 2, minWidth: '200px' }}>
              <label htmlFor="reports-exam">Examination</label>
              <select
                id="reports-exam"
                className="select"
                value={examId ?? ''}
                onChange={(event) => setExamId(event.target.value ? Number(event.target.value) : null)}
              >
                <option value="">All my examinations</option>
                {(examsQuery.data?.items ?? []).map((exam) => (
                  <option key={exam.id} value={exam.id}>
                    {exam.exam_title}
                  </option>
                ))}
              </select>
            </div>
            <div className="form-group" style={{ flex: 1, minWidth: '160px' }}>
              <label htmlFor="reports-status">Report status</label>
              <select id="reports-status" className="select" value={status} onChange={(event) => setStatus(event.target.value)}>
                <option value="">All statuses</option>
                {REPORT_STATUSES.map((value) => (
                  <option key={value} value={value}>
                    {value.replace(/_/g, ' ')}
                  </option>
                ))}
              </select>
            </div>
          </div>
        </div>
      </div>

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(380px, 1fr))', gap: '1.5rem' }}>
        <div className="card">
          <div className="card-header">
            <h2>Reports</h2>
            <small>{rows.length} shown</small>
          </div>
          <div className="card-body">
            {reportsQuery.isLoading ? (
              <div className="loading-block">Loading reports…</div>
            ) : rows.length === 0 ? (
              <div className="empty-state">
                <strong>No reports</strong>
                <p>Reports appear after your invigilators submit them.</p>
              </div>
            ) : (
              <div style={{ overflowX: 'auto' }}>
                <table className="admin-table">
                  <thead>
                    <tr>
                      <th>Examination</th>
                      <th>Invigilator</th>
                      <th>Status</th>
                      <th>Attendance</th>
                      <th>Incidents</th>
                      <th></th>
                    </tr>
                  </thead>
                  <tbody>
                    {rows.map((row) => (
                      <tr key={`${row.assignment_id}`}>
                        <td>
                          <strong>{row.exam_title}</strong>
                          <br />
                          <small>{row.assignment_status}</small>
                        </td>
                        <td>{row.invigilator?.name ?? '—'}</td>
                        <td>{row.report_status.replace(/_/g, ' ')}</td>
                        <td>
                          {row.attendance
                            ? `${row.attendance.present} present / ${row.attendance.total_registered}`
                            : '—'}
                        </td>
                        <td>{row.incidents_count}</td>
                        <td>
                          {row.report_id ? (
                            <button
                              type="button"
                              className="button button-secondary button-sm"
                              onClick={() => setOpenId(row.report_id as number)}
                            >
                              <FileText size={14} /> Open
                            </button>
                          ) : (
                            <small>Pending</small>
                          )}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        </div>

        <div className="card">
          <div className="card-header">
            <h2>Report detail</h2>
            {detail && <small>{detail.status.replace(/_/g, ' ')}</small>}
          </div>
          <div className="card-body">
            {!openId ? (
              <div className="empty-state">
                <strong>Select a report</strong>
                <p>Open a submitted report to review it.</p>
              </div>
            ) : detailQuery.isLoading || !detail ? (
              <div className="loading-block">Loading report…</div>
            ) : (
              <div>
                <p>
                  <strong>Examination:</strong> {detail.exam_title}
                </p>
                <p>
                  <strong>Invigilator:</strong> {detail.invigilator?.name ?? '—'}
                </p>
                <p>
                  <strong>Submitted:</strong> {dateTime(detail.submitted_at)}
                </p>
                <p>
                  <strong>Attendance:</strong> registered {detail.attendance.total_registered}, present{' '}
                  {detail.attendance.present}, absent {detail.attendance.absent}, late {detail.attendance.late},
                  excused {detail.attendance.excused}, left early {detail.attendance.left_early}
                </p>
                <p>
                  <strong>Conducted successfully:</strong>{' '}
                  {detail.supervision.conducted_successfully ? 'Yes' : 'No'}
                </p>
                {detail.supervision.interruptions_note && (
                  <p>
                    <strong>Interruptions:</strong> {detail.supervision.interruptions_note}
                  </p>
                )}
                {detail.supervision.technical_issues && (
                  <p>
                    <strong>Technical issues:</strong> {detail.supervision.technical_issues}
                  </p>
                )}
                {detail.general_observations && (
                  <p>
                    <strong>Observations:</strong> {detail.general_observations}
                  </p>
                )}
                {detail.incidents && detail.incidents.length > 0 && (
                  <div>
                    <strong>Incident references</strong>
                    <ul>
                      {detail.incidents.map((incident) => (
                        <li key={incident.id}>
                          {incident.reference} · {incident.incident_type_label} · {incident.status.replace(/_/g, ' ')}
                        </li>
                      ))}
                    </ul>
                  </div>
                )}
                {detail.clarification_request && (
                  <div className="notice-banner notice-warning" style={{ marginBottom: '0.75rem' }}>
                    <AlertCircle size={18} />
                    <span>Clarification requested: {detail.clarification_request}</span>
                  </div>
                )}

                <div className="form-group">
                  <label htmlFor="report-comment">Review comment</label>
                  <textarea
                    id="report-comment"
                    className="input"
                    rows={3}
                    value={comment}
                    onChange={(event) => setComment(event.target.value)}
                  />
                </div>
                <div className="form-actions" style={{ display: 'flex', gap: '0.4rem', flexWrap: 'wrap' }}>
                  <button
                    type="button"
                    className="button button-secondary button-sm"
                    disabled={!comment}
                    onClick={() => reviewMutation.mutate(detail.id)}
                  >
                    Save review comment
                  </button>
                  <button
                    type="button"
                    className="button button-secondary button-sm"
                    disabled={!comment}
                    onClick={() => clarificationMutation.mutate(detail.id)}
                  >
                    Request clarification
                  </button>
                  <button
                    type="button"
                    className="button button-primary button-sm"
                    disabled={detail.status === 'acknowledged'}
                    onClick={() => acknowledgeMutation.mutate(detail.id)}
                  >
                    Acknowledge report
                  </button>
                  <button
                    type="button"
                    className="button button-secondary button-sm"
                    onClick={() => pdfMutation.mutate(detail.id)}
                  >
                    <Download size={14} /> Download PDF
                  </button>
                </div>
              </div>
            )}
          </div>
        </div>
      </div>
    </div>
  );
}
