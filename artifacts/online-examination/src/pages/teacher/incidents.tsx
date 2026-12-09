import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertCircle, CheckCircle2, ShieldAlert } from 'lucide-react';
import {
  INCIDENT_CATEGORIES,
  INCIDENT_STATUSES,
  teachingInvigilationApi,
  type Incident,
} from '../../lib/invigilator';
import { ApiError } from '../../lib/api';

const dateTime = (value?: string | null) => {
  if (!value) return '—';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? '—' : date.toLocaleString();
};

export function TeacherIncidents() {
  const queryClient = useQueryClient();
  const [examId, setExamId] = useState<number | null>(null);
  const [status, setStatus] = useState('');
  const [category, setCategory] = useState('');
  const [openId, setOpenId] = useState<number | null>(null);
  const [comment, setComment] = useState('');
  const [studentResponse, setStudentResponse] = useState('');
  const [message, setMessage] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

  const examsQuery = useQuery({ queryKey: ['teaching-invigilation-exams'], queryFn: () => teachingInvigilationApi.exams() });
  const incidentsQuery = useQuery({
    queryKey: ['teaching-incidents', examId, status, category],
    queryFn: () =>
      teachingInvigilationApi.incidents({
        exam_id: examId ?? undefined,
        status: status || undefined,
        category: category || undefined,
      }),
  });

  const detailQuery = useQuery({
    queryKey: ['teaching-incident', openId],
    queryFn: () => teachingInvigilationApi.incident(openId as number),
    enabled: Boolean(openId),
  });

  const reviewMutation = useMutation({
    mutationFn: (vars: { id: number; action: string; comments?: string; student_response?: string }) =>
      teachingInvigilationApi.reviewIncident(vars.id, {
        action: vars.action,
        comments: vars.comments ?? null,
        student_response: vars.student_response ?? null,
      }),
    onSuccess: () => {
      setMessage({ type: 'success', text: 'Incident updated. The invigilator was notified.' });
      setComment('');
      setStudentResponse('');
      queryClient.invalidateQueries({ queryKey: ['teaching-incidents'] });
      queryClient.invalidateQueries({ queryKey: ['teaching-incident', openId] });
    },
    onError: (error: unknown) => {
      setMessage({ type: 'error', text: error instanceof ApiError ? error.message : 'Could not update the incident.' });
    },
  });

  const incidents = incidentsQuery.data?.items ?? [];
  const detail: Incident | undefined = detailQuery.data;

  return (
    <div className="page">
      <div className="page-header">
        <h1>Examination incidents</h1>
        <p>Incidents reported by your invigilators. A report is an allegation; it does not change any result.</p>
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
              <label htmlFor="incident-exam">Examination</label>
              <select
                id="incident-exam"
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
              <label htmlFor="incident-status">Status</label>
              <select id="incident-status" className="select" value={status} onChange={(event) => setStatus(event.target.value)}>
                <option value="">All statuses</option>
                {INCIDENT_STATUSES.map((value) => (
                  <option key={value} value={value}>
                    {value.replace(/_/g, ' ')}
                  </option>
                ))}
              </select>
            </div>
            <div className="form-group" style={{ flex: 1, minWidth: '160px' }}>
              <label htmlFor="incident-category">Category</label>
              <select
                id="incident-category"
                className="select"
                value={category}
                onChange={(event) => setCategory(event.target.value)}
              >
                <option value="">All categories</option>
                {INCIDENT_CATEGORIES.map((item) => (
                  <option key={item.value} value={item.value}>
                    {item.label}
                  </option>
                ))}
              </select>
            </div>
          </div>
        </div>
      </div>

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(360px, 1fr))', gap: '1.5rem' }}>
        <div className="card">
          <div className="card-header">
            <h2>Reported incidents</h2>
            <small>{incidents.length} shown</small>
          </div>
          <div className="card-body">
            {incidentsQuery.isLoading ? (
              <div className="loading-block">Loading incidents…</div>
            ) : incidents.length === 0 ? (
              <div className="empty-state">
                <strong>No incidents</strong>
                <p>Incidents your invigilators report appear here.</p>
              </div>
            ) : (
              <div style={{ display: 'grid', gap: '0.6rem' }}>
                {incidents.map((incident) => (
                  <button
                    key={incident.id}
                    type="button"
                    className="dept-item-card"
                    style={{ textAlign: 'left', width: '100%', cursor: 'pointer' }}
                    onClick={() => setOpenId(incident.id)}
                  >
                    <strong>
                      {incident.reference} · {incident.incident_type_label}
                    </strong>
                    <br />
                    <small>
                      {incident.student?.name ?? 'No student linked'} · {incident.severity} ·{' '}
                      {incident.status.replace(/_/g, ' ')} · {dateTime(incident.created_at)}
                    </small>
                  </button>
                ))}
              </div>
            )}
          </div>
        </div>

        <div className="card">
          <div className="card-header">
            <h2>Incident review</h2>
            {detail && <small>{detail.reference}</small>}
          </div>
          <div className="card-body">
            {!openId ? (
              <div className="empty-state">
                <strong>Select an incident</strong>
                <p>Open an incident to read the description and evidence.</p>
              </div>
            ) : detailQuery.isLoading || !detail ? (
              <div className="loading-block">Loading incident…</div>
            ) : (
              <div>
                <p>
                  <strong>Category:</strong> {detail.incident_type_label}
                </p>
                <p>
                  <strong>Student:</strong> {detail.student?.name ?? 'Not linked'}
                </p>
                <p>
                  <strong>Invigilator:</strong> {detail.invigilator?.name ?? '—'}
                </p>
                <p>
                  <strong>When:</strong> {dateTime(detail.incident_datetime)}
                </p>
                <p>
                  <strong>Description:</strong> {detail.description}
                </p>
                {detail.observed_by_invigilator && (
                  <p>
                    <strong>Observed:</strong> {detail.observed_by_invigilator}
                  </p>
                )}
                {detail.action_taken && (
                  <p>
                    <strong>Action taken:</strong> {detail.action_taken}
                  </p>
                )}
                {detail.witnesses && (
                  <p>
                    <strong>Witnesses:</strong> {detail.witnesses}
                  </p>
                )}
                {detail.student_response && (
                  <p>
                    <strong>Student response:</strong> {detail.student_response}
                  </p>
                )}
                {detail.evidence.length > 0 && (
                  <div>
                    <strong>Evidence</strong>
                    <ul>
                      {detail.evidence.map((file) => (
                        <li key={file.id}>
                          {file.name} ({file.mime_type})
                        </li>
                      ))}
                    </ul>
                  </div>
                )}

                <div className="notice-banner notice-warning" style={{ margin: '0.75rem 0' }}>
                  <ShieldAlert size={18} />
                  <span>Nothing here changes a mark, a score or a result.</span>
                </div>

                <div className="form-group">
                  <label htmlFor="review-comment">Review note / clarification request</label>
                  <textarea
                    id="review-comment"
                    className="input"
                    rows={3}
                    value={comment}
                    onChange={(event) => setComment(event.target.value)}
                  />
                </div>
                <div className="form-group">
                  <label htmlFor="student-response">Student explanation</label>
                  <textarea
                    id="student-response"
                    className="input"
                    rows={2}
                    value={studentResponse}
                    onChange={(event) => setStudentResponse(event.target.value)}
                  />
                </div>
                <div className="form-actions" style={{ display: 'flex', gap: '0.4rem', flexWrap: 'wrap' }}>
                  <button
                    type="button"
                    className="button button-secondary button-sm"
                    onClick={() => reviewMutation.mutate({ id: detail.id, action: 'note', comments: comment })}
                    disabled={!comment}
                  >
                    Add review note
                  </button>
                  <button
                    type="button"
                    className="button button-secondary button-sm"
                    onClick={() => reviewMutation.mutate({ id: detail.id, action: 'request_clarification', comments: comment })}
                    disabled={!comment}
                  >
                    Request clarification
                  </button>
                  <button
                    type="button"
                    className="button button-secondary button-sm"
                    onClick={() =>
                      reviewMutation.mutate({ id: detail.id, action: 'student_response', student_response: studentResponse })
                    }
                    disabled={!studentResponse}
                  >
                    Record student response
                  </button>
                  <button
                    type="button"
                    className="button button-secondary button-sm"
                    onClick={() => reviewMutation.mutate({ id: detail.id, action: 'forward', comments: comment })}
                    disabled={detail.severity !== 'high'}
                  >
                    Forward to administrator
                  </button>
                  <button
                    type="button"
                    className="button button-secondary button-sm"
                    onClick={() => reviewMutation.mutate({ id: detail.id, action: 'resolve', comments: comment })}
                  >
                    Mark resolved
                  </button>
                  <button
                    type="button"
                    className="button button-danger button-sm"
                    onClick={() => reviewMutation.mutate({ id: detail.id, action: 'dismiss', comments: comment })}
                  >
                    Dismiss
                  </button>
                </div>
                {detail.severity !== 'high' && (
                  <p className="form-footnote">Only high-severity incidents can be forwarded to an administrator.</p>
                )}

                <div style={{ marginTop: '1rem' }}>
                  <strong>Review trail</strong>
                  <ul>
                    {detail.reviews.map((review) => (
                      <li key={review.id}>
                        <small>
                          {dateTime(review.created_at)} · {review.reviewer ?? 'Reviewer'} ·{' '}
                          {review.review_type.replace(/_/g, ' ')}: {review.comments}
                        </small>
                      </li>
                    ))}
                  </ul>
                </div>
              </div>
            )}
          </div>
        </div>
      </div>
    </div>
  );
}
