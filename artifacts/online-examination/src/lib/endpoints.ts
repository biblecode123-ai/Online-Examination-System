/**
 * Verified endpoint map for the Ofijan student examination backend.
 *
 * Every function below targets a route that exists in
 * `ofijan-backend/routes/api/v1/*.php` (see AUDIT.md for the full matrix).
 * No endpoint here is invented, and no function invents response fields.
 */
import { ApiError, apiRequest, apiBlob, API_ROOT_DIRECT } from './api';
import { userDepartmentId } from './userDepartments';
import type {
  AdminDepartmentRow,
  AdminExamSummary,
  AdminInstructionRow,
  AdminQuestionRow,
  AdminRealExam,
  AdminRealExamSettings,
  AutosaveSettings,
  AdminResultDetail,
  AdminResultsFilters,
  AdminResultsOptions,
  AdminResultsPage,
  AdminResultsSummary,
  Attempt,
  AttemptResult,
  DepartmentStudent,
  Envelope,
  EventResponse,
  Exam,
  ExamAssignmentRow,
  ExamAttemptRow,
  ExamQuestionsResponse,
  ExamStructureData,
  HeartbeatData,
  LaravelPaginator,
  LoginResponse,
  Paginated,
  PassageRow,
  QuestionListMeta,
  QuestionPayload,
  RealAttemptQuestionsResponse,
  RealExamPublicSettings,
  RealStartData,
  RealSubmitData,
  StandardSubmitResponse,
  StartAttemptResponse,
  User,
  VerifyPasswordResponse,
} from './types';
import type { QueryValue } from './api';

/** Unwrap a BaseController envelope, turning failures into typed errors. */
function unwrap<T>(envelope: Envelope<T> | null | undefined, fallback: string): T {
  if (!envelope) throw new ApiError(fallback, 502, 'parse');
  if (envelope.success === false) {
    throw new ApiError(envelope.message || fallback, 400, 'http', undefined, envelope.errors);
  }
  if (envelope.data === undefined || envelope.data === null) {
    throw new ApiError(envelope.message || fallback, 502, 'parse');
  }
  return envelope.data;
}

/**
 * /v1/instructions responds with a BARE Instruction object (verified live:
 * `{id, content, type, context_type, context_id, …}`), not the `{data: …}`
 * envelope the question endpoints use — unwrap() would throw a false
 * "could not save" error on a save that actually succeeded. Accept both shapes.
 */
function unwrapInstruction(body: unknown, fallback: string): AdminInstructionRow {
  const root = (body ?? {}) as Record<string, unknown>;
  const row = (root.data !== undefined && root.data !== null ? root.data : root) as Record<string, unknown>;
  if (typeof row !== 'object' || row === null || row.id === undefined) {
    throw new ApiError(fallback, 502, 'parse');
  }
  return row as unknown as AdminInstructionRow;
}

/** Drop the empty filter values so the backend receives a clean query string. */
function toQuery(filters?: AdminResultsFilters): Record<string, QueryValue> {
  const query: Record<string, QueryValue> = {};
  if (!filters) return query;
  for (const [key, value] of Object.entries(filters)) {
    if (value === null || value === undefined || value === '') continue;
    query[key] = value as QueryValue;
  }
  return query;
}

// ---------------------------------------------------------------------------
// Authentication
// ---------------------------------------------------------------------------

export const authApi = {
  /** POST /v1/login — role-based sign-in for all active account types. */
  async login(email: string, password: string): Promise<LoginResponse> {
    const envelope = await apiRequest<Envelope<LoginResponse>>('/v1/login', {
      method: 'POST',
      body: { email, password },
      skipAuth: true,
    });
    return unwrap(envelope, 'Sign-in failed.');
  },

  /** POST /v1/staff-login — staff roles use this endpoint. */
  async staffLogin(email: string, password: string): Promise<LoginResponse> {
    const envelope = await apiRequest<Envelope<LoginResponse>>('/v1/staff-login', {
      method: 'POST',
      body: { email, password },
      skipAuth: true,
      baseUrl: API_ROOT_DIRECT,
    });
    return unwrap(envelope, 'Staff sign-in failed.');
  },

  /** GET /v1/profile — the authoritative identity of the signed-in user. */
  async profile(signal?: AbortSignal): Promise<User> {
    const envelope = await apiRequest<Envelope<{ user: User }>>('/v1/profile', { signal });
    return unwrap(envelope, 'Could not load your profile.').user;
  },

  /** POST /v1/logout — invalidates the current Sanctum token server-side. */
  async logout(): Promise<void> {
    try {
      await apiRequest('/v1/logout', { method: 'POST' });
    } catch {
      /* the local session is cleared regardless */
    }
  },

  /**
   * POST /v1/change-password — requires the current password. After a
   * successful call the backend clears `must_change_password`.
   */
  async changePassword(currentPassword: string, newPassword: string): Promise<void> {
    await apiRequest('/v1/change-password', {
      method: 'POST',
      body: { current_password: currentPassword, password: newPassword, password_confirmation: newPassword },
    });
  },
};

// ---------------------------------------------------------------------------
// Exams
// ---------------------------------------------------------------------------

export const examApi = {
  /**
   * GET /exams — active exams, audience-filtered server-side for this user
   * (department + premium + explicit student assignments are applied by the
   * backend; opening an exam is gated again by its middlewares).
   */
  async list(params: {
    page?: number;
    perPage?: number;
    deptId?: number | null;
    query?: string;
    category?: string;
    signal?: AbortSignal;
  }): Promise<Paginated<Exam>> {
    const { page = 1, perPage = 24, deptId, query, category, signal } = params;
    return apiRequest<Paginated<Exam>>('/v1/exams', {
      query: { page, per_page: perPage, dept_id: deptId ?? undefined, query, category },
      signal,
    });
  },

  /** GET /exams/{id} — full exam record incl. instructions (department-gated). */
  async get(id: number | string, signal?: AbortSignal): Promise<Exam> {
    const envelope = await apiRequest<Envelope<Exam>>(`/v1/exams/${id}`, { signal });
    return unwrap(envelope, 'Could not load this examination.');
  },

  /** GET /exams/{id}/questions — student-safe questions (no answer keys). */
  async questions(id: number | string, signal?: AbortSignal): Promise<ExamQuestionsResponse> {
    return apiRequest<ExamQuestionsResponse>(`/v1/exams/${id}/questions`, { signal });
  },
};

// ---------------------------------------------------------------------------
// Standard attempt flow (study/test/gaming modes)
// ---------------------------------------------------------------------------

export const attemptApi = {
  /**
   * POST /student/exams/{examId}/start
   * Backend re-validates department access, premium/audience entitlement,
   * allowed modes and ongoing attempts; a repeated call returns the existing
   * attempt instead of creating a second one.
   */
  async start(examId: number, mode: string): Promise<StartAttemptResponse> {
    const body = await apiRequest<StartAttemptResponse & Partial<Envelope<never>>>(
      `/v1/student/exams/${examId}/start`,
      { method: 'POST', body: { exam_id: examId, mode } },
    );
    if (!body || typeof body !== 'object' || !('attempt' in body)) {
      throw new ApiError('The examination could not be started.', 502, 'parse');
    }
    return body as StartAttemptResponse;
  },

  /**
   * POST /student/exams/attempts/{attemptId}/answer
   * Progressive answer save. NOTE: this endpoint is not idempotent upstream
   * (see AUDIT.md defect B-2), so the caller debounces and de-duplicates.
   */
  async saveAnswer(
    attemptId: number,
    payload: { question_id: number; selected_option_id?: number | null; answer_text?: string | null },
  ): Promise<void> {
    await apiRequest(`/v1/student/exams/attempts/${attemptId}/answer`, {
      method: 'POST',
      body: { attempt_id: attemptId, ...payload },
    });
  },

  /**
   * POST /student/exams/attempts/{attemptId}/answers/batch
   * Batch save answers with version tracking (idempotent upsert).
   */
  async batchSaveAnswers(
    attemptId: number,
    payload: {
      answers: Array<{
        question_id: number;
        selected_option_id?: number | null;
        answer_text?: string | null;
        version?: number;
      }>;
    },
  ): Promise<{
    message: string;
    saved_count: number;
    skipped_count: number;
    saved_answers: Array<{ question_id: number; version: number }>;
    skipped_question_ids: number[];
  }> {
    return apiRequest(
      `/v1/student/exams/attempts/${attemptId}/answers/batch`,
      { method: 'POST', body: payload },
    );
  },

  /**
   * POST /student/exams/attempts/{attemptId}/submit — final grading happens
   * server-side (ExamSubmissionService); the client never sends marks.
   */
  async submit(
    attemptId: number,
    answers: { question_id: number; selected_option_id?: number | null; answer_text?: string | null }[],
    timeTaken?: number,
  ): Promise<StandardSubmitResponse> {
    return apiRequest<StandardSubmitResponse>(
      `/v1/student/exams/attempts/${attemptId}/submit`,
      { method: 'POST', body: { answers, time_taken: timeTaken } },
    );
  },

  /** GET /student/exam-attempts — this student's attempts (10 per page). */
  async listMine(page = 1, signal?: AbortSignal): Promise<{ items: Attempt[]; hasMore: boolean }> {
    const envelope = await apiRequest<Envelope<Attempt[]>>('/v1/student/exam-attempts', {
      query: { page },
      signal,
    });
    const items = envelope.data ?? [];
    return { items, hasMore: items.length >= 10 };
  },

  /**
   * GET /exam-attempts/{attemptId} — ownership-checked attempt snapshot with
   * the saved answers (used to restore an attempt after a refresh).
   */
  async get(attemptId: number, signal?: AbortSignal): Promise<Attempt> {
    const body = await apiRequest<{ data?: Attempt } | Envelope<Attempt>>(
      `/v1/exam-attempts/${attemptId}`,
      { signal },
    );
    const attempt = (body as { data?: Attempt })?.data;
    if (!attempt) throw new ApiError('Could not load this attempt.', 502, 'parse');
    return attempt;
  },

  /** GET /student/exams/attempts/{attemptId}/result — completed attempts only. */
  async result(attemptId: number, signal?: AbortSignal): Promise<AttemptResult> {
    const envelope = await apiRequest<Envelope<AttemptResult>>(
      `/v1/student/exams/attempts/${attemptId}/result`,
      { signal },
    );
    return unwrap(envelope, 'Could not load this result.');
  },
};

// ---------------------------------------------------------------------------
// Real Exam flow (password-gated, server-authoritative)
// ---------------------------------------------------------------------------

export const realExamApi = {
  /** POST /real-exams/{exam}/verify-password — eligibility + password check. */
  async verifyPassword(examId: number, password: string): Promise<VerifyPasswordResponse> {
    const envelope = await apiRequest<Envelope<VerifyPasswordResponse>>(
      `/v1/real-exams/${examId}/verify-password`,
      { method: 'POST', body: { password } },
    );
    return unwrap(envelope, 'The exam password could not be verified.');
  },

  /**
   * POST /real-exams/{exam}/start — transactional; an existing active session
   * is resumed (HTTP 200 "Existing attempt resumed"), so retries and
   * double-clicks can never create a second attempt or reset the timer.
   */
  async start(examId: number, password: string): Promise<RealStartData> {
    const envelope = await apiRequest<Envelope<RealStartData>>(
      `/v1/real-exams/${examId}/start`,
      { method: 'POST', body: { password } },
    );
    return unwrap(envelope, 'The examination could not be started.');
  },

  /** GET /real-exam-attempts/{attempt} — authoritative clock + status. */
  async snapshot(attemptId: number, signal?: AbortSignal): Promise<RealStartData> {
    const envelope = await apiRequest<Envelope<RealStartData>>(
      `/v1/real-exam-attempts/${attemptId}`,
      { signal },
    );
    return unwrap(envelope, 'Could not load this attempt.');
  },

  /** GET /real-exam-attempts/{attempt}/questions — stable per-attempt order. */
  async questions(attemptId: number, signal?: AbortSignal): Promise<RealAttemptQuestionsResponse> {
    const envelope = await apiRequest<Envelope<RealAttemptQuestionsResponse>>(
      `/v1/real-exam-attempts/${attemptId}/questions`,
      { signal },
    );
    return unwrap(envelope, 'Could not load the questions for this attempt.');
  },

  /** POST /real-exam-attempts/{attempt}/answers — idempotent upsert upstream. */
  async saveAnswer(
    attemptId: number,
    payload: { question_id: number; option_id?: number | null; answer_text?: string | null },
  ): Promise<void> {
    await apiRequest(`/v1/real-exam-attempts/${attemptId}/answers`, {
      method: 'POST',
      body: payload,
    });
  },

  /**
   * POST /real-exam-attempts/{attempt}/answers/batch
   * Batch save answers with version tracking (idempotent upsert).
   */
  async batchSaveAnswers(
    attemptId: number,
    payload: {
      answers: Array<{
        question_id: number;
        option_id?: number | null;
        answer_text?: string | null;
        version?: number;
      }>;
    },
  ): Promise<{
    saved_count: number;
    skipped_count: number;
    saved_answers: Array<{ question_id: number; version: number }>;
    skipped_question_ids: number[];
  }> {
    return apiRequest(
      `/v1/real-exam-attempts/${attemptId}/answers/batch`,
      { method: 'POST', body: payload },
    );
  },

  /** POST /real-exam-attempts/{attempt}/heartbeat — resyncs the countdown. */
  async heartbeat(attemptId: number): Promise<HeartbeatData> {
    const envelope = await apiRequest<Envelope<HeartbeatData>>(
      `/v1/real-exam-attempts/${attemptId}/heartbeat`,
      { method: 'POST', body: {} },
    );
    return unwrap(envelope, 'Could not reach the examination server.');
  },

  /** POST /real-exam-attempts/{attempt}/events — anti-cheating audit trail. */
  async reportEvent(
    attemptId: number,
    eventType: string,
    metadata?: Record<string, string | number | boolean>,
  ): Promise<EventResponse | null> {
    try {
      const envelope = await apiRequest<Envelope<EventResponse>>(
        `/v1/real-exam-attempts/${attemptId}/events`,
        { method: 'POST', body: { event_type: eventType, metadata } },
      );
      return envelope.success === false ? null : (envelope.data ?? null);
    } catch {
      /* event reporting must never break the exam */
      return null;
    }
  },

  /** POST /real-exam-attempts/{attempt}/reauthorize — unlock a locked attempt. */
  async reauthorize(attemptId: number, password: string): Promise<RealStartData> {
    const envelope = await apiRequest<Envelope<RealStartData>>(
      `/v1/real-exam-attempts/${attemptId}/reauthorize`,
      { method: 'POST', body: { password } },
    );
    return unwrap(envelope, 'Your account password could not be verified.');
  },

  /** POST /real-exam-attempts/{attempt}/submit — idempotent finalization. */
  async submit(attemptId: number): Promise<RealSubmitData> {
    const envelope = await apiRequest<Envelope<RealSubmitData>>(
      `/v1/real-exam-attempts/${attemptId}/submit`,
      { method: 'POST', body: {} },
    );
    return unwrap(envelope, 'The examination could not be submitted.');
  },
};

// ---------------------------------------------------------------------------
// Notifications (dashboard / header)
// ---------------------------------------------------------------------------

export interface PortalNotification {
  id: number;
  title?: string | null;
  message?: string | null;
  type?: string | null;
  is_read?: boolean;
  data?: Record<string, unknown> | null;
  created_at?: string | null;
  time_ago?: string | null;
}

export const notificationApi = {
  /** GET /notifications — the signed-in user's own notifications. */
  async list(signal?: AbortSignal): Promise<PortalNotification[]> {
    const body = await apiRequest<{ data?: PortalNotification[] }>(
      '/v1/notifications',
      { query: { per_page: 8 }, signal },
    );
    return body?.data ?? [];
  },
};

// ---------------------------------------------------------------------------
// Admin Dashboard
// ---------------------------------------------------------------------------

export const adminApi = {
  /** GET /admin/bi/dashboard/summary — system overview metrics. */
  async summary(signal?: AbortSignal): Promise<Record<string, unknown>> {
    const envelope = await apiRequest<Envelope<Record<string, unknown>>>(
      '/v1/admin/bi/dashboard/summary',
      { signal },
    );
    return unwrap(envelope, 'Could not load admin dashboard summary.');
  },

  /** GET /admin/users — list users with filters. */
  async listUsers(params?: {
    role?: string;
    active?: boolean;
    department_id?: number | null;
    telegram_available?: boolean;
    search?: string;
    page?: number;
    perPage?: number;
  }): Promise<Paginated<User>> {
    const queryParams: Record<string, any> = {
      ...params,
      per_page: params?.perPage ?? 20,
    };
    const body = await apiRequest<any>('/v1/admin/users', {
      query: queryParams,
    });

    let rawList: User[] = [];
    let metaPagination: any = null;

    if (body?.data && Array.isArray(body.data.data)) {
      rawList = body.data.data;
      metaPagination = body.data.pagination ?? body.pagination ?? body.meta?.pagination;
    } else if (Array.isArray(body?.data)) {
      rawList = body.data;
      metaPagination = body.meta?.pagination ?? body.pagination;
    } else if (Array.isArray(body)) {
      rawList = body;
    }

    const total = Number(
      metaPagination?.total ??
      body?.meta?.total ??
      body?.total ??
      body?.data?.counts?.all ??
      rawList.length
    );
    const perPage = Number(
      metaPagination?.per_page ??
      body?.meta?.per_page ??
      params?.perPage ??
      20
    );
    const lastPage = Number(
      metaPagination?.total_pages ??
      metaPagination?.last_page ??
      body?.meta?.last_page ??
      body?.last_page ??
      Math.max(1, Math.ceil(total / perPage))
    );
    const currentPage = Number(
      metaPagination?.current_page ??
      body?.meta?.current_page ??
      params?.page ??
      1
    );

    return {
      data: rawList,
      meta: {
        total,
        current_page: currentPage,
        last_page: lastPage,
        per_page: perPage,
      },
    };
  },

  /**
   * Every teacher account id (GET /admin/users?role=teacher, all pages) —
   * the admin results page lists only the examinations these users created.
   */
  async listTeacherIds(signal?: AbortSignal): Promise<number[]> {
    const ids: number[] = [];
    for (let page = 1; page <= 20; page += 1) {
      const body = await apiRequest<Paginated<User>>('/v1/admin/users', {
        query: { role: 'teacher', page, per_page: 100 },
        signal,
      });
      const rows = body?.data ?? [];
      ids.push(...rows.map((user) => user.id));
      if (rows.length === 0 || page >= (body?.meta?.last_page ?? 1)) break;
    }
    return ids;
  },

  /** POST /admin/users — create a new user. */
  async createUser(data: {
    name: string;
    email: string;
    password: string;
    password_confirmation?: string;
    role: string;
    telegram_username?: string;
    department_id?: number;
  }): Promise<User> {
    const payload = {
      name: data.name.trim(),
      email: data.email.trim().toLowerCase(),
      password: data.password,
      password_confirmation: data.password_confirmation ?? data.password,
      role: data.role,
      ...(data.telegram_username?.trim() ? { telegram_username: data.telegram_username.trim() } : {}),
      ...(data.department_id ? { department_id: data.department_id } : {}),
    };
    const body = await apiRequest<unknown>('/v1/admin/users', { method: 'POST', body: payload });

    const root = (body && typeof body === 'object' ? body : {}) as Record<string, unknown>;
    if (root.success === false) {
      throw new ApiError(
        typeof root.message === 'string' && root.message ? root.message : 'Could not create user.',
        400,
        'http',
        undefined,
        root.errors as Record<string, string[]> | undefined,
        body,
      );
    }

    // The backend has returned both `{data: {user}}` and `{data: user}` shapes;
    // accept either (plus a bare user) so a successful create is never reported
    // as a parse failure.
    const record = (root.data ?? root) as Record<string, unknown>;
    const user = (record.user ?? record) as User | undefined;
    if (!user || typeof user !== 'object' || user.id === undefined) {
      throw new ApiError(
        'This account was created, but the server response could not be read. Refresh the list to confirm.',
        502,
        'parse',
      );
    }
    return user;
  },

  /**
   * PUT /users/{id} — update a user.
   *
   * The admin screen reads from /admin/users but writes to /users: the backend
   * registers PUT/DELETE only on /users/{id}, so the old /admin/users/{id}
   * path answered 404 and edit/delete silently failed. The response is a bare
   * UserResource (no `{data}` envelope), so both shapes are accepted.
   */
  async updateUser(id: number, data: {
    name?: string;
    email?: string;
    password?: string;
    role?: string;
    telegram_username?: string;
    department_id?: number | null;
  }): Promise<User> {
    const payload = {
      ...data,
      name: data.name?.trim(),
      email: data.email?.trim().toLowerCase(),
      telegram_username: data.telegram_username?.trim(),
    };
    const body = await apiRequest<unknown>(`/v1/users/${id}`, { method: 'PUT', body: payload });

    const root = (body && typeof body === 'object' ? body : {}) as Record<string, unknown>;
    if (root.success === false) {
      throw new ApiError(
        typeof root.message === 'string' && root.message ? root.message : 'Could not update user.',
        400,
        'http',
        undefined,
        root.errors as Record<string, string[]> | undefined,
        body,
      );
    }

    const record = (root.data ?? root) as Record<string, unknown>;
    const user = (record.user ?? record) as User | undefined;
    if (!user || typeof user !== 'object' || user.id === undefined) {
      throw new ApiError(
        'The user was saved, but the server response could not be read. Refresh the list to confirm.',
        502,
        'parse',
      );
    }
    return user;
  },

  /** DELETE /users/{id} — delete a user. */
  async deleteUser(id: number): Promise<void> {
    await apiRequest(`/v1/users/${id}`, { method: 'DELETE' });
  },

  /** POST /admin/users/{id}/activate — activate a user. */
  async activateUser(id: number): Promise<User> {
    const envelope = await apiRequest<Envelope<{ user: User }>>(`/v1/admin/users/${id}/activate`, {
      method: 'POST',
    });
    return unwrap(envelope, 'Could not activate user.').user;
  },

  /** POST /admin/users/{id}/deactivate — deactivate a user. */
  async deactivateUser(id: number): Promise<User> {
    const envelope = await apiRequest<Envelope<{ user: User }>>(`/v1/admin/users/${id}/deactivate`, {
      method: 'POST',
    });
    return unwrap(envelope, 'Could not deactivate user.').user;
  },

  /**
   * GET /admin/results — the filtered, paginated system-wide result list.
   *
   * The server applies every filter, orders the rows and returns the summary
   * of exactly the same set, so the cards and the table can never disagree.
   */
  async results(
    filters?: AdminResultsFilters,
    signal?: AbortSignal,
  ): Promise<AdminResultsPage> {
    const envelope = await apiRequest<Envelope<AdminResultsPage>>('/v1/admin/results', {
      query: toQuery(filters),
      signal,
    });
    return unwrap(envelope, 'Could not load the examination results.');
  },

  /** GET /admin/results/summary — the summary cards for the same filters. */
  async resultsSummary(
    filters?: AdminResultsFilters,
    signal?: AbortSignal,
  ): Promise<AdminResultsSummary> {
    const envelope = await apiRequest<Envelope<AdminResultsSummary>>('/v1/admin/results/summary', {
      query: toQuery(filters),
      signal,
    });
    return unwrap(envelope, 'Could not load the results summary.');
  },

  /** GET /admin/results/options — the exams, departments and categories. */
  async resultsOptions(signal?: AbortSignal): Promise<AdminResultsOptions> {
    const envelope = await apiRequest<Envelope<AdminResultsOptions>>('/v1/admin/results/options', {
      signal,
    });
    return unwrap(envelope, 'Could not load the result filters.');
  },

  /** GET /admin/results/exams/{exam} — the exam-scoped result statistics. */
  async examResults(examId: number, signal?: AbortSignal): Promise<AdminExamSummary> {
    const envelope = await apiRequest<Envelope<AdminExamSummary>>(
      `/v1/admin/results/exams/${examId}`,
      { signal },
    );
    return unwrap(envelope, 'Could not load the examination statistics.');
  },

  /** GET /admin/results/{attempt} — the full result of a single attempt. */
  async result(attemptId: number, signal?: AbortSignal): Promise<AdminResultDetail> {
    const envelope = await apiRequest<Envelope<AdminResultDetail>>(
      `/v1/admin/results/${attemptId}`,
      { signal },
    );
    return unwrap(envelope, 'Could not load this result.');
  },

  /**
   * GET /admin/results/export — export the filtered results as Excel.
   *
   * The export honours exactly the same filters as the table, so the file
   * always matches what the administrator is looking at.
   */
  async exportResults(filters?: AdminResultsFilters): Promise<Blob> {
    return apiBlob('/v1/admin/results/export', { query: toQuery(filters) });
  },

  /** GET /teacher/students/import-template — download Excel import template. */
  async downloadImportTemplate(): Promise<Blob> {
    return apiBlob('/v1/teacher/students/import-template');
  },

  /** POST /teacher/students/import/preview — preview bulk import with validation. */
  async previewImport(file: File): Promise<Record<string, unknown>> {
    const formData = new FormData();
    formData.append('file', file);
    const envelope = await apiRequest<Envelope<Record<string, unknown>>>(
      '/v1/teacher/students/import/preview',
      {
        method: 'POST',
        body: formData,
      },
    );
    return unwrap(envelope, 'Could not preview import.');
  },

  /** POST /teacher/students/import/confirm — confirm bulk import. */
  async confirmImport(token: string): Promise<Record<string, unknown>> {
    const envelope = await apiRequest<Envelope<Record<string, unknown>>>(
      '/v1/teacher/students/import/confirm',
      {
        method: 'POST',
        body: { token },
      },
    );
    return unwrap(envelope, 'Could not confirm import.');
  },

  /** GET /teacher/students/import/report/{token} — get import report. */
  async getImportReport(token: string): Promise<Record<string, unknown>> {
    const envelope = await apiRequest<Envelope<Record<string, unknown>>>(
      `/v1/teacher/students/import/report/${token}`,
    );
    return unwrap(envelope, 'Could not get import report.');
  },

  /** GET /departments/list-all — list departments with stats. */
  async listDepartments(params?: { search?: string; page?: number; per_page?: number }): Promise<{
    items: AdminDepartmentRow[];
    lastPage: number;
    total: number;
  }> {
    const query = { per_page: 10, ...params };
    const response = await apiRequest<Envelope<LaravelPaginator<AdminDepartmentRow>> | AdminDepartmentRow[] | Envelope<AdminDepartmentRow[]>>('/v1/departments/list-all', {
      query,
    });

    // Handle different response formats from the backend
    if (Array.isArray(response)) {
      // If it's a plain array, do client-side pagination
      const allItems = response;
      const page = params?.page || 1;
      const perPage = params?.per_page || 10;
      const start = (page - 1) * perPage;
      const end = start + perPage;
      const items = allItems.slice(start, end);
      return {
        items,
        lastPage: Math.ceil(allItems.length / perPage),
        total: allItems.length,
      };
    }

    // Check if it's an envelope with data array
    if (response && typeof response === 'object' && 'data' in response) {
      const envelope = response as Envelope<AdminDepartmentRow[]>;
      if (Array.isArray(envelope.data)) {
        const allItems = envelope.data;
        const page = params?.page || 1;
        const perPage = params?.per_page || 10;
        const start = (page - 1) * perPage;
        const end = start + perPage;
        const items = allItems.slice(start, end);
        return {
          items,
          lastPage: Math.ceil(allItems.length / perPage),
          total: allItems.length,
        };
      }
    }

    // Try to unwrap as LaravelPaginator
    try {
      const page = unwrapPage(response as Envelope<LaravelPaginator<AdminDepartmentRow>> | null, 'Could not load departments.');
      return { items: page.items, lastPage: page.lastPage, total: page.total };
    } catch {
      // Fallback: treat as envelope with array data
      const envelope = response as Envelope<AdminDepartmentRow[]>;
      const allItems = unwrap(envelope, 'Could not load departments.');
      const page = params?.page || 1;
      const perPage = params?.per_page || 10;
      const start = (page - 1) * perPage;
      const end = start + perPage;
      const items = allItems.slice(start, end);
      return {
        items,
        lastPage: Math.ceil(allItems.length / perPage),
        total: allItems.length,
      };
    }
  },

  /** GET /colleges/list-all — list colleges for select inputs. */
  async listColleges(): Promise<{ id: number; name: string }[]> {
    const envelope = await apiRequest<Envelope<{ id: number; name: string }[]>>('/v1/colleges/list-all');
    return unwrap(envelope, 'Could not load colleges.');
  },

  /** POST /departments — create a department. */
  async createDepartment(data: {
    name: string;
    college_id: number;
    exam_category_id: number;
    description?: string;
  }): Promise<AdminDepartmentRow> {
    const envelope = await apiRequest<Envelope<AdminDepartmentRow>>('/v1/departments', {
      method: 'POST',
      body: data,
    });
    return unwrap(envelope, 'Could not create department.');
  },

  /** PUT /departments/{id} — update a department. */
  async updateDepartment(
    id: number,
    data: {
      name?: string;
      college_id?: number;
      exam_category_id?: number;
      description?: string;
    },
  ): Promise<AdminDepartmentRow> {
    const envelope = await apiRequest<Envelope<AdminDepartmentRow>>(`/v1/departments/${id}`, {
      method: 'PUT',
      body: data,
    });
    return unwrap(envelope, 'Could not update department.');
  },

  /** DELETE /departments/{id} — delete a department. */
  async deleteDepartment(id: number): Promise<void> {
    await apiRequest(`/v1/departments/${id}`, { method: 'DELETE' });
  },

};

// ---------------------------------------------------------------------------
// Autosave & Recovery Configuration API
// ---------------------------------------------------------------------------

export const DEFAULT_AUTOSAVE_SETTINGS: AutosaveSettings = {
  scope: 'global',
  scope_id: null,
  time_based_enabled: true,
  time_interval_seconds: 30, // 30 seconds default
  answer_count_enabled: true,
  answer_count_threshold: 5, // 5 changed answers default
  max_batch_size: 25, // 25 answers per batch default
  max_concurrent_requests: 1,
  min_sync_interval_seconds: 10,
  retry_max_attempts: 5,
  retry_initial_delay_ms: 5000, // 5 seconds default
  retry_max_delay_ms: 30000,
  local_essay_debounce_seconds: 3, // 3 seconds essay debounce default
  offline_recovery_enabled: true, // Enabled default
  active: true, // Automatic answer synchronization enabled
};

const LOCAL_AUTOSAVE_KEY = 'ofijan.autosave_settings.v1';

export const autosaveApi = {
  /** Read from local cache as persistent fallback */
  readLocal(scope: 'global' | 'exam' = 'global', scopeId?: number | null): AutosaveSettings | null {
    try {
      const raw = localStorage.getItem(`${LOCAL_AUTOSAVE_KEY}.${scope}${scopeId ? `.${scopeId}` : ''}`);
      if (raw) return JSON.parse(raw);
      if (scope === 'exam') {
        const globalRaw = localStorage.getItem(`${LOCAL_AUTOSAVE_KEY}.global`);
        if (globalRaw) return JSON.parse(globalRaw);
      }
    } catch {
      /* ignore storage errors */
    }
    return null;
  },

  /** Write to local cache */
  writeLocal(settings: AutosaveSettings): void {
    try {
      const key = `${LOCAL_AUTOSAVE_KEY}.${settings.scope}${settings.scope_id ? `.${settings.scope_id}` : ''}`;
      localStorage.setItem(key, JSON.stringify(settings));
    } catch {
      /* ignore storage errors */
    }
  },

  /** GET /v1/autosave-settings/active — get active settings for exam/global */
  async getActive(examId?: number, signal?: AbortSignal): Promise<AutosaveSettings> {
    try {
      const scope = examId ? 'exam' : 'global';
      const query: Record<string, string | number> = { scope };
      if (examId) query.scope_id = examId;

      const res = await apiRequest<{ success?: boolean; data?: { setting?: AutosaveSettings } } | { setting?: AutosaveSettings }>(
        '/v1/autosave-settings/active',
        { query, signal },
      );
      const root = res as Record<string, any>;
      const setting = root.data?.setting || root.setting;
      if (setting && typeof setting === 'object') {
        const merged = { ...DEFAULT_AUTOSAVE_SETTINGS, ...setting };
        this.writeLocal(merged);
        return merged;
      }
    } catch (e) {
      console.warn('Active autosave settings endpoint unreachable, checking local cache:', e);
    }
    const cached = this.readLocal(examId ? 'exam' : 'global', examId);
    return cached ? { ...DEFAULT_AUTOSAVE_SETTINGS, ...cached } : { ...DEFAULT_AUTOSAVE_SETTINGS };
  },

  /** POST/PUT /v1/admin/autosave-settings — save configuration */
  async save(settings: Partial<AutosaveSettings>): Promise<AutosaveSettings> {
    const payload: AutosaveSettings = {
      ...DEFAULT_AUTOSAVE_SETTINGS,
      ...settings,
    };

    // Mirror locally immediately
    this.writeLocal(payload);

    try {
      if (payload.id) {
        const res = await apiRequest<any>(`/v1/admin/autosave-settings/${payload.id}`, {
          method: 'PUT',
          body: payload,
        });
        const saved = res?.setting || res?.data?.setting || payload;
        this.writeLocal(saved);
        return saved;
      } else {
        const res = await apiRequest<any>('/v1/admin/autosave-settings', {
          method: 'POST',
          body: payload,
        });
        const saved = res?.setting || res?.data?.setting || payload;
        this.writeLocal(saved);
        return saved;
      }
    } catch (e) {
      console.warn('Failed to persist autosave settings to backend API, saved to local cache:', e);
      return payload;
    }
  },

};

// ---------------------------------------------------------------------------
// Teacher Dashboard
// ---------------------------------------------------------------------------

export const teacherApi = {
  /** GET /teacher/real-exams — list teacher's real exams. */
  async listRealExams(params?: {
    page?: number;
    perPage?: number;
  }): Promise<Paginated<Exam>> {
    // The backend wraps the paginator in the standard envelope
    // ({ success, data: { data: [...], ... } }), so unwrap first — returning
    // the raw body made `exams.data` the paginator object rather than the
    // exam array and crashed the teacher pages on `.map`.
    const envelope = await apiRequest<Envelope<Paginated<Exam>>>(
      '/v1/teacher/real-exams',
      {
        query: params,
      },
    );
    return unwrap(envelope, 'Could not load your exams.');
  },

  /** POST /teacher/real-exams — create a new real exam. */
  async createRealExam(data: {
    exam_title: string;
    category_id: number;
    department_id: number;
    duration_minutes: number;
    passing_percentage: number;
    instructions?: string;
  }): Promise<Exam> {
    const envelope = await apiRequest<Envelope<{ exam: Exam }>>('/v1/teacher/real-exams', {
      method: 'POST',
      body: data,
    });
    return unwrap(envelope, 'Could not create exam.').exam;
  },

  /** GET /teacher/real-exams/{id} — get exam details. */
  async getRealExam(id: number): Promise<Exam> {
    const envelope = await apiRequest<Envelope<{ exam: Exam }>>(`/v1/teacher/real-exams/${id}`);
    return unwrap(envelope, 'Could not load exam.').exam;
  },

  /** PATCH /teacher/real-exams/{id} — update exam. */
  async updateRealExam(id: number, data: Partial<Exam>): Promise<Exam> {
    const envelope = await apiRequest<Envelope<{ exam: Exam }>>(`/v1/teacher/real-exams/${id}`, {
      method: 'PATCH',
      body: data,
    });
    return unwrap(envelope, 'Could not update exam.').exam;
  },

  /** POST /teacher/real-exams/{id}/ready — set exam to ready state. */
  async setReady(id: number): Promise<Exam> {
    const envelope = await apiRequest<Envelope<{ exam: Exam }>>(`/v1/teacher/real-exams/${id}/ready`, {
      method: 'POST',
      body: {},
    });
    return unwrap(envelope, 'Could not set exam to ready.').exam;
  },

  /** POST /teacher/real-exams/{id}/start — start the exam. */
  async startExam(id: number): Promise<Exam> {
    const envelope = await apiRequest<Envelope<{ exam: Exam }>>(`/v1/teacher/real-exams/${id}/start`, {
      method: 'POST',
      body: {},
    });
    return unwrap(envelope, 'Could not start exam.').exam;
  },

  /** POST /teacher/real-exams/{id}/complete — complete the exam. */
  async completeExam(id: number): Promise<Exam> {
    const envelope = await apiRequest<Envelope<{ exam: Exam }>>(`/v1/teacher/real-exams/${id}/complete`, {
      method: 'POST',
      body: {},
    });
    return unwrap(envelope, 'Could not complete exam.').exam;
  },

  /** POST /teacher/real-exams/{id}/revert-to-draft — revert to draft. */
  async revertToDraft(id: number): Promise<Exam> {
    const envelope = await apiRequest<Envelope<{ exam: Exam }>>(`/v1/teacher/real-exams/${id}/revert-to-draft`, {
      method: 'POST',
      body: {},
    });
    return unwrap(envelope, 'Could not revert exam to draft.').exam;
  },

  /** POST /teacher/real-exams/{id}/password — set exam password. */
  async setPassword(id: number, password: string): Promise<{ has_password: boolean }> {
    const envelope = await apiRequest<Envelope<{ has_password: boolean }>>(`/v1/teacher/real-exams/${id}/password`, {
      method: 'POST',
      body: { exam_password: password },
    });
    return unwrap(envelope, 'Could not set exam password.');
  },

  /** GET /teacher/real-exams/{id}/attempts — get exam attempts. */
  async getAttempts(id: number, params?: {
    filter?: string;
    page?: number;
    perPage?: number;
  }): Promise<Paginated<Attempt>> {
    const body = await apiRequest<Paginated<Attempt>>(`/v1/teacher/real-exams/${id}/attempts`, {
      query: params,
    });
    return body;
  },

  /** GET /teacher/real-exams/{id}/students — get assigned students. */
  async getAssignedStudents(id: number, params?: {
    page?: number;
    perPage?: number;
  }): Promise<Paginated<User>> {
    const body = await apiRequest<Paginated<User>>(`/v1/teacher/real-exams/${id}/students`, {
      query: params,
    });
    return body;
  },

  /** POST /teacher/real-exams/{id}/students — assign students to exam. */
  async assignStudents(id: number, studentIds: number[]): Promise<{
    assigned: number[];
    skipped: Array<{ student_id: number; reason: string }>;
    total_assigned: number;
  }> {
    const envelope = await apiRequest<Envelope<{
      assigned: number[];
      skipped: Array<{ student_id: number; reason: string }>;
      total_assigned: number;
    }>>(`/v1/teacher/real-exams/${id}/students`, {
      method: 'POST',
      body: { student_ids: studentIds },
    });
    return unwrap(envelope, 'Could not assign students.');
  },

  /** DELETE /teacher/real-exams/{id}/students/{studentId} — unassign student. */
  async unassignStudent(id: number, studentId: number): Promise<void> {
    await apiRequest(`/v1/teacher/real-exams/${id}/students/${studentId}`, {
      method: 'DELETE',
    });
  },

  /** GET /teacher/departments/{departmentId}/students — get students by department. */
  async getDepartmentStudents(departmentId: number, params?: {
    search?: string;
    page?: number;
    perPage?: number;
  }): Promise<Paginated<User>> {
    const body = await apiRequest<Paginated<User>>(`/v1/teacher/departments/${departmentId}/students`, {
      query: params,
    });
    return body;
  },

  /** POST /teacher/real-exams/{examId}/attempts/{attemptId}/grade — grade attempt. */
  async gradeAttempt(examId: number, attemptId: number, answers: Array<{
    question_id: number;
    is_correct: boolean;
    points: number;
    grading_notes?: string;
  }>): Promise<{
    graded: number[];
    skipped: Array<{ question_id: number; reason: string }>;
    updated_score: number;
    correct_answers: number;
    wrong_answers: number;
    total_points: number;
    max_points: number;
  }> {
    const envelope = await apiRequest<Envelope<{
      graded: number[];
      skipped: Array<{ question_id: number; reason: string }>;
      updated_score: number;
      correct_answers: number;
      wrong_answers: number;
      total_points: number;
      max_points: number;
    }>>(`/v1/teacher/real-exams/${examId}/attempts/${attemptId}/grade`, {
      method: 'POST',
      body: { answers },
    });
    return unwrap(envelope, 'Could not grade attempt.');
  },

  /** GET /teacher/real-exams/{examId}/results/export — export exam results as Excel. */
  async exportResults(examId: number): Promise<Blob> {
    return apiBlob(`/v1/teacher/real-exams/${examId}/results/export`);
  },
};

// ---------------------------------------------------------------------------
// Academic Organization
// ---------------------------------------------------------------------------

export const academicApi = {
  async getSettings(signal?: AbortSignal) {
    return apiRequest<any>('/v1/academic/settings', { signal });
  },
  async updateSettings(data: Record<string, unknown>) {
    return apiRequest<any>('/v1/academic/settings', { method: 'PUT', body: data });
  },
  async listLevels(params?: { department_id?: number; is_active?: boolean }, signal?: AbortSignal) {
    return apiRequest<any>('/v1/academic/levels', { query: params ?? {}, signal });
  },
  async createLevel(data: Record<string, unknown>) {
    return apiRequest<any>('/v1/academic/levels', { method: 'POST', body: data });
  },
  async updateLevel(id: number, data: Record<string, unknown>) {
    return apiRequest<any>(`/v1/academic/levels/${id}`, { method: 'PUT', body: data });
  },
  async deleteLevel(id: number) {
    await apiRequest(`/v1/academic/levels/${id}`, { method: 'DELETE' });
  },
  async listSections(params?: { academic_level_id?: number; is_active?: boolean }, signal?: AbortSignal) {
    return apiRequest<any>('/v1/academic/sections', { query: params ?? {}, signal });
  },
  async createSection(data: Record<string, unknown>) {
    return apiRequest<any>('/v1/academic/sections', { method: 'POST', body: data });
  },
  async updateSection(id: number, data: Record<string, unknown>) {
    return apiRequest<any>(`/v1/academic/sections/${id}`, { method: 'PUT', body: data });
  },
  async deleteSection(id: number) {
    await apiRequest(`/v1/academic/sections/${id}`, { method: 'DELETE' });
  },
  async listEnrollments(params?: Record<string, QueryValue>, signal?: AbortSignal) {
    return apiRequest<any>('/v1/academic/enrollments', { query: params ?? {}, signal });
  },
  async enroll(data: Record<string, unknown>) {
    return apiRequest<any>('/v1/academic/enrollments', { method: 'POST', body: data });
  },
  async bulkEnroll(data: Record<string, unknown>) {
    return apiRequest<any>('/v1/academic/enrollments/bulk', { method: 'POST', body: data });
  },
  async transfer(id: number, data: Record<string, unknown>) {
    return apiRequest<any>(`/v1/academic/enrollments/${id}/transfer`, { method: 'PUT', body: data });
  },
  async promote(id: number, data: Record<string, unknown>) {
    return apiRequest<any>(`/v1/academic/enrollments/${id}/promote`, { method: 'PUT', body: data });
  },
  async history(userId: number, signal?: AbortSignal) {
    return apiRequest<any>(`/v1/academic/enrollments/history/${userId}`, { signal });
  },
  async assignExam(examId: number, targetType: string, targetIds: number[] = []) {
    return apiRequest<any>(`/v1/exams/${examId}/academic-assign`, {
      method: 'POST',
      body: { target_type: targetType, target_ids: targetIds },
    });
  },
};

// ---------------------------------------------------------------------------
// Shared helpers derived from backend-exposed fields only
// ---------------------------------------------------------------------------

/**
 * Whether the backend will route this exam through the Real Exam flow.
 * `RealExamService::isRealExam()` resolves the same signals server-side:
 * category slug `real-exam` (or `realexam`) / the category's `real_state`
 * mode, which ExamResource exposes through `allowed_modes`.
 */
export function isRealExam(exam: Pick<Exam, 'category' | 'allowed_modes' | 'has_password'>): boolean {
  const slug = (exam.category?.slug ?? '').toLowerCase().replace(/_/g, '-');
  if (slug === 'real-exam' || slug === 'realexam') return true;
  if (exam.allowed_modes?.includes('real_state')) return true;
  return false;
}

/**
 * Mode to send to the standard start endpoint: the official `test` mode when
 * the exam allows it, otherwise the first mode the backend declares.
 */
export function pickMode(exam: Pick<Exam, 'allowed_modes'>): string {
  const modes = exam.allowed_modes ?? [];
  if (modes.includes('test')) return 'test';
  if (modes.length > 0) return modes[0];
  return 'test';
}

/** Question types the backend grades from a selected option. */
export const OPTION_QUESTION_TYPES = new Set([
  'multiple_choice',
  'mcq',
  'true_false',
  'single_choice',
  'multiple',
]);

// ---------------------------------------------------------------------------
// Admin exam management
//
// Every function below was verified against the running local backend
// (TeacherRealExamController, QuestionController, PassageController and the
// department/category routes) by creating a real exam and inspecting the
// exact payloads — see scripts/seed-dev-exam-fixture.mjs for the fixture.
// The teacherApi above was written speculatively (wrong unwrap shape and
// field names for this backend); adminExamApi is the verified contract.
// ---------------------------------------------------------------------------

export type AdminExamLifecycleAction = 'ready' | 'start' | 'complete' | 'revert-to-draft';

/**
 * Input accepted by POST/PATCH /v1/teacher/real-exams (StoreExamRequest).
 * POST requires exam_title, department_id, total_time (1–480) and
 * exam_password (4–100 chars); PATCH accepts any subset.
 * The backend now accepts either a single department_id or an array of department_ids
 * for creating exams across multiple departments.
 */
export interface AdminExamInput {
  exam_title?: string;
  description?: string | null;
  instructions?: string | null;
  department_id?: number;
  department_ids?: number[];
  total_time?: number;
  passing_percentage?: number;
  exam_password?: string;
  question_ids?: number[];
  settings?: Partial<AdminRealExamSettings>;
}

/** Input accepted by POST/PUT /v1/questions (StoreQuestionRequest rules). */
export interface AdminQuestionInput {
  exam_id?: number;
  question_type: string;
  question_text: string;
  points?: number;
  difficulty?: string;
  explanation?: string;
  question_image?: string;
  answer?: string;
  /** `null` explicitly detaches the passage on update (omitting it keeps the old one). */
  passage_id?: number | null;
  /** Backend requires BOTH question_option and option_text with the same text. */
  options?: {
    question_option: string;
    option_text: string;
    option_type: 'mc' | 'tf' | 'truefalse' | 'matching';
    is_correct: boolean;
  }[];
  matching_pairs?: {
    left_item: string;
    right_item: string;
  }[];
  /** New format for matching questions with separate Column A and Column B */
  matching_data?: {
    left_items: { text: string; correct_option_id: number | null }[];
    right_options: { text: string }[];
  };
  instructions?: string;
}

function unwrapPage<T>(envelope: Envelope<LaravelPaginator<T>> | null, fallback: string) {
  const paginator = unwrap(envelope, fallback);
  return {
    items: paginator.data ?? [],
    lastPage: paginator.last_page ?? 1,
    total: paginator.total ?? (paginator.data?.length ?? 0),
    currentPage: paginator.current_page ?? 1,
  };
}

/**
 * The signed-in user's role, read from the profile the auth provider caches in
 * localStorage. Used only to pick the right student source — the server still
 * authorises every request on its own.
 */
function cachedRoleSlug(): string | null {
  try {
    const raw = window.localStorage.getItem('ofijan.student.user.v1');
    if (!raw) return null;
    const cached = JSON.parse(raw) as { role_slug?: unknown };
    return typeof cached?.role_slug === 'string' ? cached.role_slug : null;
  } catch {
    return null;
  }
}

/** One row of GET /teacher/students (the teacher's own student roster). */
interface TeacherRosterRow {
  student_id: number;
  student?: {
    id: number;
    name: string;
    email: string;
    is_active?: boolean | null;
    department_id?: number | null;
  } | null;
}

/** Exam category slug whose departments may sit an official examination. */
const EXIT_EXAM_CATEGORY_SLUG = 'exit-exam';

/** Resolved slug → id lookups; the category list is reference data. */
const examCategoryIdCache = new Map<string, number>();

/**
 * Resolve an exam category id from its slug via the public categories
 * endpoint. Returns null when the category cannot be resolved so callers fall
 * back to the unrestricted list instead of showing an empty picker.
 */
async function resolveExamCategoryId(
  slug: string,
  signal?: AbortSignal,
): Promise<number | null> {
  const cached = examCategoryIdCache.get(slug);
  if (cached !== undefined) return cached;

  try {
    const envelope = await apiRequest<
      Envelope<{ id: number; name: string; slug?: string | null }[]>
    >('/v1/exam-categories', { query: { per_page: 100 }, signal });
    const rows = envelope?.data ?? [];
    const normalise = (value: unknown) =>
      String(value ?? '').trim().toLowerCase().replace(/[\s_]+/g, '-');
    const match =
      rows.find((category) => normalise(category.slug) === slug) ??
      rows.find((category) => normalise(category.name) === slug);
    if (!match) return null;

    const id = Number(match.id);
    if (!Number.isFinite(id)) return null;

    examCategoryIdCache.set(slug, id);
    return id;
  } catch {
    return null;
  }
}

export const adminExamApi = {
  /**
   * GET /v1/teacher/real-exams — the admin passes the teacher-ownership
   * check (TeacherRoleFilter grants admins every teacher scope), so this is
   * the authoritative governed-exam list with attempts/assignment counts.
   */
  async listExams(signal?: AbortSignal): Promise<{
    items: AdminRealExam[];
    lastPage: number;
    total: number;
  }> {
    const items: AdminRealExam[] = [];
    let lastPage = 1;
    let total = 0;
    for (let page = 1; page <= 10; page += 1) {
      const envelope = await apiRequest<Envelope<LaravelPaginator<AdminRealExam>>>(
        '/v1/teacher/real-exams',
        { query: { page, per_page: 100 }, signal },
      );
      const batch = unwrapPage(envelope, 'Could not load the examinations.');
      items.push(...batch.items);
      lastPage = batch.lastPage;
      total = batch.total;
      if (page >= lastPage) break;
    }
    return { items, lastPage, total };
  },

  /** GET /v1/content/exams — joins created_at/updated_at/academic_year in. */
  async listContentMeta(signal?: AbortSignal): Promise<
    Record<
      number,
      {
        created_at?: string | null;
        updated_at?: string | null;
        academic_year?: string | null;
        course_id?: number | null;
        allowed_modes?: string[] | null;
      }
    >
  > {
    const meta: Record<number, { created_at?: string | null; updated_at?: string | null }> = {};
    for (let page = 1; page <= 10; page += 1) {
      const body = await apiRequest<{
        data?: { id: number; created_at?: string | null; updated_at?: string | null }[];
        meta?: { pagination?: { total_pages?: number } };
      }>('/v1/content/exams', { query: { page, per_page: 100 }, signal });
      for (const row of body?.data ?? []) {
        meta[row.id] = { created_at: row.created_at, updated_at: row.updated_at };
      }
      if (page >= (body?.meta?.pagination?.total_pages ?? 1)) break;
    }
    return meta;
  },

  /**
   * The whole exam catalogue (legacy/imported exams included) with just the
   * fields needed to attribute exams to departments. Real Exams are not in
   * here on every server build, so callers merge both sources and de-duplicate
   * by exam id.
   */
  async examCatalogue(signal?: AbortSignal): Promise<
    {
      id: number;
      exam_title?: string | null;
      department_id?: number | null;
      questions_count?: number;
      category?: { id?: number; name?: string | null; slug?: string | null } | null;
    }[]
  > {
    const rows: {
      id: number;
      exam_title?: string | null;
      department_id?: number | null;
      questions_count?: number;
      category?: { id?: number; name?: string | null; slug?: string | null } | null;
    }[] = [];
    for (let page = 1; page <= 10; page += 1) {
      const body = await apiRequest<{
        data?: {
          id: number;
          exam_title?: string | null;
          department_id?: number | null;
          questions_count?: number;
          category?: { id?: number; name?: string | null; slug?: string | null } | null;
        }[];
      }>('/v1/content/exams', { query: { page, per_page: 100 }, signal });
      const pageRows = body?.data ?? [];
      rows.push(...pageRows);
      if (pageRows.length < 100) break;
    }
    return rows;
  },

  /** GET /v1/teacher/real-exams/{id} — full decorate incl. assigned_students. */
  async showExam(id: number | string, signal?: AbortSignal): Promise<AdminRealExam> {
    const envelope = await apiRequest<Envelope<AdminRealExam>>(`/v1/teacher/real-exams/${id}`, {
      signal,
    });
    return unwrap(envelope, 'Could not load this examination.');
  },

  /** POST /v1/teacher/real-exams — always created in the draft state. */
  async createExam(data: AdminExamInput): Promise<AdminRealExam> {
    const envelope = await apiRequest<Envelope<AdminRealExam>>('/v1/teacher/real-exams', {
      method: 'POST',
      body: data,
    });
    return unwrap(envelope, 'Could not create the examination.');
  },

  /** PATCH /v1/teacher/real-exams/{id} — blocked server-side once started. */
  async updateExam(id: number, data: AdminExamInput): Promise<AdminRealExam> {
    const envelope = await apiRequest<Envelope<AdminRealExam>>(`/v1/teacher/real-exams/${id}`, {
      method: 'PATCH',
      body: data,
    });
    return unwrap(envelope, 'Could not update the examination.');
  },

  /** POST /v1/teacher/real-exams/{id}/{ready|start|complete|revert-to-draft}. */
  async transition(
    id: number,
    action: AdminExamLifecycleAction,
  ): Promise<AdminRealExam> {
    const envelope = await apiRequest<Envelope<AdminRealExam>>(
      `/v1/teacher/real-exams/${id}/${action}`,
      { method: 'POST', body: {} },
    );
    return unwrap(envelope, `Could not ${action} the examination.`);
  },

  /** POST /v1/teacher/real-exams/{id}/password — plaintext never returned. */
  async setExamPassword(id: number, examPassword: string): Promise<{ has_password: boolean }> {
    const envelope = await apiRequest<Envelope<{ has_password: boolean }>>(
      `/v1/teacher/real-exams/${id}/password`,
      { method: 'POST', body: { exam_password: examPassword } },
    );
    return unwrap(envelope, 'Could not set the exam password.');
  },

  /** GET /v1/teacher/real-exams/{id}/attempts — one page of staff attempts. */
  async listAttempts(
    id: number,
    params: { filter?: string; page?: number } = {},
    signal?: AbortSignal,
  ): Promise<{ items: ExamAttemptRow[]; lastPage: number; total: number }> {
    const envelope = await apiRequest<Envelope<LaravelPaginator<ExamAttemptRow>>>(
      `/v1/teacher/real-exams/${id}/attempts`,
      { query: params, signal },
    );
    const page = unwrapPage(envelope, 'Could not load the attempts.');
    return { items: page.items, lastPage: page.lastPage, total: page.total };
  },

  /** GET /v1/teacher/real-exams/{id}/students — assigned students (pivot). */
  async listAssigned(
    id: number,
    page = 1,
    signal?: AbortSignal,
  ): Promise<{ items: ExamAssignmentRow[]; lastPage: number; total: number }> {
    const envelope = await apiRequest<Envelope<LaravelPaginator<ExamAssignmentRow>>>(
      `/v1/teacher/real-exams/${id}/students`,
      { query: { page, per_page: 50 }, signal },
    );
    const paginator = unwrapPage(envelope, 'Could not load the assigned students.');
    return { items: paginator.items, lastPage: paginator.lastPage, total: paginator.total };
  },

  /** POST /v1/teacher/real-exams/{id}/students — idempotent bulk assign. */
  async assignStudents(
    id: number,
    studentIds: number[],
  ): Promise<{
    assigned: number[];
    skipped: { student_id?: number; studentId?: number; reason?: string }[];
    total_assigned: number;
  }> {
    const envelope = await apiRequest<Envelope<{
      assigned: number[];
      skipped: { student_id?: number; studentId?: number; reason?: string }[];
      total_assigned: number;
    }>>(`/v1/teacher/real-exams/${id}/students`, {
      method: 'POST',
      body: { student_ids: studentIds },
    });
    return unwrap(envelope, 'Could not assign the selected students.');
  },

  /** DELETE /v1/teacher/real-exams/{id}/students/{studentId} — pre-start only. */
  async unassignStudent(id: number, studentId: number): Promise<void> {
    await apiRequest(`/v1/teacher/real-exams/${id}/students/${studentId}`, {
      method: 'DELETE',
    });
  },

  /**
   * Students the exam may be assigned to, scoped to one department.
   *
   * Teachers may only assign students on their own roster — the assign endpoint
   * rejects anybody else — so the teacher portal reads GET /teacher/students.
   * Admins may assign any student, so the admin portal reads
   * GET /v1/admin/users?role=student. The old
   * `/v1/teacher/departments/{id}/students` route does not exist on the server
   * (404), which left this picker empty for every role.
   */
  async departmentStudents(
    departmentId: number,
    params: { search?: string; page?: number; per_page?: number } = {},
    signal?: AbortSignal,
  ): Promise<{ items: DepartmentStudent[]; lastPage: number; total: number }> {
    const perPage = params.per_page ?? 100;
    const search = (params.search ?? '').trim().toLowerCase();
    // A row without a department cannot be proven to match, but the server
    // refuses to assign outside the exam department anyway, so keep it visible.
    const inScope = (id: number | null | undefined) =>
      id == null || Number(id) === departmentId;

    if (cachedRoleSlug() === 'admin') {
      const page = await adminApi.listUsers({
        role: 'student',
        search: params.search,
        perPage,
        page: params.page,
      });
      const items = page.data
        .map((user) => ({
          id: user.id,
          name: user.name,
          email: user.email,
          department_id: userDepartmentId(user),
          is_active: user.is_active,
        }))
        .filter((student) => inScope(student.department_id));
      return {
        items,
        lastPage: page.meta?.last_page ?? 1,
        total: items.length,
      };
    }

    const roster = await apiRequest<LaravelPaginator<TeacherRosterRow>>('/teacher/students', {
      query: { per_page: perPage, page: params.page },
      signal,
    });
    const items = (roster.data ?? [])
      .map((row) => row.student)
      .filter((student): student is NonNullable<typeof student> => Boolean(student))
      .filter((student) => !search || `${student.name} ${student.email}`.toLowerCase().includes(search))
      .filter((student) => inScope(student.department_id))
      .map((student) => ({
        id: student.id,
        name: student.name,
        email: student.email,
        department_id: student.department_id ?? null,
        is_active: student.is_active ?? true,
      }));
    return { items, lastPage: roster.last_page ?? 1, total: items.length };
  },

  /**
   * GET /v1/questions?exam_id=X — the staff question list (QuestionResource,
   * includes options with the answer key for admins). Custom pagination in
   * `meta.pagination` rather than a Laravel paginator.
   */
  async examQuestions(
    examId: number,
    signal?: AbortSignal,
  ): Promise<{ items: AdminQuestionRow[]; meta: QuestionListMeta }> {
    const body = await apiRequest<{
      success?: boolean;
      message?: string;
      data?: AdminQuestionRow[];
      meta?: { pagination?: QuestionListMeta };
      errors?: Record<string, string[]>;
    }>('/v1/questions', { query: { exam_id: examId, per_page: 100 }, signal });
    if (body?.success === false) {
      throw new ApiError(body.message || 'Could not load the questions.', 400, 'http', undefined, body.errors);
    }
    return {
      items: body?.data ?? [],
      meta: body?.meta?.pagination ?? { current_page: 1, per_page: 100, total: body?.data?.length ?? 0, total_pages: 1 },
    };
  },

  /** POST /v1/questions — the ExamQuestionObserver attaches it to the exam. */
  async createQuestion(data: AdminQuestionInput): Promise<AdminQuestionRow> {
    const envelope = await apiRequest<Envelope<AdminQuestionRow>>('/v1/questions', {
      method: 'POST',
      body: data,
    });
    return unwrap(envelope, 'Could not create the question.');
  },

  /** PUT /v1/questions/{id} — options are replaced wholesale when provided. */
  async updateQuestion(id: number, data: AdminQuestionInput): Promise<AdminQuestionRow> {
    const envelope = await apiRequest<Envelope<AdminQuestionRow>>(`/v1/questions/${id}`, {
      method: 'PUT',
      body: data,
    });
    return unwrap(envelope, 'Could not update the question.');
  },

  /**
   * POST /v1/instructions — question-level instructions live in the polymorphic
   * `instructions` table, NOT on the question body: the backend silently ignores
   * an `instructions` field on POST/PUT /v1/questions (verified live, 200 with no
   * effect). `context_type` must be the fully-qualified Question model.
   */
  async createQuestionInstruction(questionId: number, content: string): Promise<AdminInstructionRow> {
    const body = await apiRequest<unknown>('/v1/instructions', {
      method: 'POST',
      body: {
        content,
        type: 'question',
        context_type: 'App\\Models\\Question',
        context_id: questionId,
      },
    });
    return unwrapInstruction(body, 'Could not save the question instructions.');
  },

  /** PUT /v1/instructions/{id} — replaces the content of one instruction row. */
  async updateQuestionInstruction(instructionId: number, content: string): Promise<AdminInstructionRow> {
    const body = await apiRequest<unknown>(`/v1/instructions/${instructionId}`, {
      method: 'PUT',
      body: { content },
    });
    return unwrapInstruction(body, 'Could not update the question instructions.');
  },

  /** DELETE /v1/instructions/{id} — used when the instructions field is cleared. */
  async deleteQuestionInstruction(instructionId: number): Promise<void> {
    await apiRequest<unknown>(`/v1/instructions/${instructionId}`, { method: 'DELETE' });
  },

  /** DELETE /v1/questions/{id} — blocked server-side once attempts exist. */
  async deleteQuestion(id: number): Promise<void> {
    await apiRequest(`/v1/questions/${id}`, { method: 'DELETE' });
  },

  /** POST /v1/questions/multiple — bulk import; one bad item rejects the batch. */
  async bulkCreateQuestions(questions: AdminQuestionInput[]): Promise<AdminQuestionRow[]> {
    const envelope = await apiRequest<Envelope<AdminQuestionRow[]>>('/v1/questions/multiple', {
      method: 'POST',
      body: { questions },
    });
    return unwrap(envelope, 'Could not import the questions.');
  },

  /** GET /v1/teacher/exams/{id}/structure — staff structure + instructions. */
  async getStructure(
    examId: number,
    signal?: AbortSignal,
  ): Promise<ExamStructureData> {
    const envelope = await apiRequest<Envelope<ExamStructureData>>(
      `/v1/teacher/exams/${examId}/structure`,
      { signal },
    );
    return unwrap(envelope, 'Could not load the exam structure.');
  },

  /** PUT /v1/teacher/exams/{id}/structure — instructions is a plain string. */
  async putStructure(
    examId: number,
    data: { instructions: string; sections: unknown[] },
  ): Promise<ExamStructureData> {
    const envelope = await apiRequest<Envelope<ExamStructureData>>(
      `/v1/teacher/exams/${examId}/structure`,
      { method: 'PUT', body: data },
    );
    return unwrap(envelope, 'Could not save the exam instructions.');
  },

  /**
   * GET /v1/departments/list-all or /v1/departments — reference list for
   * filters and pickers.
   *
   * `options.examCategorySlug` narrows the result to departments filed under
   * that exam category. The backend ignores `?exam_category_id=` (verified
   * live: the param returns all 165 rows), so the narrowing happens here on
   * the raw rows, which still carry `exam_category_id`.
   */
  async departments(
    signal?: AbortSignal,
    options: { examCategorySlug?: string | null } = {},
  ): Promise<{ id: number; name: string; college?: string | null; abbreviation?: string | null }[]> {
    const categoryId = options.examCategorySlug
      ? await resolveExamCategoryId(options.examCategorySlug, signal)
      : null;
    const matchesCategory = (raw: any) =>
      categoryId === null || Number(raw?.exam_category_id) === categoryId;

    const normalizeRow = (
      raw: any,
      collegeLookup?: Map<number, { name: string; abbreviation?: string | null }>
    ) => {
      let collegeName: string | null = null;
      let abbr: string | null = null;

      if (raw.college && typeof raw.college === 'object') {
        collegeName = typeof raw.college.name === 'string' ? raw.college.name.trim() : null;
        abbr = typeof raw.college.abbreviation === 'string' ? raw.college.abbreviation.trim() : null;
      } else if (typeof raw.college === 'string' && raw.college.trim()) {
        collegeName = raw.college.trim();
      }

      if (!collegeName && raw.college_id && collegeLookup?.has(Number(raw.college_id))) {
        const found = collegeLookup.get(Number(raw.college_id))!;
        collegeName = found.name;
        if (!abbr) abbr = found.abbreviation ?? null;
      }

      if (!abbr && typeof raw.abbreviation === 'string' && raw.abbreviation.trim()) {
        abbr = raw.abbreviation.trim();
      }

      return {
        id: Number(raw.id),
        name: String(raw.name ?? '').trim(),
        college: collegeName,
        abbreviation: abbr,
      };
    };

    // Load college lookup dictionary if available to enrich departments
    const collegeLookup = new Map<number, { name: string; abbreviation?: string | null }>();
    try {
      const colRes = await apiRequest<{
        data?: Array<{ id: number; name: string; abbreviation?: string | null }>;
      }>('/v1/colleges', { query: { per_page: 100 }, signal });
      for (const c of colRes?.data ?? []) {
        collegeLookup.set(Number(c.id), {
          name: String(c.name ?? '').trim(),
          abbreviation: c.abbreviation ? String(c.abbreviation).trim() : null,
        });
      }
    } catch {
      // Non-fatal if colleges endpoint fails
    }

    try {
      // First try /v1/departments/list-all which returns all departments at once without pagination cap
      const envelope = await apiRequest<{
        success?: boolean;
        data?: any[];
      }>('/v1/departments/list-all', { signal });

      if (envelope && Array.isArray(envelope.data) && envelope.data.length > 0) {
        return envelope.data
          .filter((d) => d && d.id && matchesCategory(d))
          .map((d) => normalizeRow(d, collegeLookup))
          .sort((a, b) => a.name.localeCompare(b.name));
      }
    } catch {
      // Fallback to paginated /v1/departments
    }

    const items: { id: number; name: string; college?: string | null; abbreviation?: string | null }[] = [];
    const seen = new Set<number>();
    let totalPages = 1;

    for (let page = 1; page <= 30; page += 1) {
      const response = await apiRequest<any>('/v1/departments', {
        query: { page, per_page: 100 },
        signal,
      });

      let pageItems: any[] = [];
      if (Array.isArray(response)) {
        pageItems = response;
      } else if (response && typeof response === 'object') {
        if (Array.isArray(response.data)) {
          pageItems = response.data;
        } else if (response.data && Array.isArray(response.data.data)) {
          pageItems = response.data.data;
        }

        const metaPagination = response.meta?.pagination;
        const pageTotal = Number(
          metaPagination?.total_pages ??
          response.meta?.last_page ??
          response.last_page ??
          response.data?.last_page ??
          1
        );
        if (pageTotal > totalPages) {
          totalPages = pageTotal;
        }
      }

      for (const row of pageItems) {
        if (!row || !row.id || !matchesCategory(row)) continue;
        const id = Number(row.id);
        if (!seen.has(id)) {
          seen.add(id);
          items.push(normalizeRow(row, collegeLookup));
        }
      }

      if (page >= totalPages || pageItems.length === 0) break;
    }

    return items.sort((a, b) => a.name.localeCompare(b.name));
  },

  /**
   * Departments eligible for an official examination: only those filed under
   * the Exit Exam category. Every exam-targeting picker uses this; user
   * management keeps the unrestricted `departments()` list.
   */
  async exitExamDepartments(
    signal?: AbortSignal,
  ): Promise<{ id: number; name: string; college?: string | null; abbreviation?: string | null }[]> {
    return this.departments(signal, { examCategorySlug: EXIT_EXAM_CATEGORY_SLUG });
  },

  /** GET /v1/exam-categories — the Real Exam category is fetched, never hardcoded. */
  async categories(signal?: AbortSignal): Promise<{ id: number; name: string; slug?: string | null }[]> {
    const envelope = await apiRequest<Envelope<{ id: number; name: string; slug?: string | null }[]>>(
      '/v1/exam-categories',
      { query: { per_page: 100 }, signal },
    );
    return unwrap(envelope, 'Could not load the exam categories.');
  },

  /** GET /v1/passages — reusable reading passages (PassageController@index). */
  async passages(signal?: AbortSignal): Promise<PassageRow[]> {
    const body = await apiRequest<{ data?: PassageRow[] } | PassageRow[] | Envelope<PassageRow[]>>(
      '/v1/passages',
      { query: { per_page: 100 }, signal },
    );
    if (Array.isArray(body)) return body;
    if (Array.isArray((body as { data?: PassageRow[] })?.data)) {
      return (body as { data: PassageRow[] }).data;
    }
    return unwrap(body as Envelope<PassageRow[]>, 'Could not load the passages.');
  },

  /** POST /v1/passages — { title?, content } (PassageController::store). */
  async createPassage(data: { title?: string; content: string }): Promise<PassageRow> {
    const envelope = await apiRequest<Envelope<PassageRow>>('/v1/passages', {
      method: 'POST',
      body: data,
    });
    return unwrap(envelope, 'Could not create the passage.');
  },

  /**
   * PUT /v1/passages/{id} — update a passage's title/content (verified via
   * OPTIONS on the live API: GET,HEAD,PUT,DELETE are allowed). Accepts either
   * the bare passage object or the `{data}` envelope.
   */
  async updatePassage(
    id: number,
    data: { title?: string | null; content: string },
  ): Promise<PassageRow> {
    const body = await apiRequest<unknown>(`/v1/passages/${id}`, {
      method: 'PUT',
      body: data,
    });
    const root = (body ?? {}) as Record<string, unknown>;
    const row = (root.data !== undefined && root.data !== null ? root.data : root) as PassageRow;
    if (!row || typeof row !== 'object' || row.id === undefined) {
      throw new ApiError('Could not update the passage.', 502, 'parse');
    }
    return row;
  },

  /** DELETE /v1/passages/{id} — removal is server-verified by the caller list. */
  async deletePassage(id: number): Promise<void> {
    await apiRequest<unknown>(`/v1/passages/${id}`, { method: 'DELETE' });
  },

  /**
   * DELETE /v1/exams/{id} — the backend refuses to delete exams with attempt
   * history; the UI additionally hides this until attempts reach zero.
   */
  async deleteExam(id: number): Promise<void> {
    await apiRequest(`/v1/exams/${id}`, { method: 'DELETE' });
  },
};

// ---------------------------------------------------------------------------
// DOCX question import
// ---------------------------------------------------------------------------

export interface DocxImageDraft {
  source: string | null;
  filename?: string | null;
  caption?: string | null;
  alt?: string | null;
  exists: boolean;
  preview_url?: string | null;
}

export interface DocxOptionDraft {
  label: string;
  text: string;
  is_correct: boolean;
}

export interface DocxProblem {
  code: string;
  message: string;
}

export interface DocxQuestionDraft {
  position: number;
  source_number?: number | null;
  reference?: string | null;
  question_type: string;
  question_text: string;
  options: DocxOptionDraft[];
  answer?: string | null;
  blank_answers?: string[];
  explanation?: string | null;
  expected_answer?: string | null;
  points: number;
  difficulty?: string | null;
  section?: { title: string } | null;
  passage?: {
    key: string;
    title?: string | null;
    instruction?: string | null;
    content: string;
    images: DocxImageDraft[];
    confirmed?: boolean;
  } | null;
  matching?: {
    column_a: string[];
    column_b: string[];
    pairs: { left: number; right: string }[];
  };
  images: DocxImageDraft[];
  tables?: unknown[];
  problems?: DocxProblem[];
}

export interface DocxDraftRow {
  id: number;
  position: number;
  status: 'draft' | 'skipped' | 'imported' | 'failed';
  question_id: number | null;
  error: string | null;
  imported_at?: string | null;
  problems: DocxProblem[];
  payload: DocxQuestionDraft;
  can_import: boolean;
}

export interface DocxImportStats {
  detected?: number;
  valid?: number;
  needs_review?: number;
  missing_answers?: number;
  invalid_structures?: number;
  possible_duplicates?: number;
  missing_media?: number;
  total_points?: number;
  passages?: number;
  sections?: number;
  images?: number;
  tables?: number;
  imported?: number;
  remaining?: number;
  by_type?: Record<string, number>;
  [key: string]: number | Record<string, number> | undefined;
}

export interface DocxImportRow {
  id: number;
  exam_id: number;
  exam_title?: string | null;
  uploaded_by?: { id: number; name: string } | null;
  original_filename: string;
  size: number;
  status: 'uploaded' | 'extracted' | 'importing' | 'imported' | 'partial' | 'failed';
  stats: DocxImportStats | null;
  warnings: string[];
  error: string | null;
  repeat_upload?: boolean;
  created_at?: string | null;
  imported_at?: string | null;
  settings?: Record<string, unknown> | null;
  questions?: DocxDraftRow[];
}

export interface DocxImportRunResult {
  import: DocxImportRow;
  report: {
    imported: { id: number; question_id: number; position: number }[];
    skipped: { id: number; reason: string }[];
    failed: { id: number; reason: string; problems?: string[] }[];
  };
  summary: {
    detected: number;
    imported: number;
    skipped: number;
    failed: number;
    remaining: number;
  };
}

export const docxImportApi = {
  /** POST /v1/teacher/real-exams/{id}/docx-imports — upload and extract. */
  async upload(
    examId: number,
    file: File,
    options: { force?: boolean; create_sections?: boolean; topic_id?: number | null } = {},
  ): Promise<DocxImportRow> {
    const form = new FormData();
    form.append('file', file);
    if (options.force) form.append('force', '1');
    if (options.create_sections !== undefined) form.append('create_sections', options.create_sections ? '1' : '0');
    if (options.topic_id) form.append('topic_id', String(options.topic_id));

    const envelope = await apiRequest<Envelope<DocxImportRow>>(
      `/v1/teacher/real-exams/${examId}/docx-imports`,
      { method: 'POST', body: form, timeoutMs: 180_000 },
    );
    return unwrap(envelope, 'Could not read the uploaded document.');
  },

  /** GET /v1/teacher/real-exams/{id}/docx-imports — upload history. */
  async history(
    examId: number,
    signal?: AbortSignal,
  ): Promise<Pick<DocxImportRow, 'id' | 'original_filename' | 'size' | 'status' | 'stats' | 'error' | 'created_at' | 'imported_at'>[]> {
    const envelope = await apiRequest<Envelope<{ items: DocxImportRow[] }>>(
      `/v1/teacher/real-exams/${examId}/docx-imports`,
      { signal },
    );
    return unwrap(envelope, 'Could not load the import history.').items ?? [];
  },

  /** GET /v1/teacher/docx-imports/{id} — import with its reviewable drafts. */
  async show(id: number, signal?: AbortSignal): Promise<DocxImportRow> {
    const envelope = await apiRequest<Envelope<DocxImportRow>>(`/v1/teacher/docx-imports/${id}`, {
      signal,
    });
    return unwrap(envelope, 'Could not load the extracted questions.');
  },

  /** POST /v1/teacher/docx-imports/{id}/extract — retry extraction. */
  async extract(id: number): Promise<DocxImportRow> {
    const envelope = await apiRequest<Envelope<DocxImportRow>>(
      `/v1/teacher/docx-imports/${id}/extract`,
      { method: 'POST', body: {}, timeoutMs: 180_000 },
    );
    return unwrap(envelope, 'Could not read the document again.');
  },

  /** PATCH /v1/teacher/docx-imports/{id}/questions/{questionId} — edit a draft. */
  async updateDraft(
    importId: number,
    draftId: number,
    changes: Partial<DocxQuestionDraft>,
  ): Promise<DocxDraftRow> {
    const envelope = await apiRequest<Envelope<DocxDraftRow>>(
      `/v1/teacher/docx-imports/${importId}/questions/${draftId}`,
      { method: 'PATCH', body: changes },
    );
    return unwrap(envelope, 'Could not save the question changes.');
  },

  /** POST .../questions/{questionId}/{skip|restore}. */
  async setSkipped(
    importId: number,
    draftId: number,
    skipped: boolean,
  ): Promise<DocxDraftRow> {
    const envelope = await apiRequest<Envelope<DocxDraftRow>>(
      `/v1/teacher/docx-imports/${importId}/questions/${draftId}/${skipped ? 'skip' : 'restore'}`,
      { method: 'POST', body: {} },
    );
    return unwrap(envelope, skipped ? 'Could not skip the question.' : 'Could not restore the question.');
  },

  /** POST /v1/teacher/docx-imports/{id}/import — write the approved drafts. */
  async run(
    id: number,
    options: { question_ids?: number[]; approve?: boolean; create_sections?: boolean } = {},
  ): Promise<DocxImportRunResult> {
    const envelope = await apiRequest<Envelope<DocxImportRunResult>>(
      `/v1/teacher/docx-imports/${id}/import`,
      { method: 'POST', body: options, timeoutMs: 300_000 },
    );
    return unwrap(envelope, 'The questions could not be imported.');
  },

  /** DELETE /v1/teacher/docx-imports/{id} — remove an unimported upload. */
  async remove(id: number): Promise<void> {
    await apiRequest(`/v1/teacher/docx-imports/${id}`, { method: 'DELETE' });
  },

  /** GET /v1/teacher/docx-imports/template — the official Word template. */
  async template(): Promise<Blob> {
    const blob = await apiBlob('/v1/teacher/docx-imports/template');
    // When the route is missing the server answers with the SPA fallback: 200
    // text/html. Treating that as the template would hand the member an HTML
    // file named *.docx, so report the missing endpoint instead.
    const type = (blob.type || '').toLowerCase();
    if (type.includes('text/html') || type.includes('json')) {
      throw new ApiError(
        'The server does not implement GET /v1/teacher/docx-imports/template.',
        404,
        'http',
      );
    }
    return blob;
  },
};
