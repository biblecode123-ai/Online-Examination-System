import { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckSquare, Search, Square, UserMinus, UserPlus, Users } from 'lucide-react';
import { adminExamApi } from '../../../lib/endpoints';
import { isStudentInDepartment } from '../../../lib/userDepartments';
import { ConfirmDialog, EmptyState, ErrorBox, LoadingBlock, Status } from '../../../components/shell';
import type { AdminRealExam, DepartmentStudent, ExamAssignmentRow } from '../../../lib/types';

/**
 * Student assignment — department-scoped picker against real backend data.
 * Removal is only offered while the exam has not started (the server refuses
 * unassignment afterwards as well).
 */
export function AssignTab({ exam }: { exam: AdminRealExam }) {
  const queryClient = useQueryClient();
  const [search, setSearch] = useState('');
  const [selected, setSelected] = useState<Set<number>>(new Set());
  const [removing, setRemoving] = useState<ExamAssignmentRow | null>(null);

  const started = Boolean(exam.started_at && exam.started_at !== 'null');

  // Every department this exam was created for — an exam with several target
  // departments must accept students from all of them.
  const targetDepartmentIds = useMemo(() => {
    const ids = new Set<number>();
    if (exam.department_id != null) ids.add(Number(exam.department_id));
    for (const id of exam.department_ids ?? []) ids.add(Number(id));
    for (const dept of exam.departments ?? []) {
      if (dept?.id != null) ids.add(Number(dept.id));
    }
    return [...ids].filter((id) => Number.isFinite(id) && id > 0);
  }, [exam.department_id, exam.department_ids, exam.departments]);

  const assignedQuery = useQuery({
    queryKey: ['admin-exam-assigned', exam.id],
    queryFn: ({ signal }) => adminExamApi.listAssigned(exam.id, 1, signal),
    staleTime: 10_000,
  });

  const departmentsQuery = useQuery({
    queryKey: ['admin-exams', 'departments'],
    queryFn: ({ signal }) => adminExamApi.exitExamDepartments(signal),
    staleTime: 5 * 60_000,
  });

  const targetDepartmentNames = useMemo(() => {
    const byId = new Map((departmentsQuery.data ?? []).map((dept) => [dept.id, dept.name]));
    return targetDepartmentIds.map((id) => byId.get(id) ?? `Department #${id}`);
  }, [departmentsQuery.data, targetDepartmentIds]);

  // Candidates come only from the exam's target departments, merged and
  // de-duplicated because one student can appear in more than one list.
  const deptStudentsQuery = useQuery({
    queryKey: ['admin-exam-dept-students', exam.id, targetDepartmentIds, search],
    queryFn: async ({ signal }) => {
      const collected: DepartmentStudent[] = [];
      let total = 0;
      for (const departmentId of targetDepartmentIds) {
        const page = await adminExamApi.departmentStudents(
          departmentId,
          { search: search.trim() || undefined, per_page: 50 },
          signal,
        );
        total += page.total;
        for (const student of page.items) {
          if (isStudentInDepartment(student, departmentId)) collected.push(student);
        }
      }
      const seen = new Set<number>();
      const items = collected.filter((student) => {
        if (seen.has(student.id)) return false;
        seen.add(student.id);
        return true;
      });
      return { items, total };
    },
    enabled: targetDepartmentIds.length > 0,
    staleTime: 15_000,
  });

  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: ['admin-exam-assigned', exam.id] });
    queryClient.invalidateQueries({ queryKey: ['admin-exam-detail', exam.id] });
    queryClient.invalidateQueries({ queryKey: ['admin-exams'] });
  };

  const assignMutation = useMutation({
    mutationFn: (ids: number[]) => adminExamApi.assignStudents(exam.id, ids),
    onSuccess: () => {
      setSelected(new Set());
      invalidate();
    },
  });

  const unassignMutation = useMutation({
    mutationFn: (studentId: number) => adminExamApi.unassignStudent(exam.id, studentId),
    onSuccess: () => {
      setRemoving(null);
      invalidate();
    },
  });

  const assigned = assignedQuery.data?.items ?? [];
  const assignedIds = useMemo(
    () => new Set(assigned.map((row) => row.student_id)),
    [assigned],
  );
  const candidates = (deptStudentsQuery.data?.items ?? []).filter(
    (student) => !assignedIds.has(student.id),
  );
  const allSelected = candidates.length > 0 && candidates.every((s) => selected.has(s.id));

  const toggle = (id: number) => {
    setSelected((prev) => {
      const next = new Set(prev);
      if (next.has(id)) next.delete(id);
      else next.add(id);
      return next;
    });
  };

  const toggleAll = () => {
    setSelected(allSelected ? new Set() : new Set(candidates.map((s) => s.id)));
  };

  if (targetDepartmentIds.length === 0) {
    return (
      <div className="card">
        <div className="card-body">
          <EmptyState
            icon={<Users size={26} />}
            title="No target department"
            description="Set a target department on the Overview tab before assigning students."
          />
        </div>
      </div>
    );
  }

  return (
    <div className="assign-grid">
      <div className="card">
        <div className="card-header">
          <div>
            <h2>Eligible students</h2>
            <small className="text-muted" data-testid="eligible-scope">
              {(deptStudentsQuery.data?.total ?? 0)} in{' '}
              {targetDepartmentNames.join(', ')}
              {assigned.length > 0 && ` · ${assigned.length} already assigned`}
            </small>
          </div>
        </div>
        <div className="card-body">
          <small className="field-hint" data-testid="assign-scope-hint">
            Only students in this exam&apos;s target department
            {targetDepartmentIds.length > 1 ? 's' : ''} can be assigned.
          </small>
          <div className="search-bar">
            <Search size={16} />
            <input
              type="search"
              placeholder="Search students…"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              aria-label="Search students"
              data-testid="input-search-students"
            />
          </div>

          <ErrorBox
            error={deptStudentsQuery.error}
            onRetry={() => void deptStudentsQuery.refetch()}
            testId="dept-students-error"
          />

          {deptStudentsQuery.isLoading ? (
            <LoadingBlock label="Loading students…" />
          ) : candidates.length === 0 ? (
            <EmptyState
              icon={<Users size={24} />}
              title="No students available"
              description={
                assigned.length > 0
                  ? 'Every eligible student is already assigned.'
                  : search.trim()
                    ? 'No student in the exam\u2019s target department matches that search.'
                    : 'The exam\u2019s target department has no active students.'
              }
            />
          ) : (
            <>
              <label className="checkbox-line select-all-line">
                <input type="checkbox" checked={allSelected} onChange={toggleAll} data-testid="checkbox-select-all" />
                Select all eligible ({candidates.length})
              </label>
              <ul className="student-picker" data-testid="list-candidates">
                {candidates.map((student) => (
                  <li key={student.id}>
                    <label className="checkbox-line">
                      <input
                        type="checkbox"
                        checked={selected.has(student.id)}
                        onChange={() => toggle(student.id)}
                        data-testid={`checkbox-student-${student.id}`}
                      />
                      <span>
                        <strong>{student.name}</strong>
                        <small>{student.email}</small>
                      </span>
                    </label>
                    {student.is_active === false && <Status tone="red">Inactive</Status>}
                  </li>
                ))}
              </ul>
              <div className="form-actions">
                <span className="text-muted" data-testid="selection-count">
                  {selected.size} selected
                </span>
                <button
                  type="button"
                  className="button button-primary"
                  disabled={selected.size === 0 || assignMutation.isPending}
                  onClick={() => assignMutation.mutate([...selected])}
                  data-testid="button-assign-students"
                >
                  <UserPlus size={15} />
                  {assignMutation.isPending ? 'Assigning…' : `Assign ${selected.size || ''} student${selected.size === 1 ? '' : 's'}`}
                </button>
              </div>
            </>
          )}
          <ErrorBox error={assignMutation.error} testId="assign-error" />
          {assignMutation.isSuccess && (
            <small className="field-hint success-hint" data-testid="assign-success">
              {assignMutation.data.total_assigned} student(s) assigned
              {assignMutation.data.skipped?.length ? `, ${assignMutation.data.skipped.length} skipped` : ''}.
            </small>
          )}
        </div>
      </div>

      <div className="card">
        <div className="card-header">
          <div>
            <h2>Assigned students</h2>
            <small className="text-muted" data-testid="assigned-count">
              {assigned.length} assigned
            </small>
          </div>
        </div>
        <div className="card-body">
          {started && (
            <small className="field-hint">
              The exam has started — assignments are locked (the server enforces this too).
            </small>
          )}
          <ErrorBox
            error={assignedQuery.error}
            onRetry={() => void assignedQuery.refetch()}
            testId="assigned-error"
          />
          {assignedQuery.isLoading ? (
            <LoadingBlock label="Loading assignments…" />
          ) : assigned.length === 0 ? (
            <EmptyState
              icon={<CheckSquare size={24} />}
              title="Nobody assigned yet"
              description="Pick eligible students on the left and assign them in bulk."
            />
          ) : (
            <ul className="student-picker" data-testid="list-assigned">
              {assigned.map((row) => (
                <li key={row.id}>
                  <span>
                    <strong>{row.student?.name ?? `Student #${row.student_id}`}</strong>
                    <small>{row.student?.email ?? ''}</small>
                  </span>
                  <Status tone={row.is_active === false ? 'red' : 'green'}>
                    {row.is_active === false ? 'Inactive' : 'Assigned'}
                  </Status>
                  <button
                    type="button"
                    className="icon-button icon-button-danger"
                    title="Remove assignment"
                    disabled={started || unassignMutation.isPending}
                    onClick={() => setRemoving(row)}
                    data-testid={`button-unassign-${row.student_id}`}
                  >
                    <UserMinus size={14} />
                  </button>
                </li>
              ))}
            </ul>
          )}
          <ErrorBox error={unassignMutation.error} testId="unassign-error" />
        </div>
      </div>

      <ConfirmDialog
        open={removing !== null}
        title="Remove this assignment?"
        message={
          <>
            <strong>{removing?.student?.name ?? `Student #${removing?.student_id}`}</strong> will
            lose access to this exam. You can assign them again before the exam starts.
          </>
        }
        confirmLabel="Remove"
        tone="danger"
        busy={unassignMutation.isPending}
        onCancel={() => setRemoving(null)}
        onConfirm={() => removing && unassignMutation.mutate(removing.student_id)}
        testId="dialog-unassign"
      />
    </div>
  );
}
