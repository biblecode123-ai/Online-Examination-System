import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertCircle, CheckCircle2, ShieldAlert } from 'lucide-react';
import { invigilationAdminApi, type Incident } from '../../lib/invigilator';
import { ApiError } from '../../lib/api';

const dateTime = (value?: string | null) => {
  if (!value) return '—';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? '—' : date.toLocaleString();
};

type Tab = 'incidents' | 'assignments' | 'audit';

const DECISIONS = [
  { value: 'no_action', label: 'No action' },
  { value: 'warning', label: 'Warning' },
  { value: 'disqualify_attempt', label: 'Disqualify attempt' },
  { value: 'referred_to_committee', label: 'Refer to committee' },
  { value: 'other', label: 'Other' },
];

export function AdminInvigilation() {
  const queryClient = useQueryClient();
  const [tab, setTab] = useState<Tab>('incidents');
  const [seriousOnly, setSeriousOnly] = useState(true);
  const [openId, setOpenId] = useState<number | null>(null);
  const [decision, setDecision] = useState('warning');
  const [comments, setComments] = useState('');
  const [message, setMessage] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

  const incidentsQuery = useQuery({
    queryKey: ['admin-invigilation-incidents', seriousOnly],
    queryFn: () => invigilationAdminApi.incidents({ serious_only: seriousOnly }),
    enabled: tab === 'incidents',
  });

  const assignmentsQuery = useQuery({
    queryKey: ['admin-invigilation-assignments'],
    queryFn: () => invigilationAdminApi.assignments(),
    enabled: tab === 'assignments',
  });

  const auditQuery = useQuery({
    queryKey: ['admin-invigilation-audit'],
    queryFn: () => invigilationAdminApi.audit(),
    enabled: tab === 'audit',
  });

  const decideMutation = useMutation({
    mutationFn: (id: number) => invigilationAdminApi.decide(id, decision, comments),
    onSuccess: () => {
      setMessage({ type: 'success', text: 'Decision recorded. The creator and invigilator were notified.' });
      setComments('');
      queryClient.invalidateQueries({ queryKey: ['admin-invigilation-incidents'] });
      queryClient.invalidateQueries({ queryKey: ['admin-invigilation-audit'] });
    },
    onError: (error: unknown) => {
      setMessage({ type: 'error', text: error instanceof ApiError ? error.message : 'Could not record the decision.' });
    },
  });

  const incidents = incidentsQuery.data?.items ?? [];
  const openIncident: Incident | undefined = incidents.find((incident) => incident.id === openId);
  const assignments = assignmentsQuery.data?.items ?? [];
  const audit = auditQuery.data?.items ?? [];

  return (
    <div className="page">
      <div className="page-header">
        <h1>Invigilation oversight</h1>
        <p>Supervision assignments, serious incidents, disciplinary decisions and the audit trail.</p>
      </div>

      {message && (
        <div className={`notice-banner ${message.type === 'error' ? 'notice-danger' : 'notice-success'}`} style={{ marginBottom: '1.25rem' }}>
          {message.type === 'error' ? <AlertCircle size={18} /> : <CheckCircle2 size={18} />}
          <span>{message.text}</span>
        </div>
      )}

      <div style={{ display: 'flex', gap: '0.5rem', marginBottom: '1rem', flexWrap: 'wrap' }}>
        {(['incidents', 'assignments', 'audit'] as Tab[]).map((value) => (
          <button
            key={value}
            type="button"
            className={`button button-sm ${tab === value ? 'button-primary' : 'button-secondary'}`}
            onClick={() => setTab(value)}
          >
            {value === 'incidents' ? 'Incidents' : value === 'assignments' ? 'Assignments' : 'Audit trail'}
          </button>
        ))}
      </div>

      {tab === 'incidents' && (
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(360px, 1fr))', gap: '1.5rem' }}>
          <div className="card">
            <div className="card-header">
              <h2>Incident queue</h2>
              <label>
                <input type="checkbox" checked={seriousOnly} onChange={(event) => setSeriousOnly(event.target.checked)} />{' '}
                <small>Serious only</small>
              </label>
            </div>
            <div className="card-body">
              {incidentsQuery.isLoading ? (
                <div className="loading-block">Loading incidents…</div>
              ) : incidents.length === 0 ? (
                <div className="empty-state">
                  <strong>No incidents</strong>
                  <p>No incident matches this filter.</p>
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
                        {incident.exam_title} · {incident.severity} · {incident.status.replace(/_/g, ' ')}
                      </small>
                    </button>
                  ))}
                </div>
              )}
            </div>
          </div>

          <div className="card">
            <div className="card-header">
              <h2>Disciplinary decision</h2>
              {openIncident && <small>{openIncident.reference}</small>}
            </div>
            <div className="card-body">
              {!openIncident ? (
                <div className="empty-state">
                  <strong>Select an incident</strong>
                  <p>Open an incident to record the formal decision.</p>
                </div>
              ) : (
                <div>
                  <p>
                    <strong>Examination:</strong> {openIncident.exam_title}
                  </p>
                  <p>
                    <strong>Student:</strong> {openIncident.student?.name ?? 'Not linked'}
                  </p>
                  <p>
                    <strong>Invigilator:</strong> {openIncident.invigilator?.name ?? '—'}
                  </p>
                  <p>
                    <strong>Description:</strong> {openIncident.description}
                  </p>
                  <p>
                    <strong>Reported:</strong> {dateTime(openIncident.created_at)}
                  </p>

                  <div className="notice-banner notice-warning" style={{ marginBottom: '0.75rem' }}>
                    <ShieldAlert size={18} />
                    <span>A decision is recorded here only. It never edits a mark or a result automatically.</span>
                  </div>

                  <div className="form-group">
                    <label htmlFor="decision">Decision</label>
                    <select id="decision" className="select" value={decision} onChange={(event) => setDecision(event.target.value)}>
                      {DECISIONS.map((item) => (
                        <option key={item.value} value={item.value}>
                          {item.label}
                        </option>
                      ))}
                    </select>
                  </div>
                  <div className="form-group">
                    <label htmlFor="decision-comments">Reason and notes</label>
                    <textarea
                      id="decision-comments"
                      className="input"
                      rows={3}
                      value={comments}
                      onChange={(event) => setComments(event.target.value)}
                    />
                  </div>
                  <div className="form-actions">
                    <button
                      type="button"
                      className="button button-primary"
                      disabled={!comments || decideMutation.isPending}
                      onClick={() => decideMutation.mutate(openIncident.id)}
                    >
                      Record decision
                    </button>
                  </div>
                </div>
              )}
            </div>
          </div>
        </div>
      )}

      {tab === 'assignments' && (
        <div className="card">
          <div className="card-header">
            <h2>All supervision assignments</h2>
          </div>
          <div className="card-body">
            {assignmentsQuery.isLoading ? (
              <div className="loading-block">Loading assignments…</div>
            ) : assignments.length === 0 ? (
              <div className="empty-state">
                <strong>No assignments</strong>
                <p>No teacher is assigned to supervise an examination yet.</p>
              </div>
            ) : (
              <div style={{ overflowX: 'auto' }}>
                <table className="admin-table">
                  <thead>
                    <tr>
                      <th>Examination</th>
                      <th>Teacher</th>
                      <th>Role</th>
                      <th>Status</th>
                      <th>Report</th>
                      <th>Accepted</th>
                    </tr>
                  </thead>
                  <tbody>
                    {assignments.map((assignment) => (
                      <tr key={assignment.id}>
                        <td>{assignment.exam_title ?? `Exam #${assignment.exam_id}`}</td>
                        <td>{assignment.teacher?.name}</td>
                        <td>{assignment.role === 'lead' ? 'Lead' : 'Invigilator'}</td>
                        <td>{assignment.status}</td>
                        <td>{assignment.report_status ? assignment.report_status.replace(/_/g, ' ') : 'Not submitted'}</td>
                        <td>{dateTime(assignment.accepted_at)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        </div>
      )}

      {tab === 'audit' && (
        <div className="card">
          <div className="card-header">
            <h2>Supervision audit trail</h2>
          </div>
          <div className="card-body">
            {auditQuery.isLoading ? (
              <div className="loading-block">Loading audit log…</div>
            ) : audit.length === 0 ? (
              <div className="empty-state">
                <strong>No audit entries</strong>
                <p>Invigilation actions are recorded here.</p>
              </div>
            ) : (
              <div style={{ overflowX: 'auto' }}>
                <table className="admin-table">
                  <thead>
                    <tr>
                      <th>When</th>
                      <th>Actor</th>
                      <th>Action</th>
                      <th>Reference</th>
                      <th>Description</th>
                    </tr>
                  </thead>
                  <tbody>
                    {audit.map((entry) => (
                      <tr key={entry.id}>
                        <td>{dateTime(entry.created_at)}</td>
                        <td>{entry.actor ?? '—'}</td>
                        <td>{entry.activity_type.replace(/_/g, ' ')}</td>
                        <td>{entry.reference_id ?? '—'}</td>
                        <td>{entry.description ?? '—'}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        </div>
      )}
    </div>
  );
}
