/**
 * Client for the invigilator management and examination supervision module
 * (`/v1/invigilation/*`). Every call is authorized again on the server.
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

export type AssignmentRole = 'lead' | 'invigilator';
export type AssignmentStatus =
  | 'pending'
  | 'accepted'
  | 'declined'
  | 'reassigned'
  | 'cancelled'
  | 'completed';

export type AttendanceStatus = 'present' | 'absent' | 'late' | 'excused' | 'left_early';

export const ATTENDANCE_STATUSES: AttendanceStatus[] = [
  'present',
  'absent',
  'late',
  'excused',
  'left_early',
];

export const ATTENDANCE_LABELS: Record<AttendanceStatus, string> = {
  present: 'Present',
  absent: 'Absent',
  late: 'Late',
  excused: 'Excused',
  left_early: 'Left early',
};

export const INCIDENT_STATUSES = [
  'submitted',
  'under_review',
  'awaiting_student_response',
  'awaiting_invigilator_clarification',
  'forwarded_to_administrator',
  'resolved',
  'dismissed',
] as const;

export const INCIDENT_CATEGORIES: { value: string; label: string }[] = [
  { value: 'copying_from_another_student', label: 'Copying answers from another student' },
  { value: 'unauthorized_notes_or_textbooks', label: 'Using unauthorized notes or textbooks' },
  { value: 'unauthorized_mobile_phone', label: 'Unauthorized mobile phone usage' },
  { value: 'communicating_with_students', label: 'Communicating with other students' },
  { value: 'unauthorized_outside_assistance', label: 'Receiving unauthorized outside assistance' },
  { value: 'impersonation', label: 'Impersonation' },
  { value: 'unauthorized_examination_materials', label: 'Unauthorized examination materials' },
  { value: 'unauthorized_information_access', label: 'Attempting to access unauthorized information' },
  { value: 'sharing_examination_questions', label: 'Sharing examination questions' },
  { value: 'disruptive_behavior', label: 'Disruptive examination behavior' },
  { value: 'technical_irregularity', label: 'Technical irregularities' },
  { value: 'other_misconduct', label: 'Other examination misconduct' },
];

export interface ExamSummary {
  id: number;
  exam_title: string;
  description?: string | null;
  department?: { id: number; name: string } | null;
  course?: { id: number; name: string; code?: string | null } | null;
  lifecycle_status?: string | null;
  is_active?: boolean;
  scheduled_start?: string | null;
  scheduled_end?: string | null;
  started_at?: string | null;
  completed_at?: string | null;
  duration_minutes?: number;
  students_count?: number;
  created_by?: number;
}

export interface Assignment {
  id: number;
  exam_id: number;
  teacher: { id: number; name: string; email?: string; department_id?: number | null; staff_id?: string } | null;
  role: AssignmentRole;
  status: AssignmentStatus;
  assigned_at?: string | null;
  accepted_at?: string | null;
  conflict_override?: boolean;
  notes?: string | null;
  exam_title?: string;
  report_status?: string | null;
  report?: SupervisionReport | null;
}

export interface AttendanceSummary {
  total_registered: number;
  present: number;
  absent: number;
  late: number;
  excused: number;
  left_early: number;
  unmarked: number;
}

export interface AttendanceRow {
  id: number;
  name: string;
  email: string;
  department_id?: number | null;
  attendance: {
    id: number;
    status: AttendanceStatus;
    check_in_at?: string | null;
    check_out_at?: string | null;
    remarks?: string | null;
    recorded_by?: string | null;
    recorded_at?: string | null;
  } | null;
}

export interface Incident {
  id: number;
  reference: string;
  exam_id: number;
  exam_title?: string | null;
  student: { id: number; name: string; email?: string } | null;
  invigilator: { id: number; name: string } | null;
  incident_type: string;
  incident_type_label: string;
  severity: 'low' | 'medium' | 'high';
  incident_datetime?: string | null;
  location?: string | null;
  description: string;
  observed_by_invigilator?: string | null;
  action_taken?: string | null;
  witnesses?: string | null;
  student_response?: string | null;
  additional_observations?: string | null;
  status: string;
  is_allegation_only: boolean;
  review_notes?: string | null;
  reviewed_at?: string | null;
  forwarded_at?: string | null;
  decision?: string | null;
  decided_at?: string | null;
  created_at?: string | null;
  evidence: { id: number; name: string; mime_type: string; size_bytes: number; uploaded_at?: string | null }[];
  reviews: {
    id: number;
    reviewer?: string | null;
    review_type: string;
    comments?: string | null;
    decision?: string | null;
    created_at?: string | null;
  }[];
}

export interface SupervisionReport {
  id: number;
  exam_id: number;
  exam_title?: string | null;
  invigilator: { id: number; name?: string; email?: string } | null;
  status: 'submitted' | 'under_review' | 'clarification_requested' | 'acknowledged';
  attendance: {
    total_registered: number;
    present: number;
    absent: number;
    late: number;
    excused: number;
    left_early: number;
  };
  supervision: {
    conducted_successfully?: boolean | null;
    had_interruptions?: boolean | null;
    interruptions_note?: string | null;
    had_technical_problems?: boolean | null;
    technical_issues?: string | null;
    instructions_followed?: boolean | null;
    suspicious_activities?: boolean | null;
    misconduct_reported?: boolean | null;
  };
  actual_start_time?: string | null;
  actual_end_time?: string | null;
  general_observations?: string | null;
  declaration_confirmed: boolean;
  submitted_at?: string | null;
  reviewed_at?: string | null;
  reviewer?: string | null;
  review_comments?: string | null;
  clarification_request?: string | null;
  clarification_requested_at?: string | null;
  acknowledged_at?: string | null;
  incidents_count?: number;
  incidents?: { id: number; reference: string; incident_type_label: string; severity: string; status: string }[];
}

export interface ReportFormData {
  exam: ExamSummary;
  assignment: Assignment;
  attendance_summary: AttendanceSummary;
  incidents: { id: number; reference: string; incident_type_label: string; severity: string; status: string }[];
  report: SupervisionReport | null;
  can_submit: boolean;
}

export interface ReportSubmission {
  conducted_successfully: boolean;
  had_interruptions: boolean;
  interruptions_note?: string | null;
  had_technical_problems: boolean;
  technical_issues?: string | null;
  instructions_followed: boolean;
  suspicious_activities: boolean;
  misconduct_reported: boolean;
  actual_start_time?: string | null;
  actual_end_time?: string | null;
  general_observations?: string | null;
  declaration_confirmed: boolean;
}

/* ── invigilator workspace ─────────────────────────────────────── */

export const invigilatorApi = {
  summary: () =>
    data<{
      total_assigned: number;
      pending: number;
      upcoming: number;
      ongoing: number;
      completed: number;
      reports_pending: number;
    }>(`${BASE}/summary`),

  examinations: (status?: string) =>
    data<{
      items: {
        assignment_id: number;
        assignment_role: AssignmentRole;
        assignment_status: AssignmentStatus;
        exam: ExamSummary;
        report_status?: string | null;
        report_id?: number | null;
        has_report: boolean;
        incidents_count: number;
      }[];
      count: number;
    }>(`${BASE}/examinations`, { query: status ? { status } : undefined }),

  exam: (examId: number) =>
    data<{
      exam: ExamSummary;
      assignment: Assignment;
      invigilators: Assignment[];
      students: { id: number; name: string; email: string }[];
      attendance_summary: AttendanceSummary;
      report: SupervisionReport | null;
      incidents_count: number;
    }>(`${BASE}/examinations/${examId}`),

  accept: (assignmentId: number) =>
    data<Assignment>(`${BASE}/assignments/${assignmentId}/accept`, { method: 'POST' }),

  decline: (assignmentId: number, reason?: string) =>
    data<Assignment>(`${BASE}/assignments/${assignmentId}/decline`, {
      method: 'POST',
      body: { reason: reason || null },
    }),

  attendance: (examId: number) =>
    data<{ exam_id: number; students: AttendanceRow[]; summary: AttendanceSummary; statuses: AttendanceStatus[] }>(
      `${BASE}/examinations/${examId}/attendance`,
    ),

  saveAttendance: (
    examId: number,
    records: { student_id: number; status: AttendanceStatus; check_in_at?: string | null; remarks?: string | null }[],
  ) =>
    data<{ saved: number; rejected: { student_id: number; reason: string }[]; summary: AttendanceSummary }>(
      `${BASE}/examinations/${examId}/attendance`,
      { method: 'POST', body: { records } },
    ),

  updateAttendance: (attendanceId: number, body: { status?: AttendanceStatus; remarks?: string | null }) =>
    data<{ record: unknown; summary: AttendanceSummary }>(`${BASE}/attendance/${attendanceId}`, {
      method: 'PUT',
      body,
    }),

  exportAttendance: (examId: number) => apiBlob(`${BASE}/examinations/${examId}/attendance/export`),

  reportIncident: (examId: number, form: FormData) =>
    data<Incident>(`${BASE}/examinations/${examId}/incidents`, { method: 'POST', body: form }),

  myIncidents: async (params: { exam_id?: number; status?: string } = {}) => {
    const page = await data<{ data?: Incident[]; total?: number }>(`${BASE}/incidents`, {
      query: params as Record<string, string | number | undefined>,
    });
    return { items: page.data ?? [], total: page.total ?? 0 };
  },

  reportForm: (examId: number) => data<ReportFormData>(`${BASE}/examinations/${examId}/report`),

  submitReport: (examId: number, body: ReportSubmission) =>
    data<SupervisionReport>(`${BASE}/examinations/${examId}/report`, { method: 'POST', body }),

  myReports: async () => {
    const page = await data<{ data?: SupervisionReport[]; total?: number }>(`${BASE}/reports`);
    return { items: page.data ?? [], total: page.total ?? 0 };
  },
};

/* ── examination creator ───────────────────────────────────────── */

export const teachingInvigilationApi = {
  exams: (search?: string) =>
    data<{ items: (ExamSummary & { invigilators_count: number; reports_submitted: number; incidents_count: number })[] }>(
      `${BASE}/teaching/exams`,
      { query: search ? { search } : undefined },
    ),

  teachers: (params: { q?: string; department_id?: number; exam_id?: number } = {}) =>
    data<{
      items: {
        id: number;
        name: string;
        email: string;
        staff_id: string;
        department_id?: number | null;
        is_creator: boolean;
        assignment_status?: AssignmentStatus | null;
        assignment_role?: AssignmentRole | null;
        conflicts: { exam_id: number; exam_title: string; scheduled_start?: string | null; scheduled_end?: string | null }[];
      }[];
    }>(`${BASE}/teaching/teachers`, { query: params as Record<string, string | number | undefined> }),

  assignments: (examId: number) => data<{ items: Assignment[] }>(`${BASE}/teaching/exams/${examId}/invigilators`),

  assign: (
    examId: number,
    body: { invigilator_ids: number[]; lead_id?: number | null; notes?: string | null; override_conflicts?: boolean },
  ) => data<{ items: Assignment[] }>(`${BASE}/teaching/exams/${examId}/invigilators`, { method: 'POST', body }),

  updateAssignment: (examId: number, teacherId: number, body: { role?: AssignmentRole; notes?: string | null }) =>
    data<{ items: Assignment[] }>(`${BASE}/teaching/exams/${examId}/invigilators/${teacherId}`, {
      method: 'PUT',
      body,
    }),

  removeAssignment: (examId: number, teacherId: number, reason?: string) =>
    data<{ items: Assignment[] }>(`${BASE}/teaching/exams/${examId}/invigilators/${teacherId}`, {
      method: 'DELETE',
      body: { reason: reason || null },
    }),

  incidents: async (params: { exam_id?: number; student_id?: number; category?: string; status?: string; severity?: string; per_page?: number } = {}) => {
    const page = await data<{ data?: Incident[]; total?: number }>(`${BASE}/teaching/incidents`, {
      query: params as Record<string, string | number | undefined>,
    });
    return { items: page.data ?? [], total: page.total ?? 0 };
  },

  incident: (id: number) => data<Incident>(`${BASE}/teaching/incidents/${id}`),

  reviewIncident: (
    id: number,
    body: { action: string; comments?: string | null; student_response?: string | null },
  ) => data<Incident>(`${BASE}/teaching/incidents/${id}/review`, { method: 'POST', body }),

  reports: (params: { exam_id?: number; status?: string } = {}) =>
    data<{
      items: {
        assignment_id: number;
        exam_id: number;
        exam_title?: string | null;
        invigilator: { id: number; name: string } | null;
        assignment_status: AssignmentStatus;
        report_status: string;
        report_id?: number | null;
        attendance: { total_registered: number; present: number; absent: number; late: number } | null;
        incidents_count: number;
        submitted_at?: string | null;
        acknowledged_at?: string | null;
      }[];
      count: number;
    }>(`${BASE}/teaching/reports`, { query: params as Record<string, string | number | undefined> }),

  report: (id: number) => data<SupervisionReport>(`${BASE}/teaching/reports/${id}`),

  reviewReport: (id: number, comments: string) =>
    data<SupervisionReport>(`${BASE}/teaching/reports/${id}/review`, { method: 'POST', body: { comments } }),

  requestClarification: (id: number, message: string) =>
    data<SupervisionReport>(`${BASE}/teaching/reports/${id}/clarification`, { method: 'POST', body: { message } }),

  acknowledge: (id: number, comments?: string) =>
    data<SupervisionReport>(`${BASE}/teaching/reports/${id}/acknowledge`, {
      method: 'POST',
      body: { comments: comments || null },
    }),

  reportPdf: (id: number) => apiBlob(`${BASE}/teaching/reports/${id}/pdf`),
};

/* ── administrator ─────────────────────────────────────────────── */

export const invigilationAdminApi = {
  assignments: async (params: { exam_id?: number; status?: string; teacher_id?: number } = {}) => {
    const page = await data<{ data?: Assignment[]; total?: number }>(`${BASE}/admin/assignments`, {
      query: params as Record<string, string | number | undefined>,
    });
    return { items: page.data ?? [], total: page.total ?? 0 };
  },

  incidents: async (params: { serious_only?: boolean; status?: string; exam_id?: number } = {}) => {
    const page = await data<{ data?: Incident[]; total?: number }>(`${BASE}/admin/incidents`, {
      query: params as Record<string, string | number | boolean | undefined>,
    });
    return { items: page.data ?? [], total: page.total ?? 0 };
  },

  decide: (incidentId: number, decision: string, comments: string) =>
    data<Incident>(`${BASE}/admin/incidents/${incidentId}/decision`, {
      method: 'POST',
      body: { decision, comments },
    }),

  audit: async (referenceId?: number) => {
    const page = await data<{
      data?: {
        id: number;
        actor?: string | null;
        activity_type: string;
        reference_id?: number | null;
        description?: string | null;
        created_at?: string | null;
      }[];
      total?: number;
    }>(`${BASE}/admin/audit`, { query: referenceId ? { reference_id: referenceId } : undefined });
    return { items: page.data ?? [], total: page.total ?? 0 };
  },
};

/** Trigger a browser download for a blob from the API. */
export function downloadBlob(blob: Blob, filename: string): void {
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  link.remove();
  URL.revokeObjectURL(url);
}
