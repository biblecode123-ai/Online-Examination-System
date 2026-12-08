/**
 * Client for the invigilator assignment + examination reporting module
 * (`/api/v1/invigilation/*`). Every call is authorized server-side; this file
 * only shapes requests and results.
 */
import { apiBlob, apiRequest } from './api';
import type { Envelope } from './types';

const BASE = '/v1/invigilation';

async function data<T>(path: string, options: Parameters<typeof apiRequest>[1] = {}): Promise<T> {
  const envelope = await apiRequest<Envelope<T>>(path, options);
  if (!envelope || envelope.success === false) {
    throw new Error(envelope?.message || 'Request failed');
  }
  return envelope.data as T;
}

export interface AssignmentStatus {
  status: 'not_assigned' | 'partially_assigned' | 'fully_assigned' | 'assignment_updated';
  label: string;
  sections: number;
  assigned_sections: number;
  missing_sections: number;
}

export interface ExamSummary {
  id: number;
  exam_title: string;
  exam_type?: string | null;
  course?: { id: number; name: string; code: string } | null;
  academic_year?: string | null;
  department?: { id: number; name: string; abbreviation?: string } | null;
  lifecycle_status?: string | null;
  exam_date?: string | null;
  start_time?: string | null;
  end_time?: string | null;
  instructions?: string | null;
  sections_count: number;
  assignment_status?: AssignmentStatus | null;
}

export interface TeacherRow {
  id: number;
  name: string;
  email: string;
  staff_id: number;
  existing_assignments: number;
}

export interface SectionRow {
  id: number;
  title: string;
  heading?: string;
  instructions?: string | null;
  order: number;
  students_count: number;
  assignments?: AssignmentRow[];
  invigilators?: string[];
  reports_count?: number;
  is_assigned?: boolean;
  assignment_id?: number | null;
  co_invigilators?: string[];
  report?: ReportPayload | null;
  report_status?: string;
  assigned_at?: string | null;
}

export interface AssignmentRow {
  id: number;
  exam_id: number;
  exam_section_id: number;
  section_title?: string;
  invigilator: { id: number; name: string; email?: string } | null;
  assigned_by: number;
  assigned_at?: string | null;
  status: string;
  notes?: string | null;
}

export interface ReportPayload {
  id: number;
  status: string;
  revision_number: number;
  supersedes_report_id?: number | null;
  exam: {
    id: number;
    exam_title: string;
    course?: { name: string; code: string } | null;
    exam_date?: string | null;
    start_time?: string | null;
    end_time?: string | null;
    instructions?: string | null;
  };
  section: { id: number; title?: string };
  invigilator: { id: number; name?: string; email?: string };
  attendance: {
    total_registered: number | null;
    total_present: number | null;
    total_absent: number | null;
    total_late: number | null;
    notes: string | null;
  };
  supervision: Record<string, boolean | string | null>;
  additional_observations: string | null;
  submitted_at: string | null;
  reviewed_at: string | null;
  reviewer: string | null;
  review_comments: string | null;
  clarification_request: string | null;
  clarification_requested_at: string | null;
  reviews: {
    id: number;
    reviewer: string | null;
    capacity: string;
    action: string;
    comments: string | null;
    created_at: string | null;
  }[];
  incidents: {
    id: number;
    category: string;
    student: { id: number; name: string } | null;
    occurred_at: string | null;
    description: string;
    action_taken: string | null;
    severity: string;
    is_allegation_only: boolean;
  }[];
  attachments: { id: number; name: string; mime_type: string; size_bytes: number }[];
  revisions: { id: number; revision_number: number; created_at: string | null }[];
  can_review?: boolean;
  can_edit?: boolean;
}

export interface ReportBody {
  total_registered?: number | null;
  total_present?: number | null;
  total_absent?: number | null;
  total_late?: number | null;
  attendance_notes?: string | null;
  started_on_schedule?: boolean | null;
  finished_on_schedule?: boolean | null;
  had_interruptions?: boolean | null;
  interruptions_note?: string | null;
  had_technical_problems?: boolean | null;
  technical_note?: string | null;
  had_rule_violations?: boolean | null;
  violations_note?: string | null;
  suspected_cheating?: boolean | null;
  cheating_note?: string | null;
  other_unusual_events?: boolean | null;
  unusual_note?: string | null;
  additional_observations?: string | null;
}

export interface IncidentInput {
  category: string;
  student_id?: number | null;
  occurred_at?: string | null;
  description: string;
  action_taken?: string | null;
  severity?: 'low' | 'medium' | 'high';
}

const json = (body: unknown) => ({
  method: 'POST' as const,
  body,
});

export const invigilationApi = {
  context: () =>
    data<{
      is_admin: boolean;
      is_department_head: boolean;
      is_committee_member: boolean;
      is_invigilator: boolean;
      appointments: { department_id: number; department: string | null; position: string }[];
    }>(`${BASE}/me`),

  // ── Department Head ────────────────────────────────────────────────
  departmentExams: (params: { status?: string; search?: string; page?: number; per_page?: number } = {}) =>
    data<{
      items: (ExamSummary & { assigned_invigilators?: number })[];
      pagination: { current_page: number; per_page: number; total: number; total_pages: number };
    }>(`${BASE}/department/exams`, { query: params as Record<string, string | number | undefined> }),

  departmentExam: (examId: number) =>
    data<{
      exam: ExamSummary;
      is_approved: boolean;
      approval: { status: string; submitted_at?: string; decided_at?: string; remarks?: string | null } | null;
      students_count: number;
      sections: SectionRow[];
      eligible_teachers: TeacherRow[];
      history: {
        id: number;
        action: string;
        invigilator: string | null;
        actor: string | null;
        exam_section_id: number | null;
        reason: string | null;
        created_at: string | null;
      }[];
    }>(`${BASE}/department/exams/${examId}`),

  eligibleTeachers: (examId: number, search?: string) =>
    data<TeacherRow[]>(`${BASE}/department/exams/${examId}/eligible-teachers`, {
      query: search ? { search } : undefined,
    }),

  assign: (examId: number, sectionId: number, invigilatorIds: number[], notes?: string) =>
    data<{ assigned: AssignmentRow[]; assignment_status: AssignmentStatus }>(
      `${BASE}/department/exams/${examId}/sections/${sectionId}/assignments`,
      { ...json({ invigilator_ids: invigilatorIds, notes: notes || null, confirm: true }) },
    ),

  removeAssignment: (assignmentId: number, reason: string) =>
    data<{ assignment_id: number; assignment_status: AssignmentStatus }>(
      `${BASE}/department/assignments/${assignmentId}`,
      { method: 'DELETE', body: { reason } },
    ),

  // ── Approval (teacher submits, committee decides) ──────────────────
  approval: (examId: number) =>
    data<{
      exam_id: number;
      status: string;
      submitted_at: string | null;
      decided_at: string | null;
      remarks: string | null;
      history: { id: number; action: string; created_at: string | null; remarks: string | null }[];
    }>(`${BASE}/exams/${examId}/approval`),

  submitForApproval: (examId: number, remarks?: string) =>
    data<{ status: string }>(`${BASE}/exams/${examId}/approval/submit`, {
      method: 'POST',
      body: { remarks: remarks || null },
    }),

  decide: (examId: number, decision: 'approve' | 'reject', remarks?: string) =>
    data<{ status: string; invigilation_unlocked: boolean }>(
      `${BASE}/exams/${examId}/approval/${decision}`,
      { method: 'POST', body: { remarks: remarks || null } },
    ),

  approvalQueue: () =>
    data<{ exam_id: number; exam_title: string; submitted_by: string | null; submitted_at: string | null }[]>(
      `${BASE}/approvals/queue`,
    ),

  // ── Invigilator ────────────────────────────────────────────────────
  myExams: () =>
    data<{
      items: (ExamSummary & {
        assigned_sections: SectionRow[];
        students_count: number;
        exam_status?: string | null;
        reports_pending: number;
      })[];
      summary: { examinations: number; sections: number; reports_pending: number };
    }>(`${BASE}/my-exams`),

  myExam: (examId: number) =>
    data<{ exam: ExamSummary; students_count: number; sections: SectionRow[] }>(
      `${BASE}/my-exams/${examId}`,
    ),

  reportForm: (examId: number, sectionId: number) =>
    data<{
      exam: ExamSummary;
      section: SectionRow;
      assignment: AssignmentRow;
      prefill: { total_registered: number };
      report: ReportPayload | null;
      students: { id: number; name: string; email: string }[];
      can_submit: boolean;
    }>(`${BASE}/my-exams/${examId}/sections/${sectionId}/report`),

  saveDraft: (examId: number, sectionId: number, body: ReportBody) =>
    data<ReportPayload>(`${BASE}/my-exams/${examId}/sections/${sectionId}/report`, {
      method: 'PUT',
      body,
    }),

  submit: (examId: number, sectionId: number, body: ReportBody) =>
    data<ReportPayload>(`${BASE}/my-exams/${examId}/sections/${sectionId}/report/submit`, {
      method: 'POST',
      body,
    }),

  revise: (reportId: number, body: ReportBody) =>
    data<ReportPayload>(`${BASE}/reports/${reportId}/revise`, { method: 'POST', body }),

  saveIncidents: (reportId: number, incidents: IncidentInput[]) =>
    data<ReportPayload>(`${BASE}/reports/${reportId}/incidents`, {
      method: 'PUT',
      body: { incidents },
    }),

  uploadEvidence: (reportId: number, file: File) => {
    const form = new FormData();
    form.append('file', file);
    return data<{ id: number; name: string }>(`${BASE}/reports/${reportId}/attachments`, {
      method: 'POST',
      body: form,
    });
  },

  // ── Reports ────────────────────────────────────────────────────────
  reports: (params: {
    exam_id?: number;
    section_id?: number;
    invigilator_id?: number;
    status?: string;
    date_from?: string;
    date_to?: string;
    page?: number;
    per_page?: number;
  } = {}) =>
    data<{
      items: {
        id: number;
        status: string;
        revision_number: number;
        exam: { id: number; exam_title: string; exam_date?: string | null; course?: string | null; course_code?: string | null };
        section: string | null;
        invigilator: { id: number; name: string | null };
        attendance: { registered: number | null; present: number | null; absent: number | null; late: number | null };
        incidents_count: number;
        submitted_at: string | null;
      }[];
      pagination: { current_page: number; per_page: number; total: number; total_pages: number };
    }>(`${BASE}/reports`, { query: params as Record<string, string | number | undefined> }),

  report: (reportId: number) => data<ReportPayload>(`${BASE}/reports/${reportId}`),

  review: (reportId: number, action: string, comments?: string) =>
    data<ReportPayload>(`${BASE}/reports/${reportId}/review`, {
      method: 'POST',
      body: { action, comments: comments || null },
    }),

  comment: (reportId: number, comments: string) =>
    data<{ id: number }>(`${BASE}/reports/${reportId}/comment`, { method: 'POST', body: { comments } }),

  summary: () =>
    data<{
      examinations: number;
      assigned_invigilators: number;
      reports_expected: number;
      reports_submitted: number;
      reports_pending: number;
      reports_reviewed: number;
      clarifications_open: number;
      incidents_reported: number;
    }>(`${BASE}/reports/summary`),

  missing: () =>
    data<{
      items: {
        assignment_id: number;
        exam_id: number;
        exam_title: string;
        exam_date?: string | null;
        section: string | null;
        invigilator: string | null;
      }[];
      count: number;
    }>(`${BASE}/reports/missing`),

  remindPending: (examId: number) =>
    data<{ pending: number }>(`${BASE}/reports/remind-pending`, { method: 'POST', body: { exam_id: examId } }),

  downloadPdf: async (reportId: number) => {
    const blob = await apiBlob(`${BASE}/reports/${reportId}/pdf`);
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `invigilation-report-${reportId}.pdf`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
  },
};
