import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { adminApi, adminExamApi } from '../../lib/endpoints';
import { ApiError } from '../../lib/api';
import { X, UserPlus, Loader2, AlertCircle } from 'lucide-react';

interface CreateUserModalProps {
  isOpen: boolean;
  onClose: () => void;
}

const EMPTY_FORM = {
  name: '',
  email: '',
  password: '',
  role: 'student',
  department_id: '',
  telegram_username: '',
};

/**
 * Password rules the backend enforces on account creation (verified against
 * /v1/register: min 8, upper + lower + number + special, and a matching
 * confirmation). Checking them here avoids a 422 that says nothing useful.
 */
const PASSWORD_RULES: { label: string; test: (value: string) => boolean }[] = [
  { label: 'At least 8 characters', test: (v) => v.length >= 8 },
  { label: 'An uppercase letter', test: (v) => /[A-Z]/.test(v) },
  { label: 'A lowercase letter', test: (v) => /[a-z]/.test(v) },
  { label: 'A number', test: (v) => /\d/.test(v) },
  { label: 'A special character', test: (v) => /[^A-Za-z0-9]/.test(v) },
];

export function CreateUserModal({ isOpen, onClose }: CreateUserModalProps) {
  const [formData, setFormData] = useState({ ...EMPTY_FORM });
  const [clientError, setClientError] = useState<string | null>(null);
  const queryClient = useQueryClient();

  const { data: rawDepts } = useQuery({
    queryKey: ['admin-departments-list'],
    queryFn: () => adminExamApi.departments(),
    staleTime: 5 * 60_000,
  });
  const departments: Array<{ id: number; name: string; college?: string | null }> = Array.isArray(rawDepts)
    ? rawDepts
    : ((rawDepts as any)?.items ?? []);

  const createUserMutation = useMutation({
    mutationFn: adminApi.createUser,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin-users'] });
      onClose();
      setFormData({ ...EMPTY_FORM });
      setClientError(null);
    },
  });

  if (!isOpen) return null;

  const apiError = createUserMutation.error instanceof ApiError ? createUserMutation.error : null;
  const fieldError = (field: string): string | undefined => apiError?.errors?.[field]?.[0];

  // Validation details are rendered next to their fields, so the banner only
  // carries the server's message when an error has no field of its own.
  const RENDERED_FIELDS = ['name', 'email', 'password', 'role', 'department_id', 'telegram_username'];
  const message = createUserMutation.error instanceof Error ? createUserMutation.error.message : null;
  const errorKeys = Object.keys(apiError?.errors ?? {});
  const unrenderedErrors = errorKeys.filter((key) => !RENDERED_FIELDS.includes(key));
  const serverError = message && (errorKeys.length === 0 || unrenderedErrors.length > 0) ? message : null;

  const unmetRules = PASSWORD_RULES.filter((rule) => !rule.test(formData.password));

  const update = (patch: Partial<typeof formData>) => {
    setFormData((prev) => ({ ...prev, ...patch }));
    setClientError(null);
    if (createUserMutation.error) createUserMutation.reset();
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (createUserMutation.isPending) return;

    if (unmetRules.length > 0) {
      setClientError(
        `The password must contain ${unmetRules
          .map((rule) => rule.label.charAt(0).toLowerCase() + rule.label.slice(1))
          .join(', ')}.`,
      );
      return;
    }

    setClientError(null);
    createUserMutation.mutate({
      name: formData.name.trim(),
      email: formData.email.trim(),
      password: formData.password,
      role: formData.role,
      telegram_username: formData.telegram_username.trim() || undefined,
      department_id: formData.department_id ? Number(formData.department_id) : undefined,
    });
  };

  const banner = clientError ?? serverError;

  return (
    <div className="modal-backdrop">
      <div className="create-user-modal">
        <div className="modal-header">
          <div className="modal-header-content">
            <div className="modal-icon">
              <UserPlus size={20} />
            </div>
            <h2>Create New User</h2>
          </div>
          <button className="modal-close" onClick={onClose}>
            <X size={18} />
          </button>
        </div>

        <form onSubmit={handleSubmit}>
          <div className="modal-body">
            {banner && (
              <div
                role="alert"
                data-testid="create-user-error"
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
                value={formData.name}
                onChange={(e) => update({ name: e.target.value })}
                placeholder="Enter full name"
                required
                data-testid="input-create-user-name"
              />
              {fieldError('name') && <small className="field-error">{fieldError('name')}</small>}
            </div>

            <div className="form-group">
              <label>Email Address</label>
              <input
                type="email"
                value={formData.email}
                onChange={(e) => update({ email: e.target.value })}
                placeholder="user@example.com"
                required
                data-testid="input-create-user-email"
              />
              {fieldError('email') && <small className="field-error">{fieldError('email')}</small>}
            </div>

            <div className="form-group">
              <label>Password</label>
              <input
                type="password"
                value={formData.password}
                onChange={(e) => update({ password: e.target.value })}
                placeholder="Create a strong password"
                required
                minLength={8}
                data-testid="input-create-user-password"
              />
              <ul
                style={{
                  listStyle: 'none',
                  padding: 0,
                  margin: '8px 0 0',
                  display: 'grid',
                  gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))',
                  gap: 4,
                  fontSize: 11,
                }}
              >
                {PASSWORD_RULES.map((rule) => {
                  const met = rule.test(formData.password);
                  return (
                    <li
                      key={rule.label}
                      style={{
                        color: met ? '#047857' : 'var(--text-muted)',
                        display: 'flex',
                        alignItems: 'center',
                        gap: 6,
                      }}
                    >
                      <span aria-hidden="true">{met ? '✓' : '•'}</span>
                      {rule.label}
                    </li>
                  );
                })}
              </ul>
              {fieldError('password') && (
                <small className="field-error">{fieldError('password')}</small>
              )}
            </div>

            <div className="form-group">
              <label>Role</label>
              <select
                value={formData.role}
                onChange={(e) => update({ role: e.target.value })}
                required
                data-testid="select-create-user-role"
              >
                <option value="student">Student</option>
                <option value="teacher">Teacher</option>
                <option value="admin">Admin</option>
                <option value="encoder">Encoder</option>
              </select>
              {fieldError('role') && <small className="field-error">{fieldError('role')}</small>}
            </div>

            <div className="form-group">
              <label>Department</label>
              <select
                value={formData.department_id}
                onChange={(e) => update({ department_id: e.target.value })}
                data-testid="select-create-user-department"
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
                value={formData.telegram_username}
                onChange={(e) => update({ telegram_username: e.target.value })}
                placeholder="@username (optional)"
                data-testid="input-create-user-telegram"
              />
              {fieldError('telegram_username') && (
                <small className="field-error">{fieldError('telegram_username')}</small>
              )}
            </div>
          </div>

          <div className="modal-footer">
            <button type="button" className="button button-secondary" onClick={onClose}>
              Cancel
            </button>
            <button
              type="submit"
              className="button button-primary"
              disabled={createUserMutation.isPending}
              data-testid="button-create-user"
            >
              {createUserMutation.isPending ? (
                <>
                  <Loader2 size={16} style={{ animation: 'spin 1s linear infinite' }} />
                  Creating...
                </>
              ) : (
                <>
                  <UserPlus size={16} />
                  Create User
                </>
              )}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
