import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertCircle, CheckCircle2, ShieldCheck, Trash2, UserPlus } from 'lucide-react';
import { invigilationApi } from '../../lib/invigilation';
import { ApiError } from '../../lib/api';

function message(error: unknown) {
  return error instanceof ApiError ? error.message : error instanceof Error ? error.message : 'Something went wrong.';
}

export function DepartmentInvigilation() {
  const queryClient = useQueryClient();
  const [statusFilter, setStatusFilter] = useState('');
  const [search, setSearch] = useState('');
  const [openExamId, setOpenExamId] = useState<number | null>(null);

  const context = useQuery({ queryKey: ['invigilation-context'], queryFn: invigilationApi.context });

  const exams = useQuery({
    queryKey: ['department-invigilation-exams', statusFilter, search],
    queryFn: () =>
      invigilationApi.departmentExams({
        status: statusFilter || undefined,
        search: search || undefined,
        per_page: 50,
      }),
    enabled: Boolean(context.data?.is_department_head || context.data?.is_admin),
  });

  const detail = useQuery({
    queryKey: ['department-invigilation-exam', openExamId],
    queryFn: () => invigilationApi.departmentExam(openExamId as number),
    enabled: openExamId !== null,
  });

  const [sectionId, setSectionId] = useState<number | null>(null);
  const [picked, setPicked] = useState<number[]>([]);
  const [notes, setNotes] = useState('');
  const [removeTarget, setRemoveTarget] = useState<number | null>(null);
  const [reason, setReason] = useState('');
  const [error, setError] = useState('');

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: ['department-invigilation-exam', openExamId] });
    queryClient.invalidateQueries({ queryKey: ['department-invigilation-exams'] });
  };

  const assign = useMutation({
    mutationFn: () => invigilationApi.assign(openExamId as number, sectionId as number, picked, notes),
    onSuccess: () => {
      setPicked([]);
      setNotes('');
      setSectionId(null);
      setError('');
      refresh();
    },
    onError: (err) => setError(message(err)),
  });

  const remove = useMutation({
    mutationFn: () => invigilationApi.removeAssignment(removeTarget as number, reason),
    onSuccess: () => {
      setRemoveTarget(null);
      setReason('');
      setError('');
      refresh();
    },
    onError: (err) => setError(message(err)),
  });

  if (context.isLoading) return <div className="loading-block">Loading invigilation workspace…</div>;

  if (!context.data?.is_department_head && !context.data?.is_admin) {
    return (
      <div className="page">
        <div className="page-header">
          <div>
            <h1>Invigilator assignment</h1>
            <p className="page-subtitle">Department Head workspace</p>
          </div>
        </div>
        <div className="card">
          <div className="card-body">
            <p>
              You do not hold a Department Head appointment. Only the Head of the examination&apos;s
              department may assign invigilators.
            </p>
          </div>
        </div>
      </div>
    );
  }

  const exam = detail.data?.exam;

  return (
    <div className="page">
      <div className="page-header">
        <div>
          <h1>Invigilator assignment</h1>
          <p className="page-subtitle">
            Assign eligible teachers to each section of an approved examination.
          </p>
        </div>
      </div>

      <div className="card">
        <div className="card-header">
          <h2>Examinations</h2>
          <div style={{ display: 'flex', gap: 8 }}>
            <select
              className="input"
              value={statusFilter}
              onChange={(event) => setStatusFilter(event.target.value)}
              aria-label="Assignment status"
            >
              <option value="">All assignment states</option>
              <option value="not_assigned">Not assigned</option>
              <option value="partially_assigned">Partially assigned</option>
              <option value="fully_assigned">Fully assigned</option>
            </select>
            <input
              className="input"
              placeholder="Search examinations"
              value={search}
              onChange={(event) => setSearch(event.target.value)}
            />
          </div>
        </div>
        <div className="card-body">
          {exams.isLoading ? (
            <div className="loading-block">Loading examinations…</div>
          ) : exams.isError ? (
            <div className="alert alert-error">{message(exams.error)}</div>
          ) : (exams.data?.items.length ?? 0) === 0 ? (
            <div className="empty-state">
              <ShieldCheck size={22} />
              <p>No approved examinations need invigilators yet.</p>
            </div>
          ) : (
            <table className="admin-table">
              <thead>
                <tr>
                  <th>Examination</th>
                  <th>Section</th>
                  <th>Schedule</th>
                  <th>Sections</th>
                  <th>Invigilators</th>
                  <th>Status</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {exams.data?.items.map((row) => (
                  <tr key={row.id}>
                    <td>
                      <strong>{row.exam_title}</strong>
                      <div className="muted">
                        {row.course ? `${row.course.code} — ${row.course.name}` : row.exam_type ?? ''}
                      </div>
                    </td>
                    <td>{row.exam_type ?? '—'}</td>
                    <td>
                      {row.exam_date ?? '—'}
                      <div className="muted">
                        {row.start_time && row.end_time ? `${row.start_time} – ${row.end_time}` : ''}
                      </div>
                    </td>
                    <td>{row.sections_count}</td>
                    <td>{row.assigned_invigilators ?? 0}</td>
                    <td>
                      <span
                        className={`status ${
                          row.assignment_status?.status === 'fully_assigned'
                            ? 'status-green'
                            : row.assignment_status?.status === 'partially_assigned'
                              ? 'status-amber'
                              : 'status-draft'
                        }`}
                      >
                        {row.assignment_status?.label ?? 'Not assigned'}
                      </span>
                    </td>
                    <td>
                      <button
                        type="button"
                        className="button button-secondary button-sm"
                        onClick={() => {
                          setOpenExamId(row.id);
                          setError('');
                        }}
                      >
                        Manage
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </div>
      </div>

      {openExamId !== null && (
        <div className="card" style={{ marginTop: 16 }}>
          <div className="card-header">
            <h2>{exam?.exam_title ?? 'Examination'} — sections</h2>
            <button type="button" className="button button-quiet button-sm" onClick={() => setOpenExamId(null)}>
              Close
            </button>
          </div>
          <div className="card-body">
            {detail.isLoading ? (
              <div className="loading-block">Loading sections…</div>
            ) : detail.isError ? (
              <div className="alert alert-error">{message(detail.error)}</div>
            ) : (
              <>
                <div className="form-row" style={{ marginBottom: 12 }}>
                  <span className={`status ${detail.data?.is_approved ? 'status-green' : 'status-amber'}`}>
                    {detail.data?.is_approved ? 'Approved for invigilation' : 'Awaiting committee approval'}
                  </span>
                  <span className="muted">
                    {detail.data?.students_count ?? 0} registered students ·{' '}
                    {detail.data?.sections.length ?? 0} section(s)
                  </span>
                </div>

                {error && <div className="alert alert-error">{error}</div>}

                {(detail.data?.sections ?? []).map((section) => (
                  <div key={section.id} className="card" style={{ marginBottom: 12 }}>
                    <div className="card-body">
                      <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12 }}>
                        <div>
                          <strong>{section.heading || section.title}</strong>
                          <div className="muted">{section.students_count} students</div>
                          <div style={{ marginTop: 8, display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                            {(section.assignments ?? []).length === 0 ? (
                              <span className="status status-draft">No invigilator assigned</span>
                            ) : (
                              section.assignments?.map((assignment) => (
                                <span key={assignment.id} className="status status-blue">
                                  {assignment.invigilator?.name ?? 'Unknown'}
                                </span>
                              ))
                            )}
                          </div>
                        </div>
                        <button
                          type="button"
                          className="button button-secondary button-sm"
                          disabled={!detail.data?.is_approved}
                          onClick={() => {
                            setSectionId(section.id === sectionId ? null : section.id);
                            setPicked([]);
                          }}
                        >
                          <UserPlus size={15} /> {sectionId === section.id ? 'Cancel' : 'Assign'}
                        </button>
                      </div>

                      {sectionId === section.id && (
                        <div style={{ marginTop: 12, borderTop: '1px solid var(--border, #e5e7eb)', paddingTop: 12 }}>
                          <p className="muted">Eligible teachers in this department:</p>
                          <div style={{ display: 'grid', gap: 6, maxHeight: 240, overflow: 'auto' }}>
                            {(detail.data?.eligible_teachers ?? []).map((teacher) => (
                              <label key={teacher.id} style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
                                <input
                                  type="checkbox"
                                  checked={picked.includes(teacher.id)}
                                  onChange={(event) =>
                                    setPicked((current) =>
                                      event.target.checked
                                        ? [...current, teacher.id]
                                        : current.filter((id) => id !== teacher.id),
                                    )
                                  }
                                />
                                <span>
                                  {teacher.name}{' '}
                                  <span className="muted">
                                    ({teacher.email}
                                    {teacher.existing_assignments
                                      ? ` · ${teacher.existing_assignments} other assignment(s)`
                                      : ''}
                                    )
                                  </span>
                                </span>
                              </label>
                            ))}
                          </div>
                          <div className="form-group" style={{ marginTop: 10 }}>
                            <label htmlFor={`notes-${section.id}`}>Note (optional)</label>
                            <input
                              id={`notes-${section.id}`}
                              className="input"
                              value={notes}
                              onChange={(event) => setNotes(event.target.value)}
                              placeholder="e.g. lead invigilator"
                            />
                          </div>
                          <div className="form-actions">
                            <button
                              type="button"
                              className="button button-primary"
                              disabled={picked.length === 0 || assign.isPending}
                              onClick={() => assign.mutate()}
                            >
                              {assign.isPending ? 'Assigning…' : 'Confirm assignment'}
                            </button>
                          </div>
                        </div>
                      )}

                      {(section.assignments ?? []).length > 0 && (
                        <div style={{ marginTop: 10 }}>
                          {(section.assignments ?? []).map((assignment) => (
                            <div
                              key={assignment.id}
                              style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8 }}
                            >
                              <span className="muted">
                                {assignment.invigilator?.name} · assigned {assignment.assigned_at?.slice(0, 10) ?? ''}
                              </span>
                              {removeTarget === assignment.id ? (
                                <span style={{ display: 'flex', gap: 6 }}>
                                  <input
                                    className="input"
                                    placeholder="Reason (required)"
                                    value={reason}
                                    onChange={(event) => setReason(event.target.value)}
                                  />
                                  <button
                                    type="button"
                                    className="button button-danger button-sm"
                                    disabled={reason.trim().length < 5 || remove.isPending}
                                    onClick={() => remove.mutate()}
                                  >
                                    Confirm
                                  </button>
                                  <button
                                    type="button"
                                    className="button button-quiet button-sm"
                                    onClick={() => {
                                      setRemoveTarget(null);
                                      setReason('');
                                    }}
                                  >
                                    Cancel
                                  </button>
                                </span>
                              ) : (
                                <button
                                  type="button"
                                  className="button button-quiet button-sm"
                                  onClick={() => setRemoveTarget(assignment.id)}
                                >
                                  <Trash2 size={14} /> Remove
                                </button>
                              )}
                            </div>
                          ))}
                        </div>
                      )}
                    </div>
                  </div>
                ))}

                {(detail.data?.history ?? []).length > 0 && (
                  <details style={{ marginTop: 8 }}>
                    <summary>Assignment history ({detail.data?.history.length})</summary>
                    <ul style={{ marginTop: 8 }}>
                      {detail.data?.history.map((event) => (
                        <li key={event.id}>
                          {event.action.replace(/_/g, ' ')} — {event.invigilator ?? 'section'} by {event.actor ?? 'system'}
                          {event.reason ? ` · ${event.reason}` : ''}{' '}
                          <span className="muted">{event.created_at?.slice(0, 19).replace('T', ' ')}</span>
                        </li>
                      ))}
                    </ul>
                  </details>
                )}

                {detail.data?.is_approved ? (
                  <div className="alert" style={{ marginTop: 8 }}>
                    <CheckCircle2 size={15} /> Invigilators are notified as soon as they are assigned.
                  </div>
                ) : (
                  <div className="alert alert-error">
                    <AlertCircle size={15} /> Assignment stays locked until the committee approves this examination.
                  </div>
                )}
              </>
            )}
          </div>
        </div>
      )}
    </div>
  );
}
