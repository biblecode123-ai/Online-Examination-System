import { AdminExamCreate } from '../admin/exams/create';

export function TeacherCreateExam() {
  return <AdminExamCreate basePath="/teacher" portalLabel="TEACHER PORTAL" />;
}