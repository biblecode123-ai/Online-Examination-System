import { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertCircle, CheckCircle2, Search, ShieldAlert, Star, Trash2, UserPlus } from 'lucide-react';
import { teachingInvigilationApi, type AssignmentStatus } from '../../lib/invigilator';
import { adminExamApi } from '../../lib/endpoints';
import { ApiError } from '../../lib/api';
import { useAuth } from '../../lib/auth';

const statusLabel: Record<AssignmentStatus, string> = {
  pending: 'Pending',
  accepted: 'Accepted',
  declined: 'Declined',
  reassigned: 'Reassigned',
  cancelled: 'Cancelled',
  completed: 'Completed',
};

export function TeacherInvigilators() {
  const queryClient = useQueryClient();
  const { user } = useAuth();
  const isAdmin = user?.role_slug === 'admin';

  const [examId, setExamId] = useState<number | null>(null);
  const [search, setSearch] = useState('');
  const [departmentId, setDepartmentId] = useState<number | null>(null);
  const [selected, setSelected] = useState<number[]>([]);
  const [leadId, setLeadId] = useState<number | null>(null);
  const [overrideConflicts, setOverrideConflicts] = useState(false);
  const [message, setMessage] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

  const examsQuery = useQuery({ queryKey: ['teaching-invigilation-exams'], queryFn: () => teachingInvigilationApi.exams() });
  const departmentsQuery = useQuery({
    queryKey: ['departments-list-all'],
    queryFn: ({ signal }) => adminExamApi.exitExamDepartments(signal),
    staleTime: 5 * 60_000,
  });

  const teachersQuery = useQuery({
    queryKey: ['invigilation-teachers', examId, search, departmentId],
    queryFn: () =>
      teachingInvigilationApi.teachers({
        exam_id: examId ?? undefined,
        q: search.trim() || undefined,
        department_id: departmentId ?? undefined,
      }),
    enabled: Boolean(examId),
  });

  const assignmentsQuery = useQuery({
    queryKey: ['invigilation-assignments', examId],
    queryFn: () => teachingInvigilationApi.assignments(examId as number),
    enabled: Boolean(examId),
  });

  const exams = examsQuery.data?.items ?? [];
  const selectedExam = useMemo(() => exams.find((exam) => exam.id === examId), [exams, examId]);
  const teachers = teachersQuery.data?.items ?? [];
  const assignments = assignmentsQuery.data?.items ?? [];

  const conflictTeachers = teachers.filter((teacher) => teacher.conflicts.length > 0);

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: ['invigilation-assignments', examId] });
    queryClient.invalidateQueries({ queryKey: ['invigilation-teachers', examId] });
    queryClient.invalidateQueries({ queryKey: ['teaching-invigilation-exams'] });
  };

  const assignMutation = useMutation({
    mutationFn: () =>
      teachingInvigilationApi.assign(examId as number, {
        invigilator_ids: selected,
        lead_id: leadId,
        override_conflicts: overrideConflicts,
      }),
    onSuccess: () => {
      setMessage({ type: 'success', text: 'Invigilators assigned. They were notified.' });
      setSelected([]);
      refresh();
    },
    onError: (error: unknown) => {
      if (error instanceof ApiError && error.errors?.conflicts) {
        setMessage({
          type: 'error',
          text: 'Schedule conflict detected. Remove the conflicting teacher, or ask an administrator to override.',
        });
        return;
      }
      setMessage({ type: 'error', text: error instanceof ApiError ? error.message : 'Could not assign invigilators.' });
    },
  });

  const removeMutation = useMutation({
    mutationFn: (teacherId: number) => teachingInvigilationApi.removeAssignment(examId as number, teacherId),
    onSuccess: () => {
      setMessage({ type: 'success', text: 'Assignment removed. The teacher was notified.' });
      refresh();
    },
    onError: (error: unknown) => {
      setMessage({ type: 'error', text: error instanceof ApiError ? error.message : 'Could not remove the assignment.' });
    },
  });

  const leadMutation = useMutation({
    mutationFn: (teacherId: number) =>
      teachingInvigilationApi.updateAssignment(examId as number, teacherId, { role: 'lead' }),
    onSuccess: () => {
      setMessage({ type: 'success', text: 'Lead invigilator updated.' });
      refresh();
    },
    onError: (error: unknown) => {
      setMessage({ type: 'error', text: error instanceof ApiError ? error.message : 'Could not set the lead invigilator.' });
    },
  });

  const toggleTeacher = (id: number) => {
    setSelected((previous) => {
      const next = previous.includes(id) ? previous.filter((value) => value !== id) : [...previous, id];
      if (leadId && !next.includes(leadId)) setLeadId(null);
      return next;
    });
  };

  return (
    <div className="page">
      <div className="page-header">
        <h1>Invigilator assignment</h1>
        <p>Assign other teachers to supervise your examination. You stay responsible for questions, marking and results.</p>
      </div>

      {message && (
        <div className={`notice-banner ${message.type === 'error' ? 'notice-danger' : 'notice-success'}`} style={{ marginBottom: '1.25rem' }}>
          {message.type === 'error' ? <AlertCircle size={18} /> : <CheckCircle2 size={18} />}
          <span>{message.text}</span>
        </div>
      )}

      <div className="card" style={{ marginBottom: '1.5rem' }}>
        <div className="card-header">
          <h2>Select examination</h2>
        </div>
        <div className="card-body">
          <select
            className="select"
            aria-label="Examination"
            value={examId ?? ''}
            onChange={(event) => {
              const value = event.target.value ? Number(event.target.value) : null;
              setExamId(value);
              setSelected([]);
              setLeadId(null);
              setMessage(null);
            }}
          >
            <option value="">-- Choose an examination --</option>
            {exams.map((exam) => (
              <option key={exam.id} value={exam.id}>
                {exam.exam_title} ({exam.invigilators_count} invigilators)
              </option>
            ))}
          </select>
          {selectedExam && (
            <p style={{ marginTop: '0.75rem' }}>
              <small>
                {selectedExam.department?.name ?? 'No department'} · {selectedExam.students_count ?? 0} students ·{' '}
                {selectedExam.lifecycle_status ?? 'no lifecycle status'}
              </small>
            </p>
          )}
        </div>
      </div>

      {examId && (
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(340px, 1fr))', gap: '1.5rem' }}>
          <div className="card">
            <div className="card-header">
              <h2>Find teachers</h2>
            </div>
            <div className="card-body">
              <div className="form-row" style={{ display: 'flex', gap: '0.75rem', flexWrap: 'wrap' }}>
                <div className="form-group" style={{ flex: 2, minWidth: '200px' }}>
                  <label htmlFor="teacher-search">Search by name, email or teacher ID</label>
                  <div style={{ display: 'flex', alignItems: 'center', gap: '0.4rem' }}>
                    <Search size={16} />
                    <input
                      id="teacher-search"
                      className="input"
                      type="text"
                      value={search}
                      onChange={(event) => setSearch(event.target.value)}
                      placeholder="e.g. Abebe or 42"
                    />
                  </div>
                </div>
                <div className="form-group" style={{ flex: 1, minWidth: '160px' }}>
                  <label htmlFor="teacher-department">Department</label>
                  <select
                    id="teacher-department"
                    className="select"
                    value={departmentId ?? ''}
                    onChange={(event) => setDepartmentId(event.target.value ? Number(event.target.value) : null)}
                  >
                    <option value="">All departments</option>
                    {(departmentsQuery.data ?? []).map((department) => (
                      <option key={department.id} value={department.id}>
                        {department.name}
                      </option>
                    ))}
                  </select>
                </div>
              </div>

              {teachersQuery.isLoading ? (
                <div className="loading-block">Loading teachers…</div>
              ) : teachers.length === 0 ? (
                <div className="empty-state">
                  <strong>No teachers found</strong>
                  <p>Change the search or department filter.</p>
                </div>
              ) : (
                <div style={{ display: 'grid', gap: '0.5rem', maxHeight: '420px', overflowY: 'auto' }}>
                  {teachers.map((teacher) => {
                    const isSelected = selected.includes(teacher.id);
                    return (
                      <div
                        key={teacher.id}
                        className="dept-item-card"
                        style={{ display: 'flex', alignItems: 'center', gap: '0.65rem' }}
                      >
                        <input
                          type="checkbox"
                          aria-label={`Select ${teacher.name}`}
                          checked={isSelected}
                          disabled={teacher.is_creator}
                          onChange={() => toggleTeacher(teacher.id)}
                        />
                        <div style={{ flex: 1 }}>
                          <strong>{teacher.name}</strong>
                          <br />
                          <small>
                            {teacher.email} · ID {teacher.staff_id}
                          </small>
                          {teacher.is_creator && (
                            <div>
                              <small>
                                <ShieldAlert size={13} /> Examination creator: cannot invigilate their own exam.
                              </small>
                            </div>
                          )}
                          {teacher.conflicts.length > 0 && (
                            <div>
                              <small>
                                <ShieldAlert size={13} /> Overlaps with {teacher.conflicts.map((c) => c.exam_title).join(', ')}
                              </small>
                            </div>
                          )}
                          {teacher.assignment_status && (
                            <div>
                              <small>Already assigned: {statusLabel[teacher.assignment_status]}</small>
                            </div>
                          )}
                        </div>
                        {isSelected && (
                          <label style={{ display: 'flex', alignItems: 'center', gap: '0.25rem' }}>
                            <input
                              type="radio"
                              name="lead"
                              checked={leadId === teacher.id}
                              onChange={() => setLeadId(teacher.id)}
                            />
                            <small>Lead</small>
                          </label>
                        )}
                      </div>
                    );
                  })}
                </div>
              )}

              {conflictTeachers.length > 0 && isAdmin && (
                <div className="notice-banner notice-warning" style={{ marginTop: '1rem' }}>
                  <ShieldAlert size={18} />
                  <label>
                    <input
                      type="checkbox"
                      checked={overrideConflicts}
                      onChange={(event) => setOverrideConflicts(event.target.checked)}
                    />{' '}
                    Override schedule conflicts (administrator only)
                  </label>
                </div>
              )}

              <div className="form-actions" style={{ marginTop: '1rem' }}>
                <button
                  type="button"
                  className="button button-primary"
                  disabled={selected.length === 0 || assignMutation.isPending}
                  onClick={() => assignMutation.mutate()}
                >
                  <UserPlus size={15} /> Assign {selected.length > 0 ? `${selected.length} invigilator(s)` : 'invigilators'}
                </button>
              </div>
            </div>
          </div>

          <div className="card">
            <div className="card-header">
              <h2>Assigned invigilators</h2>
            </div>
            <div className="card-body">
              {assignmentsQuery.isLoading ? (
                <div className="loading-block">Loading assignments…</div>
              ) : assignments.length === 0 ? (
                <div className="empty-state">
                  <strong>No invigilators assigned</strong>
                  <p>Select teachers on the left and assign them.</p>
                </div>
              ) : (
                <div style={{ overflowX: 'auto' }}>
                  <table className="admin-table">
                    <thead>
                      <tr>
                        <th>Teacher</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Report</th>
                        <th>Actions</th>
                      </tr>
                    </thead>
                    <tbody>
                      {assignments.map((assignment) => (
                        <tr key={assignment.id}>
                          <td>
                            <strong>{assignment.teacher?.name}</strong>
                            <br />
                            <small>{assignment.teacher?.email}</small>
                          </td>
                          <td>{assignment.role === 'lead' ? 'Lead' : 'Invigilator'}</td>
                          <td>{statusLabel[assignment.status]}</td>
                          <td>{assignment.report ? assignment.report.status.replace(/_/g, ' ') : 'Not submitted'}</td>
                          <td>
                            <div style={{ display: 'flex', gap: '0.35rem' }}>
                              {assignment.role !== 'lead' && (
                                <button
                                  type="button"
                                  className="button button-secondary button-sm"
                                  title="Set as lead invigilator"
                                  onClick={() => assignment.teacher && leadMutation.mutate(assignment.teacher.id)}
                                >
                                  <Star size={14} />
                                </button>
                              )}
                              <button
                                type="button"
                                className="button button-danger button-sm"
                                title="Remove assignment"
                                onClick={() => assignment.teacher && removeMutation.mutate(assignment.teacher.id)}
                              >
                                <Trash2 size={14} />
                              </button>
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
      )}
    </div>
  );
}
