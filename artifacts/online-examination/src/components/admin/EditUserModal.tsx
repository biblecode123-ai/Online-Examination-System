import { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { adminApi, adminExamApi } from '../../lib/endpoints';
import { ApiError } from '../../lib/api';
import { X, UserCog, Loader2, AlertCircle } from 'lucide-react';
import type { User } from '../../lib/types';

interface EditUserModalProps {
  user: User | null;
  onClose: () => void;
}

interface EditForm {
  name: string;
  email: string;
  role: string;
  department_id: string;
  telegram_username: string;
  password: string;
}

const EMPTY_FORM: EditForm = {
  name: '',
  email: '',
  role: 'student',
  department_id: '',
  telegram_username: '',
  password: '',
};

/** Fill the form from the row that was clicked. */
function formFromUser(user: User): EditForm {
  return {
    name: user.name ?? '',
    email: user.email ?? '',
    role: user.role_slug || (user.role ? String(user.role).toLowerCase() : 'student'),
    department_id:
      user.department_id != null
        ? String(user.department_id)
        : user.department_detail?.id != null
          ? String(user.department_detail.id)
          : '',
    telegram_username: '',
    password: '',
  };
}

/**
 * Edit an existing account (name, email, role, department, Telegram handle,
 * and an optional new password). Saves through PUT /v1/users/{id}; the
 * Accounts list is refreshed on success.
 */
export function EditUserModal({ user, onClose }: EditUserModalProps) {
  const [form, setForm] = useState<EditForm>(EMPTY_FORM);
  const [clientError, setClientError] = useState<string | null>(null);
  const queryClient = useQueryClient();

  useEffect(() => {
    if (user) {
      setForm(formFromUser(user));
      setClientError(null);
    }
  }, [user]);

  const { data: rawDepts } = useQuery({
    queryKey: ['admin-departments-list'],
    queryFn: () => adminExamApi.departments(),
    staleTime: 5 * 60_000,
    enabled: user != null,
  });
  const departments: Array<{ id: number; name: string; college?: string | null }> = Array.isArray(rawDepts)
    ? rawDepts
    : ((rawDepts as any)?.items ?? []);

  const updateMutation = useMutation({
    mutationFn: (payload: Parameters<typeof adminApi.updateUser>[1]) =>
      adminApi.updateUser(user!.id, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin-users'] });
      queryClient.invalidateQueries({ queryKey: ['admin-user-stats'] });
      onClose();
    },
  });

  if (!user) return null;

  const apiError = updateMutation.error instanceof ApiError ? updateMutation.error : null;
  const fieldError = (field: string): string | undefined => apiError?.errors?.[field]?.[0];

  const RENDERED_FIELDS = ['name', 'email', 'password', 'role', 'department_id', 'telegram_username'];
  const message = updateMutation.error instanceof Error ? updateMutation.error.message : null;
  const errorKeys = Object.keys(apiError?.errors ?? {});
  const unrenderedErrors = errorKeys.filter((key) => !RENDERED_FIELDS.includes(key));
  const serverError = message && (errorKeys.length === 0 || unrenderedErrors.length > 0) ? message : null;
  const banner = clientError ?? serverError;

  const update = (patch: Partial<EditForm>) => {
    setForm((prev) => ({ ...prev, ...patch }));
    setClientError(null);
    if (updateMutation.error) updateMutation.reset();
  };

  const handleSubmit = (event: React.FormEvent) => {
    event.preventDefault();
    if (updateMutation.isPending) return;

    if (!form.name.trim()) {
      setClientError('Enter the full name.');
      return;
    }
    if (!form.email.trim()) {
      setClientError('Enter the email address.');
      return;
    }
    if (form.password && form.password.length < 8) {
      setClientError('The new password must have at least 8 characters.');
      return;
    }

    setClientError(null);
    updateMutation.mutate({
      name: form.name,
      email: form.email,
      role: form.role,
      telegram_username: form.telegram_username || undefined,
      department_id: form.department_id ? Number(form.department_id) : null,
      ...(form.password ? { password: form.password } : {}),
    });
  };

  return (
    <div className="modal-backdrop">
      <div className="create-user-modal">
        <div className="modal-header">
          <div className="modal-header-content">
            <div className="modal-icon">
              <UserCog size={20} />
            </div>
            <h2>Edit User</h2>
          </div>
          <button className="modal-close" onClick={onClose} aria-label="Close">
            <X size={18} />
          </button>
        </div>

        <form onSubmit={handleSubmit}>
          <div className="modal-body">
            {banner && (
              <div
                role="alert"
                data-testid="edit-user-error"
                style={{
                  display: 'flex',
                  alignItems: 'flex-start',
                  gap: 10,
                  padding: '12px 14px',
                  borderRadius: 8,
                  background: '#fef2f2',
                  border: '1px solid #fecaca',
                  color: '#991b1b',
                  marginBottom: 16,
                  fontSize: 13,
                }}
              >
                <AlertCircle size={18} style={{ flexShrink: 0 }} />
                <span>{banner}</span>
              </div>
            )}

            <div className="form-group">
              <label>Full Name</label>
              <input
                type="text"
                value={form.name}
                onChange={(event) => update({ name: event.target.value })}
                required
                data-testid="input-edit-user-name"
              />
              {fieldError('name') && <small className="field-error">{fieldError('name')}</small>}
            </div>

            <div className="form-group">
              <label>Email Address</label>
              <input
                type="email"
                value={form.email}
                onChange={(event) => update({ email: event.target.value })}
                required
                data-testid="input-edit-user-email"
              />
              {fieldError('email') && <small className="field-error">{fieldError('email')}</small>}
            </div>

            <div className="form-group">
              <label>Role</label>
              <select
                value={form.role}
                onChange={(event) => update({ role: event.target.value })}
                required
                data-testid="select-edit-user-role"
              >
                <option value="student">Student</option>
                <option value="teacher">Teacher</option>
                <option value="admin">Admin</option>
                <option value="encoder">Encoder</option>
                <option value="promoter">Promoter</option>
              </select>
              {fieldError('role') && <small className="field-error">{fieldError('role')}</small>}
            </div>

            <div className="form-group">
              <label>Department</label>
              <select
                value={form.department_id}
                onChange={(event) => update({ department_id: event.target.value })}
                data-testid="select-edit-user-department"
              >
                <option value="">None</option>
                {departments.map((department) => (
                  <option key={department.id} value={department.id}>
                    {department.name}
                  </option>
                ))}
              </select>
              {fieldError('department_id') && (
                <small className="field-error">{fieldError('department_id')}</small>
              )}
            </div>

            <div className="form-group">
              <label>Telegram Username</label>
              <input
                type="text"
                value={form.telegram_username}
                onChange={(event) => update({ telegram_username: event.target.value })}
                placeholder="@username (optional)"
                data-testid="input-edit-user-telegram"
              />
              {fieldError('telegram_username') && (
                <small className="field-error">{fieldError('telegram_username')}</small>
              )}
            </div>

            <div className="form-group">
              <label>New Password</label>
              <input
                type="password"
                value={form.password}
                onChange={(event) => update({ password: event.target.value })}
                placeholder="Leave blank to keep the current password"
                autoComplete="new-password"
                data-testid="input-edit-user-password"
              />
              {fieldError('password') && <small className="field-error">{fieldError('password')}</small>}
            </div>
          </div>

          <div className="modal-footer">
            <button type="button" className="button button-secondary" onClick={onClose}>
              Cancel
            </button>
            <button
              type="submit"
              className="button button-primary"
              disabled={updateMutation.isPending}
              data-testid="button-save-user"
            >
              {updateMutation.isPending ? (
                <>
                  <Loader2 size={16} style={{ animation: 'spin 1s linear infinite' }} />
                  Saving...
                </>
              ) : (
                <>
                  <UserCog size={16} />
                  Save changes
                </>
              )}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
