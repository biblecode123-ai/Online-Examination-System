import { useState, useMemo } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { adminApi, adminExamApi } from '../../lib/endpoints';
import { UserPlus, Edit, Trash2, Power, PowerOff, Search, Upload, Users, Shield, Filter } from 'lucide-react';
import { CreateUserModal } from '../../components/admin/CreateUserModal';
import { EditUserModal } from '../../components/admin/EditUserModal';
import { BulkImportModal } from '../../components/admin/BulkImportModal';
import { isUserInDepartment } from '../../lib/userDepartments';
import type { User } from '../../lib/types';

/** Rows per page on the Accounts table. */
const USERS_PER_PAGE = 5;

const ROLE_TABS = [
  { value: '', label: 'All roles' },
  { value: 'student', label: 'Students' },
  { value: 'teacher', label: 'Teachers' },
  { value: 'admin', label: 'Admins' },
  { value: 'encoder', label: 'Encoders' },
] as const;

export function AdminUsers() {
  const [search, setSearch] = useState('');
  const [roleFilter, setRoleFilter] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [departmentFilter, setDepartmentFilter] = useState<number | null>(null);
  const [page, setPage] = useState(1);
  const [showCreateModal, setShowCreateModal] = useState(false);
  const [showBulkImportModal, setShowBulkImportModal] = useState(false);
  const [editTarget, setEditTarget] = useState<User | null>(null);
  const queryClient = useQueryClient();

  // Departments are read first: the user query needs their names to resolve a
  // department filter locally (the server ignores `department_id`).
  const { data: departmentsData, isLoading: departmentsLoading, error: departmentsError } = useQuery({
    queryKey: ['admin-departments-list'],
    queryFn: () => adminExamApi.departments(),
    staleTime: 5 * 60_000,
  });

  const departments: Array<{ id: number; name: string; college?: string | null }> = useMemo(() => {
    if (Array.isArray(departmentsData)) return departmentsData;
    if (departmentsData && Array.isArray((departmentsData as any).items)) return (departmentsData as any).items;
    return [];
  }, [departmentsData]);

  const { data: users, isLoading } = useQuery({
    queryKey: ['admin-users', page, roleFilter, statusFilter, departmentFilter, search, departments.length],
    queryFn: async () => {
      const params = {
        page,
        perPage: USERS_PER_PAGE,
        search: search.trim() || undefined,
        role: roleFilter || undefined,
        department_id: departmentFilter ?? undefined,
        active: statusFilter === 'active' ? true : statusFilter === 'inactive' ? false : undefined,
      };

      if (!departmentFilter) return adminApi.listUsers(params);

      // A department filter must cover the whole result set, not just the
      // visible page: the server may ignore `department_id`, so every page is
      // read and narrowed locally below.
      const first = await adminApi.listUsers({ ...params, page: 1, perPage: 100 });
      const rows: User[] = [...first.data];
      const lastPage = Math.min(first.meta?.last_page ?? 1, 10);
      for (let next = 2; next <= lastPage; next += 1) {
        const batch = await adminApi.listUsers({ ...params, page: next, perPage: 100 });
        rows.push(...batch.data);
      }

      // Narrow by department *before* slicing, then page through the matches
      // locally so the department filter keeps real pagination.
      const selectedDept = departments.find((d) => d.id === departmentFilter);
      const matching = rows.filter((u) =>
        isUserInDepartment(u, departmentFilter, selectedDept?.name),
      );
      const total = matching.length;
      const start = (page - 1) * USERS_PER_PAGE;
      return {
        data: matching.slice(start, start + USERS_PER_PAGE),
        meta: {
          total,
          current_page: page,
          last_page: Math.max(1, Math.ceil(total / USERS_PER_PAGE)),
          per_page: USERS_PER_PAGE,
        },
      };
    },
  });

  /**
   * System-wide user totals for the stat tiles.
   *
   * The table query above is filtered (role, status, department, search), so
   * its `meta.total` is the size of the *filtered* slice — using it made the
   * page report "9 Total Users" while the system holds 3,846. These two
   * one-row reads are the unfiltered counts.
   */
  const { data: userStats } = useQuery({
    queryKey: ['admin-user-stats'],
    queryFn: async () => {
      const [all, active, ...roleTotals] = await Promise.all([
        adminApi.listUsers({ page: 1, perPage: 1 }),
        adminApi.listUsers({ page: 1, perPage: 1, active: true }),
        // One tiny read per role tab so the tabs can show their own counts.
        ...ROLE_TABS.filter((tab) => tab.value).map((tab) =>
          adminApi.listUsers({ page: 1, perPage: 1, role: tab.value }),
        ),
      ]);
      const total = Number(all.meta?.total ?? 0);
      const activeCount = Number(active.meta?.total ?? 0);
      const byRole: Record<string, number> = {};
      ROLE_TABS.filter((tab) => tab.value).forEach((tab, index) => {
        byRole[tab.value] = Number(roleTotals[index]?.meta?.total ?? 0);
      });
      return {
        total,
        active: activeCount,
        inactive: Math.max(total - activeCount, 0),
        byRole,
      };
    },
    staleTime: 60_000,
  });

  const deleteUserMutation = useMutation({
    mutationFn: adminApi.deleteUser,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin-users'] });
    },
  });

  const activateUserMutation = useMutation({
    mutationFn: adminApi.activateUser,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin-users'] });
    },
  });

  const deactivateUserMutation = useMutation({
    mutationFn: adminApi.deactivateUser,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin-users'] });
    },
  });

  const userList = users?.data ?? [];

  // Defensive client-side filtering ensures the table matches selection instantly
  const displayUsers = useMemo(() => {
    if (!departmentFilter) return userList;
    const selectedDept = departments.find((d) => d.id === departmentFilter);
    return userList.filter((u) => isUserInDepartment(u, departmentFilter, selectedDept?.name));
  }, [userList, departmentFilter, departments]);

  // Tiles are system totals; the filtered count is shown separately.
  const totalUsers = userStats?.total ?? 0;
  const activeUsers = userStats?.active ?? 0;
  const inactiveUsers = userStats?.inactive ?? 0;
  // `meta.total` is the full filtered set for both server-paged and
  // department-filtered results, so it is correct for the pagination summary.
  const matchingUsers = users?.meta?.total ?? userList.length;
  const lastPage = Math.max(1, users?.meta?.last_page ?? 1);

  const getRoleBadgeClass = (role: string) => {
    switch (role) {
      case 'admin': return 'badge-purple';
      case 'teacher': return 'badge-blue';
      case 'student': return 'badge-green';
      case 'encoder': return 'badge-amber';
      default: return 'badge-gray';
    }
  };

  return (
    <div className="page">
      <div className="admin-users-page">
        <div className="users-header">
          <div>
            <h1>User Management</h1>
            <p>Manage system users, roles, and permissions</p>
          </div>
          <div className="header-actions">
            <button
              className="button button-secondary"
              onClick={() => setShowBulkImportModal(true)}
            >
              <Upload size={16} />
              Bulk Import
            </button>
            <button
              className="button button-primary"
              onClick={() => setShowCreateModal(true)}
            >
              <UserPlus size={16} />
              Add User
            </button>
          </div>
        </div>

        <div className="users-stats">
          <div className="user-stat-card">
            <div className="user-stat-icon">
              <Users size={20} />
            </div>
            <div className="user-stat-content">
              <strong>{totalUsers.toLocaleString()}</strong>
              <small>Total Users</small>
              {matchingUsers !== totalUsers && (
                <span style={{ display: 'block', fontSize: 11, color: 'var(--text-muted)', marginTop: 2 }}>
                  {matchingUsers.toLocaleString()} match current filters
                </span>
              )}
            </div>
          </div>
          <div className="user-stat-card">
            <div className="user-stat-icon user-stat-icon-active">
              <Shield size={20} />
            </div>
            <div className="user-stat-content">
              <strong>{activeUsers.toLocaleString()}</strong>
              <small>Active Users</small>
            </div>
          </div>
          <div className="user-stat-card">
            <div className="user-stat-icon user-stat-icon-inactive">
              <PowerOff size={20} />
            </div>
            <div className="user-stat-content">
              <strong>{inactiveUsers.toLocaleString()}</strong>
              <small>Inactive Users</small>
            </div>
          </div>
        </div>

        {/* Role tabs: one click to switch role, with the system-wide count for
            each, instead of hunting through a dropdown. */}
        <div className="tabs-bar" role="tablist" aria-label="Filter users by role">
          {ROLE_TABS.map((tab) => {
            const count = tab.value ? userStats?.byRole?.[tab.value] : userStats?.total;
            const active = roleFilter === tab.value;
            return (
              <button
                key={tab.value || 'all'}
                type="button"
                role="tab"
                aria-selected={active}
                className={`tab-button${active ? ' tab-active' : ''}`}
                onClick={() => {
                  setRoleFilter(tab.value);
                  setPage(1);
                }}
              >
                {tab.label}
                {typeof count === 'number' && (
                  <span className="tab-count">{count.toLocaleString()}</span>
                )}
              </button>
            );
          })}
        </div>

        <div className="users-table-container">
          <div className="table-toolbar">
            <div className="search-wrapper">
              <Search size={16} className="search-icon" />
              <input
                type="text"
                placeholder="Search by name or email..."
                value={search}
                onChange={(e) => {
                  setSearch(e.target.value);
                  setPage(1);
                }}
                className="search-input"
              />
            </div>
            <div className="filter-group">
              <div className="filter-select-wrapper">
                <select
                  value={statusFilter}
                  onChange={(e) => {
                    setStatusFilter(e.target.value);
                    setPage(1);
                  }}
                  className="filter-select"
                >
                  <option value="">All Status</option>
                  <option value="active">Active</option>
                  <option value="inactive">Inactive</option>
                </select>
              </div>
              <div className="filter-select-wrapper">
                <Filter size={14} className="filter-icon" />
                <select
                  value={departmentFilter ?? ''}
                  onChange={(e) => {
                    setDepartmentFilter(e.target.value ? Number(e.target.value) : null);
                    setPage(1);
                  }}
                  className="filter-select"
                  disabled={departmentsLoading || departmentsError != null}
                  title={departmentsError ? 'Failed to load departments' : undefined}
                >
                  <option value="">All Departments</option>
                  {departmentsError ? (
                    <option disabled>Error loading departments</option>
                  ) : departmentsLoading ? (
                    <option disabled>Loading departments...</option>
                  ) : departments.length === 0 ? (
                    <option disabled>No departments available</option>
                  ) : (
                    departments.map((department) => (
                      <option key={department.id} value={department.id}>
                        {department.name}
                      </option>
                    ))
                  )}
                </select>
              </div>
            </div>
          </div>

          <div className="table-wrapper">
            <table className="admin-table">
              <thead>
                <tr>
                  <th>User</th>
                  <th>Role</th>
                  <th>
                    Department
                    {departmentFilter ? (
                      <small className="text-muted" data-testid="department-filter-active">
                        {' '}
                        · filtered
                      </small>
                    ) : null}
                  </th>
                  <th>Status</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                {isLoading ? (
                  <tr>
                    <td colSpan={5} className="empty-table">
                      <div className="loading-block">
                        <span className="spinner" aria-hidden="true" />
                        Loading users...
                      </div>
                    </td>
                  </tr>
                ) : displayUsers.length === 0 ? (
                  <tr>
                    <td colSpan={5} className="empty-table">
                      <div className="empty-state">
                        <Users size={32} />
                        <h3>No users found</h3>
                        <p>Try adjusting your filters or add a new user</p>
                      </div>
                    </td>
                  </tr>
                ) : (
                  displayUsers.map((user) => (
                    <tr key={user.id}>
                      <td>
                        <div className="user-cell">
                          <div className="user-avatar">
                            {user.name?.trim() ? user.name.trim().charAt(0).toUpperCase() : 'U'}
                          </div>
                          <div className="user-info">
                            <strong>{user.name || 'Unnamed User'}</strong>
                            <small>{user.email || '—'}</small>
                          </div>
                        </div>
                      </td>
                      <td>
                        <span className={`badge ${getRoleBadgeClass(user.role_slug || user.role || '')}`}>
                          {user.role_slug || user.role || 'user'}
                        </span>
                      </td>
                      <td>
                        <span className="text-muted">
                          {user.department_detail?.name ||
                            (typeof user.department === 'string'
                              ? user.department
                              : (typeof (user.department as any)?.name === 'string' ? (user.department as any).name : '')) ||
                            'N/A'}
                        </span>
                      </td>
                      <td>
                        {Boolean(user.is_active || (user as any).status === 'active') ? (
                          <span className="status status-green">Active</span>
                        ) : (
                          <span className="status status-red">Inactive</span>
                        )}
                      </td>
                      <td>
                        <div className="action-buttons">
                          <button
                            className="icon-button"
                            title="Edit User"
                            onClick={() => setEditTarget(user)}
                          >
                            <Edit size={16} />
                          </button>
                          {user.is_active ? (
                            <button
                              className="icon-button"
                              title="Deactivate User"
                              onClick={() => deactivateUserMutation.mutate(user.id)}
                            >
                              <PowerOff size={16} />
                            </button>
                          ) : (
                            <button
                              className="icon-button"
                              title="Activate User"
                              onClick={() => activateUserMutation.mutate(user.id)}
                            >
                              <Power size={16} />
                            </button>
                          )}
                          <button
                            className="icon-button icon-button-danger"
                            title="Delete User"
                            onClick={() => deleteUserMutation.mutate(user.id)}
                            disabled={deleteUserMutation.isPending}
                          >
                            <Trash2 size={16} />
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>

          {users && matchingUsers > 0 && (
            <div className="table-pagination">
              <button
                className="pagination-button"
                onClick={() => setPage(p => Math.max(1, p - 1))}
                disabled={page <= 1}
              >
                Previous
              </button>
              <span className="pagination-info">
                Page {page} of {lastPage} · users {(page - 1) * USERS_PER_PAGE + 1}–
                {Math.min(page * USERS_PER_PAGE, matchingUsers)} of{' '}
                {matchingUsers.toLocaleString()}
              </span>
              <button
                className="pagination-button"
                onClick={() => setPage(p => Math.min(lastPage, p + 1))}
                disabled={page >= lastPage}
              >
                Next
              </button>
            </div>
          )}
        </div>
      </div>

      <CreateUserModal isOpen={showCreateModal} onClose={() => setShowCreateModal(false)} />
      <EditUserModal user={editTarget} onClose={() => setEditTarget(null)} />
      <BulkImportModal isOpen={showBulkImportModal} onClose={() => setShowBulkImportModal(false)} />
    </div>
  );
}
