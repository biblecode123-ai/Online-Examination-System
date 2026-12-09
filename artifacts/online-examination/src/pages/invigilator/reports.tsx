import { useQuery } from '@tanstack/react-query';
import { Link } from 'wouter';
import { AlertCircle } from 'lucide-react';
import { invigilatorApi } from '../../lib/invigilator';
import { ApiError } from '../../lib/api';

const formatDate = (value?: string | null) => {
  if (!value) return '—';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? '—' : date.toLocaleString();
};

export function InvigilatorReports() {
  const reportsQuery = useQuery({ queryKey: ['invigilator-reports'], queryFn: invigilatorApi.myReports });

  const rows = reportsQuery.data?.items ?? [];

  return (
    <div className="page">
      <div className="page-header">
        <h1>My supervision reports</h1>
        <p>Submitted reports, review state and clarifications requested by the examination creator.</p>
      </div>

      {reportsQuery.isError && (
        <div className="notice-banner notice-danger" style={{ marginBottom: '1.25rem' }}>
          <AlertCircle size={18} />
          <span>{reportsQuery.error instanceof ApiError ? reportsQuery.error.message : 'Could not load your reports.'}</span>
        </div>
      )}

      <div className="card">
        <div className="card-header">
          <h2>Report history</h2>
          <Link href="/teacher/supervision" className="button button-secondary button-sm">
            Back to invigilation
          </Link>
        </div>
        <div className="card-body">
          {reportsQuery.isLoading ? (
            <div className="loading-block">Loading reports…</div>
          ) : rows.length === 0 ? (
            <div className="empty-state">
              <strong>No reports yet</strong>
              <p>A supervision report you submit after an examination will appear here.</p>
            </div>
          ) : (
            <div style={{ overflowX: 'auto' }}>
              <table className="admin-table">
                <thead>
                  <tr>
                    <th>Examination</th>
                    <th>Status</th>
                    <th>Attendance</th>
                    <th>Submitted</th>
                    <th>Clarification</th>
                  </tr>
                </thead>
                <tbody>
                  {rows.map((report) => (
                    <tr key={report.id}>
                      <td>
                        <strong>{report.exam_title}</strong>
                      </td>
                      <td>{report.status.replace(/_/g, ' ')}</td>
                      <td>
                        <small>
                          Present {report.attendance.present} · Absent {report.attendance.absent} · Late{' '}
                          {report.attendance.late}
                        </small>
                      </td>
                      <td>{formatDate(report.submitted_at)}</td>
                      <td>{report.clarification_request ?? '—'}</td>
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
