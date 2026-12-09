import { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useLocation } from 'wouter';
import { AlertCircle, CheckCircle2, Download, FileWarning, Send } from 'lucide-react';
import {
  ATTENDANCE_LABELS,
  ATTENDANCE_STATUSES,
  INCIDENT_CATEGORIES,
  downloadBlob,
  invigilatorApi,
  type AttendanceStatus,
} from '../../lib/invigilator';
import { ApiError } from '../../lib/api';

type Tab = 'attendance' | 'incidents' | 'report';

const dateTime = (value?: string | null) => {
  if (!value) return '—';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? '—' : date.toLocaleString();
};

export function InvigilatorExam() {
  const [location] = useLocation();
  const examId = Number(location.split('/').pop());
  const queryClient = useQueryClient();
  const [tab, setTab] = useState<Tab>('attendance');
  const [statuses, setStatuses] = useState<Record<number, AttendanceStatus | ''>>({});
  const [remarks, setRemarks] = useState<Record<number, string>>({});
  const [message, setMessage] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

  const examQuery = useQuery({
    queryKey: ['invigilator-exam', examId],
    queryFn: () => invigilatorApi.exam(examId),
    enabled: Number.isFinite(examId) && examId > 0,
  });

  const attendanceQuery = useQuery({
    queryKey: ['invigilator-attendance', examId],
    queryFn: () => invigilatorApi.attendance(examId),
    enabled: Number.isFinite(examId) && examId > 0,
  });

  const reportQuery = useQuery({
    queryKey: ['invigilator-report-form', examId],
    queryFn: () => invigilatorApi.reportForm(examId),
    enabled: Number.isFinite(examId) && examId > 0,
  });

  const incidentsQuery = useQuery({
    queryKey: ['invigilator-incidents', examId],
    queryFn: () => invigilatorApi.myIncidents({ exam_id: examId }),
    enabled: Number.isFinite(examId) && examId > 0,
  });

  const students = attendanceQuery.data?.students ?? [];

  useEffect(() => {
    if (!attendanceQuery.data) return;
    const next: Record<number, AttendanceStatus | ''> = {};
    attendanceQuery.data.students.forEach((student) => {
      // Unmarked students stay unmarked: saving must never guess a status.
      next[student.id] = student.attendance?.status ?? '';
    });
    setStatuses(next);
  }, [attendanceQuery.data]);

  const saveMutation = useMutation({
    mutationFn: () =>
      invigilatorApi.saveAttendance(
        examId,
        Object.entries(statuses)
          .filter(([, status]) => status !== '')
          .map(([studentId, status]) => ({
            student_id: Number(studentId),
            status: status as AttendanceStatus,
            remarks: remarks[Number(studentId)] || null,
          })),
      ),
    onSuccess: (result) => {
      setMessage({
        type: 'success',
        text: `Attendance saved for ${result.saved} student(s).${result.rejected.length ? ` ${result.rejected.length} rejected.` : ''}`,
      });
      queryClient.invalidateQueries({ queryKey: ['invigilator-attendance', examId] });
      queryClient.invalidateQueries({ queryKey: ['invigilator-exam', examId] });
      queryClient.invalidateQueries({ queryKey: ['invigilator-report-form', examId] });
    },
    onError: (error: unknown) => {
      setMessage({ type: 'error', text: error instanceof ApiError ? error.message : 'Could not save attendance.' });
    },
  });

  const exportMutation = useMutation({
    mutationFn: () => invigilatorApi.exportAttendance(examId),
    onSuccess: (blob) => downloadBlob(blob, `attendance-exam-${examId}.csv`),
    onError: (error: unknown) => {
      setMessage({ type: 'error', text: error instanceof ApiError ? error.message : 'Could not export attendance.' });
    },
  });

  const incidentMutation = useMutation({
    mutationFn: (form: FormData) => invigilatorApi.reportIncident(examId, form),
    onSuccess: () => {
      setMessage({ type: 'success', text: 'Incident reported. The examination creator was notified.' });
      queryClient.invalidateQueries({ queryKey: ['invigilator-incidents', examId] });
      queryClient.invalidateQueries({ queryKey: ['invigilator-exam', examId] });
    },
    onError: (error: unknown) => {
      setMessage({ type: 'error', text: error instanceof ApiError ? error.message : 'Could not report the incident.' });
    },
  });

  const [reportForm, setReportForm] = useState({
    conducted_successfully: true,
    had_interruptions: false,
    interruptions_note: '',
    had_technical_problems: false,
    technical_issues: '',
    instructions_followed: true,
    suspicious_activities: false,
    misconduct_reported: false,
    actual_start_time: '',
    actual_end_time: '',
    general_observations: '',
    declaration_confirmed: false,
  });

  const reportMutation = useMutation({
    mutationFn: () =>
      invigilatorApi.submitReport(examId, {
        ...reportForm,
        actual_start_time: reportForm.actual_start_time || null,
        actual_end_time: reportForm.actual_end_time || null,
      }),
    onSuccess: () => {
      setMessage({ type: 'success', text: 'Supervision report submitted.' });
      queryClient.invalidateQueries({ queryKey: ['invigilator-report-form', examId] });
      queryClient.invalidateQueries({ queryKey: ['invigilator-incidents', examId] });
    },
    onError: (error: unknown) => {
      setMessage({ type: 'error', text: error instanceof ApiError ? error.message : 'Could not submit the report.' });
    },
  });

  const exam = examQuery.data?.exam;
  const summary = attendanceQuery.data?.summary;
  const incidents = incidentsQuery.data?.items ?? [];
  const existingReport = reportQuery.data?.report;

  const counts = useMemo(
    () => ({
      present: Object.values(statuses).filter((status) => status === 'present').length,
      absent: Object.values(statuses).filter((status) => status === 'absent').length,
      late: Object.values(statuses).filter((status) => status === 'late').length,
    }),
    [statuses],
  );

  const markedCount = Object.values(statuses).filter((status) => status !== '').length;

  if (examQuery.isError) {
    return (
      <div className="page">
        <div className="notice-banner notice-danger">
          <AlertCircle size={18} />
          <span>
            {examQuery.error instanceof ApiError
              ? examQuery.error.message
              : 'You cannot open this examination.'}
          </span>
        </div>
      </div>
    );
  }

  return (
    <div className="page">
      <div className="page-header">
        <h1>{exam?.exam_title ?? 'Examination workspace'}</h1>
        <p>
          {exam?.department?.name ?? 'No department'} · {dateTime(exam?.scheduled_start)} to {dateTime(exam?.scheduled_end)}
        </p>
      </div>

      <div style={{ marginBottom: '1rem' }}>
        <Link href="/teacher/supervision" className="button button-secondary button-sm">
          Back to invigilation
        </Link>
      </div>

      {message && (
        <div className={`notice-banner ${message.type === 'error' ? 'notice-danger' : 'notice-success'}`} style={{ marginBottom: '1.25rem' }}>
          {message.type === 'error' ? <AlertCircle size={18} /> : <CheckCircle2 size={18} />}
          <span>{message.text}</span>
        </div>
      )}

      <div className="dashboard-stats" style={{ marginBottom: '1.5rem' }}>
        <div className="admin-stat-card">
          <div className="admin-stat-header"><span className="admin-stat-label">Registered students</span></div>
          <strong className="admin-stat-value">{summary?.total_registered ?? exam?.students_count ?? 0}</strong>
        </div>
        <div className="admin-stat-card">
          <div className="admin-stat-header"><span className="admin-stat-label">Present</span></div>
          <strong className="admin-stat-value">{summary?.present ?? 0}</strong>
        </div>
        <div className="admin-stat-card">
          <div className="admin-stat-header"><span className="admin-stat-label">Absent</span></div>
          <strong className="admin-stat-value">{summary?.absent ?? 0}</strong>
        </div>
        <div className="admin-stat-card">
          <div className="admin-stat-header"><span className="admin-stat-label">Incidents</span></div>
          <strong className="admin-stat-value">{examQuery.data?.incidents_count ?? 0}</strong>
        </div>
      </div>

      <div className="tabs" style={{ display: 'flex', gap: '0.5rem', marginBottom: '1rem', flexWrap: 'wrap' }}>
        {(['attendance', 'incidents', 'report'] as Tab[]).map((value) => (
          <button
            key={value}
            type="button"
            className={`button button-sm ${tab === value ? 'button-primary' : 'button-secondary'}`}
            onClick={() => setTab(value)}
          >
            {value === 'attendance' ? 'Student attendance' : value === 'incidents' ? 'Incidents' : 'Supervision report'}
          </button>
        ))}
      </div>

      {tab === 'attendance' && (
        <div className="card">
          <div className="card-header">
            <div>
              <h2>Student attendance</h2>
              <small>
                Present {counts.present} · Absent {counts.absent} · Late {counts.late}
              </small>
            </div>
            <div style={{ display: 'flex', gap: '0.5rem' }}>
              <button
                type="button"
                className="button button-secondary button-sm"
                onClick={() =>
                  setStatuses((previous) => {
                    const next = { ...previous };
                    students.forEach((student) => {
                      next[student.id] = 'present';
                    });
                    return next;
                  })
                }
              >
                Mark all present
              </button>
              <button
                type="button"
                className="button button-secondary button-sm"
                onClick={() => exportMutation.mutate()}
                disabled={exportMutation.isPending}
              >
                <Download size={14} /> Export
              </button>
              <button
                type="button"
                className="button button-primary button-sm"
                onClick={() => saveMutation.mutate()}
                disabled={saveMutation.isPending || markedCount === 0}
              >
                Save attendance
              </button>
            </div>
          </div>
          <div className="card-body">
            {attendanceQuery.isLoading ? (
              <div className="loading-block">Loading students…</div>
            ) : students.length === 0 ? (
              <div className="empty-state">
                <strong>No students registered</strong>
                <p>No student is assigned to this examination yet.</p>
              </div>
            ) : (
              <div style={{ overflowX: 'auto' }}>
                <table className="admin-table">
                  <thead>
                    <tr>
                      <th>Student</th>
                      <th>Status</th>
                      <th>Remarks</th>
                      <th>Recorded by</th>
                    </tr>
                  </thead>
                  <tbody>
                    {students.map((student) => (
                      <tr key={student.id}>
                        <td>
                          <strong>{student.name}</strong>
                          <br />
                          <small>{student.email}</small>
                        </td>
                        <td>
                          <select
                            className="select"
                            aria-label={`Attendance status for ${student.name}`}
                            value={statuses[student.id] ?? ''}
                            onChange={(event) =>
                              setStatuses((previous) => ({
                                ...previous,
                                [student.id]: event.target.value as AttendanceStatus,
                              }))
                            }
                          >
                            <option value="">Not marked</option>
                            {ATTENDANCE_STATUSES.map((status) => (
                              <option key={status} value={status}>
                                {ATTENDANCE_LABELS[status]}
                              </option>
                            ))}
                          </select>
                        </td>
                        <td>
                          <input
                            className="input"
                            type="text"
                            placeholder="Optional"
                            value={remarks[student.id] ?? student.attendance?.remarks ?? ''}
                            onChange={(event) =>
                              setRemarks((previous) => ({ ...previous, [student.id]: event.target.value }))
                            }
                          />
                        </td>
                        <td>{student.attendance?.recorded_by ?? '—'}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        </div>
      )}

      {tab === 'incidents' && (
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(340px, 1fr))', gap: '1.5rem' }}>
          <div className="card">
            <div className="card-header">
              <h2>Report an incident</h2>
            </div>
            <div className="card-body">
              <form
                onSubmit={(event) => {
                  event.preventDefault();
                  const form = new FormData(event.currentTarget);
                  incidentMutation.mutate(form);
                  event.currentTarget.reset();
                }}
              >
                <div className="form-group">
                  <label htmlFor="incident-student">Student (optional)</label>
                  <select id="incident-student" name="student_id" className="select">
                    <option value="">Not linked to one student</option>
                    {students.map((student) => (
                      <option key={student.id} value={student.id}>
                        {student.name}
                      </option>
                    ))}
                  </select>
                </div>
                <div className="form-group">
                  <label htmlFor="incident-type">Incident category</label>
                  <select id="incident-type" name="incident_type" className="select" required>
                    {INCIDENT_CATEGORIES.map((category) => (
                      <option key={category.value} value={category.value}>
                        {category.label}
                      </option>
                    ))}
                  </select>
                </div>
                <div className="form-row" style={{ display: 'flex', gap: '0.75rem', flexWrap: 'wrap' }}>
                  <div className="form-group" style={{ flex: 1 }}>
                    <label htmlFor="incident-severity">Severity</label>
                    <select id="incident-severity" name="severity" className="select" defaultValue="medium">
                      <option value="low">Low</option>
                      <option value="medium">Medium</option>
                      <option value="high">High</option>
                    </select>
                  </div>
                  <div className="form-group" style={{ flex: 1 }}>
                    <label htmlFor="incident-time">Date and time</label>
                    <input
                      id="incident-time"
                      name="incident_datetime"
                      className="input"
                      type="datetime-local"
                      required
                      defaultValue={new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 16)}
                    />
                  </div>
                </div>
                <div className="form-group">
                  <label htmlFor="incident-location">Location (optional)</label>
                  <input id="incident-location" name="location" className="input" type="text" maxLength={255} />
                </div>
                <div className="form-group">
                  <label htmlFor="incident-description">What happened</label>
                  <textarea id="incident-description" name="description" className="input" rows={4} required minLength={10} />
                </div>
                <div className="form-group">
                  <label htmlFor="incident-observed">What you personally observed</label>
                  <textarea id="incident-observed" name="observed_by_invigilator" className="input" rows={3} />
                </div>
                <div className="form-group">
                  <label htmlFor="incident-action">Action taken</label>
                  <textarea id="incident-action" name="action_taken" className="input" rows={2} />
                </div>
                <div className="form-group">
                  <label htmlFor="incident-witnesses">Witnesses (optional)</label>
                  <input id="incident-witnesses" name="witnesses" className="input" type="text" />
                </div>
                <div className="form-group">
                  <label htmlFor="incident-student-response">Student explanation (optional)</label>
                  <textarea id="incident-student-response" name="student_response" className="input" rows={2} />
                </div>
                <div className="form-group">
                  <label htmlFor="incident-additional">Additional observations</label>
                  <textarea id="incident-additional" name="additional_observations" className="input" rows={2} />
                </div>
                <div className="form-group">
                  <label htmlFor="incident-evidence">Supporting evidence (images or PDF, max 5 MB each)</label>
                  <input
                    id="incident-evidence"
                    name="evidence[]"
                    className="file-input"
                    type="file"
                    multiple
                    accept=".jpg,.jpeg,.png,.webp,.pdf"
                  />
                </div>
                <p className="form-footnote">
                  Reporting an incident does not prove misconduct. It does not change any mark or result.
                </p>
                <div className="form-actions">
                  <button type="submit" className="button button-primary" disabled={incidentMutation.isPending}>
                    <Send size={15} /> Submit incident report
                  </button>
                </div>
              </form>
            </div>
          </div>

          <div className="card">
            <div className="card-header">
              <h2>Incidents you reported</h2>
            </div>
            <div className="card-body">
              {incidents.length === 0 ? (
                <div className="empty-state">
                  <strong>No incidents reported</strong>
                  <p>Reports you file for this examination appear here.</p>
                </div>
              ) : (
                <div style={{ display: 'grid', gap: '0.75rem' }}>
                  {incidents.map((incident) => (
                    <div key={incident.id} className="dept-item-card">
                      <div>
                        <strong>
                          <FileWarning size={15} /> {incident.reference} · {incident.incident_type_label}
                        </strong>
                        <p>{incident.description}</p>
                        <small>
                          {incident.severity} · {incident.status.replace(/_/g, ' ')} · {dateTime(incident.incident_datetime)}
                        </small>
                      </div>
                    </div>
                  ))}
                </div>
              )}
            </div>
          </div>
        </div>
      )}

      {tab === 'report' && (
        <div className="card">
          <div className="card-header">
            <h2>Official supervision report</h2>
            {existingReport && <small>{existingReport.status.replace(/_/g, ' ')}</small>}
          </div>
          <div className="card-body">
            {existingReport ? (
              <div>
                <p>
                  <strong>Submitted:</strong> {dateTime(existingReport.submitted_at)}
                </p>
                <p>
                  <strong>Attendance:</strong> registered {existingReport.attendance.total_registered}, present{' '}
                  {existingReport.attendance.present}, absent {existingReport.attendance.absent}, late{' '}
                  {existingReport.attendance.late}, excused {existingReport.attendance.excused}, left early{' '}
                  {existingReport.attendance.left_early}
                </p>
                <p>
                  <strong>Conducted successfully:</strong> {existingReport.supervision.conducted_successfully ? 'Yes' : 'No'}
                </p>
                {existingReport.supervision.technical_issues && (
                  <p>
                    <strong>Technical issues:</strong> {existingReport.supervision.technical_issues}
                  </p>
                )}
                {existingReport.general_observations && (
                  <p>
                    <strong>Observations:</strong> {existingReport.general_observations}
                  </p>
                )}
                {existingReport.clarification_request && (
                  <div className="notice-banner notice-warning">
                    <AlertCircle size={18} />
                    <span>Clarification requested: {existingReport.clarification_request}</span>
                  </div>
                )}
                <p className="form-footnote">
                  A submitted report is kept as submitted. It cannot be overwritten.
                </p>
              </div>
            ) : (
              <form
                onSubmit={(event) => {
                  event.preventDefault();
                  reportMutation.mutate();
                }}
              >
                <p>
                  Registered students: {summary?.total_registered ?? 0} · Present {summary?.present ?? 0} · Absent{' '}
                  {summary?.absent ?? 0} · Late {summary?.late ?? 0}
                </p>

                <div className="form-group">
                  <label>
                    <input
                      type="checkbox"
                      checked={reportForm.conducted_successfully}
                      onChange={(event) =>
                        setReportForm({ ...reportForm, conducted_successfully: event.target.checked })
                      }
                    />{' '}
                    The examination was conducted successfully
                  </label>
                </div>
                <div className="form-group">
                  <label>
                    <input
                      type="checkbox"
                      checked={reportForm.had_interruptions}
                      onChange={(event) => setReportForm({ ...reportForm, had_interruptions: event.target.checked })}
                    />{' '}
                    There were interruptions
                  </label>
                  {reportForm.had_interruptions && (
                    <textarea
                      className="input"
                      rows={2}
                      placeholder="Describe the interruptions"
                      value={reportForm.interruptions_note}
                      onChange={(event) => setReportForm({ ...reportForm, interruptions_note: event.target.value })}
                    />
                  )}
                </div>
                <div className="form-group">
                  <label>
                    <input
                      type="checkbox"
                      checked={reportForm.had_technical_problems}
                      onChange={(event) =>
                        setReportForm({ ...reportForm, had_technical_problems: event.target.checked })
                      }
                    />{' '}
                    There were technical problems
                  </label>
                  {reportForm.had_technical_problems && (
                    <textarea
                      className="input"
                      rows={2}
                      placeholder="Describe the technical problems"
                      value={reportForm.technical_issues}
                      onChange={(event) => setReportForm({ ...reportForm, technical_issues: event.target.value })}
                    />
                  )}
                </div>
                <div className="form-group">
                  <label>
                    <input
                      type="checkbox"
                      checked={reportForm.instructions_followed}
                      onChange={(event) => setReportForm({ ...reportForm, instructions_followed: event.target.checked })}
                    />{' '}
                    All examination instructions were followed
                  </label>
                </div>
                <div className="form-group">
                  <label>
                    <input
                      type="checkbox"
                      checked={reportForm.suspicious_activities}
                      onChange={(event) =>
                        setReportForm({ ...reportForm, suspicious_activities: event.target.checked })
                      }
                    />{' '}
                    Suspicious activities were observed
                  </label>
                </div>
                <div className="form-group">
                  <label>
                    <input
                      type="checkbox"
                      checked={reportForm.misconduct_reported}
                      onChange={(event) => setReportForm({ ...reportForm, misconduct_reported: event.target.checked })}
                    />{' '}
                    Students were reported for misconduct
                  </label>
                </div>
                <div className="form-row" style={{ display: 'flex', gap: '0.75rem', flexWrap: 'wrap' }}>
                  <div className="form-group" style={{ flex: 1 }}>
                    <label htmlFor="actual-start">Actual start</label>
                    <input
                      id="actual-start"
                      className="input"
                      type="datetime-local"
                      value={reportForm.actual_start_time}
                      onChange={(event) => setReportForm({ ...reportForm, actual_start_time: event.target.value })}
                    />
                  </div>
                  <div className="form-group" style={{ flex: 1 }}>
                    <label htmlFor="actual-end">Actual end</label>
                    <input
                      id="actual-end"
                      className="input"
                      type="datetime-local"
                      value={reportForm.actual_end_time}
                      onChange={(event) => setReportForm({ ...reportForm, actual_end_time: event.target.value })}
                    />
                  </div>
                </div>
                <div className="form-group">
                  <label htmlFor="observations">General observations and recommendations</label>
                  <textarea
                    id="observations"
                    className="input"
                    rows={4}
                    value={reportForm.general_observations}
                    onChange={(event) => setReportForm({ ...reportForm, general_observations: event.target.value })}
                  />
                </div>
                <div className="form-group">
                  <label>
                    <input
                      type="checkbox"
                      checked={reportForm.declaration_confirmed}
                      onChange={(event) =>
                        setReportForm({ ...reportForm, declaration_confirmed: event.target.checked })
                      }
                    />{' '}
                    I confirm that the information provided in this supervision report is accurate to the best of my
                    knowledge.
                  </label>
                </div>
                <div className="form-actions">
                  <button
                    type="submit"
                    className="button button-primary"
                    disabled={reportMutation.isPending || !reportForm.declaration_confirmed}
                  >
                    Submit supervision report
                  </button>
                </div>
              </form>
            )}
          </div>
        </div>
      )}
    </div>
  );
}
