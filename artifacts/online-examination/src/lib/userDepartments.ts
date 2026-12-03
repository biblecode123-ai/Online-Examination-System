/**
 * Department resolution for user rows.
 *
 * `/v1/admin/users` and `/v1/teacher/departments/{id}/students` do not agree on
 * how a student's department is expressed (`department_id`, `dept_id`, a
 * `department_detail` object, or a plain `department` name), so every screen
 * that scopes students by department resolves it the same way here.
 */
import type { DepartmentStudent, User } from './types';

type DepartmentAware = Pick<User, 'department_id' | 'dept_id' | 'department_detail' | 'department'>;

/** The department id on a user row, or null when the row does not say. */
export function userDepartmentId(user: DepartmentAware): number | null {
  if (user.department_id != null) return Number(user.department_id);
  if (user.dept_id != null) return Number(user.dept_id);
  if (user.department_detail?.id != null) return Number(user.department_detail.id);
  return null;
}

/** The department name on a user row, or an empty string. */
export function userDepartmentName(user: DepartmentAware): string {
  if (user.department_detail?.name) return user.department_detail.name;
  const raw = user.department as unknown;
  if (typeof raw === 'string' && raw.trim()) return raw.trim();
  if (raw && typeof raw === 'object' && typeof (raw as { name?: unknown }).name === 'string') {
    return String((raw as { name: string }).name);
  }
  return '';
}

/**
 * True when the row belongs to the given department. A known id decides; a row
 * that only carries a name is matched case-insensitively. A row with no
 * department information cannot be proven to match, so it is excluded — the
 * filter has to mean "only this department".
 */
export function isUserInDepartment(
  user: DepartmentAware,
  departmentId: number,
  departmentName?: string | null,
): boolean {
  const id = userDepartmentId(user);
  if (id != null) return id === departmentId;

  const name = userDepartmentName(user).toLowerCase();
  const wanted = (departmentName ?? '').trim().toLowerCase();
  if (!name || !wanted) return false;
  return name.includes(wanted) || wanted.includes(name);
}

/** Same rule for the department-student picker rows. */
export function isStudentInDepartment(
  student: DepartmentStudent,
  departmentId: number,
): boolean {
  if (student.department_id == null) return true;
  return Number(student.department_id) === departmentId;
}
