import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'wouter';
import { AlertCircle, CalendarClock, CheckCircle2, ClipboardList, Clock, XCircle } from 'lucide-react';
import { invigilatorApi, type AssignmentStatus } from '../../lib/invigilator';
import { ApiError } from '../../lib/api';

const dateTime = (value?: string | null) => {
  if (!value) return 'Not scheduled';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return 'Not scheduled';
  return date.toLocaleString(undefined, {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
};

const statusLabel: Record<AssignmentStatus, string> = {
  pending: 'Pending acceptance',
  accepted: 'Accepted',
  declined: 'Declined',
  reassigned: 'Reassigned',
  cancelled: 'Cancelled',
  completed: 'Completed',
};

export function InvigilatorDashboard() {
  const queryClient = useQueryClient();
  const [message, setMessage] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

  const summaryQuery = useQuery({ queryKey: ['invigilator-summary'], queryFn: invigilatorApi.summary });
  const examsQuery = useQuery({ queryKey: ['invigilator-exams'], queryFn: () => invigilatorApi.examinations() });

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: ['invigilator-summary'] });
    queryClient.invalidateQueries({ queryKey: ['invigilator-exams'] });
    queryClient.invalidateQueries({ queryKey: ['invigilator-exam'] });
  };

  const acceptMutation = useMutation({
    mutationFn: (assignmentId: number) => invigilatorApi.accept(assignmentId),
    onSuccess: () => {
      setMessage({ type: 'success', text: 'Assignment accepted.' });
      refresh();
    },
    onError: (error: unknown) => {
      setMessage({ type: 'error', text: error instanceof ApiError ? error.message : 'Could not accept the assignment.' });
    },
  });

  const declineMutation = useMutation({
    mutationFn: (assignmentId: number) => invigilatorApi.decline(assignmentId),
    onSuccess: () => {
      setMessage({ type: 'success', text: 'Assignment declined. The examination creator was notified.' });
      refresh();
    },
    onError: (error: unknown) => {
      setMessage({ type: 'error', text: error instanceof ApiError ? error.message : 'Could not decline the assignment.' });
    },
  });

  const stats = summaryQuery.data;
  const items = examsQuery.data?.items ?? [];

  return (
    <div className="page">
      <div className="page-header">
        <h1>Invigilation</h1>
        <p>Examinations you supervise, attendance, incidents and supervision reports.</p>
      </div>

      {message && (
        <div className={`notice-banner ${message.type === 'error' ? 'notice-danger' : 'notice-success'}`} style={{ marginBottom: '1.25rem' }}>
          {message.type === 'error' ? <AlertCircle size={18} /> : <CheckCircle2 size={18} />}
          <span>{message.text}</span>
        </div>
      )}

      <div className="dashboard-stats" style={{ marginBottom: '1.5rem' }}>
        {[
          { label: 'Assigned examinations', value: stats?.total_assigned ?? 0, icon: <ClipboardList size={18} /> },
          { label: 'Pending acceptance', value: stats?.pending ?? 0, icon: <Clock size={18} /> },
          { label: 'Upcoming', value: stats?.upcoming ?? 0, icon: <CalendarClock size={18} /> },
          { label: 'Ongoing', value: stats?.ongoing ?? 0, icon: <Clock size={18} /> },
          { label: 'Completed', value: stats?.completed ?? 0, icon: <CheckCircle2 size={18} /> },
          { label: 'Reports awaiting submission', value: stats?.reports_pending ?? 0, icon: <AlertCircle size={18} /> },
        ].map((card) => (
          <div className="admin-stat-card" key={card.label}>
            <div className="admin-stat-header">
              <span className="admin-stat-icon">{card.icon}</span>
              <span className="admin-stat-label">{card.label}</span>
            </div>
            <strong className="admin-stat-value">{card.value}</strong>
          </div>
        ))}
      </div>

      {examsQuery.isError && (
        <div className="notice-banner notice-danger" style={{ marginBottom: '1.25rem' }}>
          <AlertCircle size={18} />
          <span>{examsQuery.error instanceof ApiError ? examsQuery.error.message : 'Could not load your assignments.'}</span>
        </div>
      )}

      <div className="card">
        <div className="card-header">
          <div>
            <h2>My assigned examinations</h2>
            <small>Only examinations the examination creator assigned to you are shown.</small>
          </div>
          <Link href="/teacher/invigilation?tab=reports" className="button button-secondary button-sm">
            My report history
          </Link>
        </div>
        <div className="card-body">
          {examsQuery.isLoading ? (
            <div className="loading-block">Loading assignments…</div>
          ) : items.length === 0 ? (
            <div className="empty-state">
              <strong>No invigilation assignments</strong>
              <p>When a teacher assigns you to supervise an examination, it will appear here.</p>
            </div>
          ) : (
            <div style={{ overflowX: 'auto' }}>
              <table className="admin-table">
                <thead>
                  <tr>
                    <th>Examination</th>
                    <th>Schedule</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Report</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {items.map((row) => (
                    <tr key={row.assignment_id}>
                      <td>
                        <strong>{row.exam.exam_title}</strong>
                        <br />
                        <small>{row.exam.department?.name ?? 'No department'} · {row.exam.students_count ?? 0} students</small>
                      </td>
                      <td>
                        <small>
                          {dateTime(row.exam.scheduled_start)}
                          <br />
                          to {dateTime(row.exam.scheduled_end)}
                        </small>
                      </td>
                      <td>{row.assignment_role === 'lead' ? 'Lead invigilator' : 'Invigilator'}</td>
                      <td>{statusLabel[row.assignment_status]}</td>
                      <td>{row.report_status ? row.report_status.replace(/_/g, ' ') : 'Not submitted'}</td>
                      <td>
                        <div className="action-buttons" style={{ display: 'flex', gap: '0.4rem', flexWrap: 'wrap' }}>
                          {row.assignment_status === 'pending' && (
                            <>
                              <button
                                type="button"
                                className="button button-primary button-sm"
                                disabled={acceptMutation.isPending}
                                onClick={() => acceptMutation.mutate(row.assignment_id)}
                              >
                                Accept
                              </button>
                              <button
                                type="button"
                                className="button button-secondary button-sm"
                                disabled={declineMutation.isPending}
                                onClick={() => declineMutation.mutate(row.assignment_id)}
                              >
                                <XCircle size={14} /> Decline
                              </button>
                            </>
                          )}
                          {row.assignment_status !== 'pending' && (
                            <Link href={`/teacher/supervision/exams/${row.exam.id}`} className="button button-secondary button-sm">
                              Open workspace
                            </Link>
                          )}
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>
      </div>
    </div>
  );
}
