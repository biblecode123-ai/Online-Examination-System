import { useEffect, useState } from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import {
  Bell,
  ChevronRight,
  FileText,
  FileCheck2,
  GraduationCap,
  History,
  LayoutDashboard,
  LogOut,
  Menu,
  ShieldCheck,
  UserRound,
} from 'lucide-react';
import { AdminSettings } from './pages/admin/settings';
import { Link, Redirect, Route, Switch, useLocation } from 'wouter';
import { AuthProvider, getRoleRoute, useAuth } from './lib/auth';
import { initials } from './lib/format';
import { useNotifications } from './lib/queries';
import { Login } from './pages/login';
import { Dashboard } from './pages/dashboard';
import { ExamList } from './pages/exams';
import { ExamDetails } from './pages/exam-details';
import { ExamAttempt } from './pages/attempt';
import { Submission } from './pages/submission';
import { ResultsPage, ResultDetails } from './pages/results';
import { HistoryPage } from './pages/history';
import { Profile } from './pages/profile';
import { AdminShell } from './components/AdminShell';
import { TeacherShell } from './components/TeacherShell';
import { AdminDashboard } from './pages/admin/dashboard';
import { AdminUsers } from './pages/admin/users';
import { AdminDepartments } from './pages/admin/departments';
import { AdminExams } from './pages/admin/exams';
import { AdminExamCreate } from './pages/admin/exams/create';
import { AdminExamDetail } from './pages/admin/exams/detail';
import { AdminResults } from './pages/admin/results';
import { AdminResultDetail } from './pages/admin/result-detail';
import { TeacherDashboard } from './pages/teacher/dashboard';
import { TeacherCreateExam } from './pages/teacher/create-exam';
import { TeacherAssignments } from './pages/teacher/assignments';
import { TeacherGrading } from './pages/teacher/grading';
import { InvigilatorExam } from './pages/invigilator/exam';
import { InvigilatorReports } from './pages/invigilator/reports';
import { TeacherInvigilation } from './pages/teacher/invigilation';
import { AdminInvigilation } from './pages/admin/invigilation';
import './index.css';

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      retry: 1,
      refetchOnWindowFocus: false,
      staleTime: 15_000,
    },
  },
});

function NavLink({
  href,
  icon,
  label,
  testId,
}: {
  href: string;
  icon: React.ReactNode;
  label: string;
  testId?: string;
}) {
  const [location] = useLocation();
  const active =
    href === '/dashboard'
      ? location === '/' || location === href
      : location === href || location.startsWith(`${href}/`);
  return (
    <Link
      href={href}
      data-testid={testId ?? `link-nav-${href.slice(1)}`}
      className={`nav-link ${active ? 'nav-active' : ''}`}
    >
      {icon}
      <span>{label}</span>
      {active && <i />}
    </Link>
  );
}

function HeaderNotifications() {
  const [open, setOpen] = useState(false);
  const query = useNotifications();
  const notifications = query.data ?? [];

  return (
    <div className="header-menu-wrap">
      <button
        type="button"
        className={`header-action ${open ? 'header-action-active' : ''}`}
        aria-label="Notifications"
        aria-expanded={open}
        data-testid="button-notifications"
        onClick={() => setOpen((value) => !value)}
      >
        <Bell size={18} />
        {notifications.length > 0 && (
          <span className="notification-count">{notifications.length}</span>
        )}
      </button>
      {open && (
        <div className="header-popover notification-popover">
          <div className="popover-head">
            <strong>Notifications</strong>
            <small>From Ofijan ExamFlow</small>
          </div>
          {notifications.length === 0 ? (
            <div className="popover-notification">
              <span>
                <strong>No notifications</strong>
                <small>Updates about your exams will appear here.</small>
              </span>
            </div>
          ) : (
            notifications.map((note) => (
              <div className="popover-notification" key={note.id} data-testid={`header-notification-${note.id}`}>
                <span className="notification-dot" />
                <span>
                  <strong>{note.title ?? 'Notification'}</strong>
                  <small>{note.time_ago ?? ''} · {note.message ?? ''}</small>
                </span>
                <ChevronRight size={15} />
              </div>
            ))
          )}
        </div>
      )}
    </div>
  );
}

function HeaderProfileMenu({ onLogout }: { onLogout: () => void }) {
  const [open, setOpen] = useState(false);
  const { user } = useAuth();
  const name = user?.name ?? 'Student';

  return (
    <div className="header-menu-wrap">
      <button
        type="button"
        className={`profile-menu-trigger ${open ? 'header-action-active' : ''}`}
        aria-label="Open student profile menu"
        aria-expanded={open}
        data-testid="button-profile-menu"
        onClick={() => setOpen((value) => !value)}
      >
        <span className="topbar-avatar">{initials(name)}</span>
        <span className="profile-trigger-name">{name.split(' ')[0]}</span>
      </button>
      {open && (
        <div className="header-popover profile-popover">
          <div className="popover-profile">
            <span className="topbar-avatar">{initials(name)}</span>
            <span>
              <strong>{name}</strong>
              <small>{user?.email ?? ''}</small>
            </span>
          </div>
          <Link
            href="/profile"
            className="popover-link"
            data-testid="link-header-profile"
            onClick={() => setOpen(false)}
          >
            <UserRound size={16} /> Student profile
          </Link>
          <button
            type="button"
            className="popover-link"
            data-testid="button-header-sign-out"
            onClick={onLogout}
          >
            <LogOut size={16} /> Sign out
          </button>
        </div>
      )}
    </div>
  );
}

function NotFound() {
  const { user } = useAuth();
  const role = user?.role_slug;
  const home = role === 'admin' ? '/admin' : role === 'teacher' ? '/teacher' : '/dashboard';

  return (
    <div className="not-found">
      <div className="empty-symbol">404</div>
      <h1>Page not found</h1>
      <p>The page you are looking for does not exist or has been moved.</p>
      <Link href={home} className="button button-primary" data-testid="link-not-found-home">
        Back to overview
      </Link>
    </div>
  );
}

function RoleWorkspaceUnavailable() {
  const { user, logout } = useAuth();
  const role = user?.role_slug?.replace(/_/g, ' ') ?? 'unknown';

  return (
    <div className="not-found">
      <div className="empty-symbol">✓</div>
      <h1>Signed in</h1>
      <p>
        Your {role} account is authenticated, but this portal does not have a workspace for that role yet.
        Contact an administrator for access.
      </p>
      <button type="button" className="button button-primary" onClick={() => void logout()}>
        Sign out
      </button>
    </div>
  );
}

function LoadingSplash() {
  return (
    <div className="login-page">
      <div className="login-form-area">
        <div className="login-form" role="status" aria-live="polite">
          <div className="eyebrow">STUDENT EXAMINATION PORTAL</div>
          <h2>Restoring your session…</h2>
          <div className="loading-block">
            <span className="spinner" aria-hidden="true" />
            Contacting the examination server
          </div>
        </div>
      </div>
    </div>
  );
}

function PortalShell({ children }: { children: React.ReactNode }) {
  const { user, logout } = useAuth();
  const [location] = useLocation();
  const [mobileMenu, setMobileMenu] = useState(false);

  useEffect(() => setMobileMenu(false), [location]);

  const name = user?.name ?? 'Student';

  return (
    <div className="app-shell">
      <aside className={`sidebar ${mobileMenu ? 'sidebar-open' : ''}`}>
        <Link href="/dashboard" className="brand" data-testid="link-brand">
          <span className="brand-mark">
            <GraduationCap size={21} />
          </span>
          <span>
            <strong>OFIJAN</strong>
            <small>Online Examination System</small>
          </span>
        </Link>
        <div className="nav-caption">STUDENT SPACE</div>
        <nav className="main-nav" aria-label="Student navigation">
          <NavLink href="/dashboard" icon={<LayoutDashboard size={18} />} label="Overview" />
          <NavLink href="/exams" icon={<FileText size={18} />} label="My examinations" />
          <NavLink href="/results" icon={<FileCheck2 size={18} />} label="Results" />
          <NavLink href="/history" icon={<History size={18} />} label="Attempt history" />
          <NavLink href="/profile" icon={<UserRound size={18} />} label="My profile" />
        </nav>
        <div className="sidebar-spacer" />
        <div className="prototype-note">
          <ShieldCheck size={16} />
            <strong>Secure ExamFlow portal</strong>
            <br />
            <small>Server-enforced timers &amp; grading</small>
        </div>
        <div className="sidebar-student">
          <div className="avatar">{initials(name)}</div>
          <div className="student-identity">
            <strong>{name}</strong>
            <small>{user?.email ?? ''}</small>
          </div>
          <button
            type="button"
            className="icon-button logout"
            aria-label="Sign out"
            data-testid="button-sign-out"
            onClick={() => void logout()}
          >
            <LogOut size={17} />
          </button>
        </div>
      </aside>

      {mobileMenu && (
        <button
          type="button"
          className="mobile-scrim"
          aria-label="Close navigation"
          onClick={() => setMobileMenu(false)}
        />
      )}

      <main className="main-area">
        <header className="topbar">
          <button
            type="button"
            className="icon-button mobile-toggle"
            aria-label="Open navigation"
            data-testid="button-open-menu"
            onClick={() => setMobileMenu((value) => !value)}
          >
            <Menu size={20} />
          </button>
          <div className="crumb">
            Student portal <span>/</span>{' '}
            <b>{location.split('/')[1]?.replace('-', ' ') || 'overview'}</b>
          </div>
          <div className="topbar-right">
            <span className="prototype-pill">
              <i /> LIVE API
            </span>
            <HeaderNotifications />
            <HeaderProfileMenu onLogout={() => void logout()} />
          </div>
        </header>

        <div className="content-area">{children}</div>

        <footer className="footer">
          <span className="footer-brand">OFIJAN · Online Examination System</span>
          <span className="footer-copy">© {new Date().getFullYear()} OFIJAN. All rights reserved.</span>
          <span className="footer-powered">Powered by OFIJAN Examination Server · Secure exam portal</span>
        </footer>
      </main>
    </div>
  );
}

function RouterRoot() {
  const { status, user } = useAuth();
  const [location, setLocation] = useLocation();

  useEffect(() => {
    if (status === 'anonymous' && location !== '/login') setLocation('/login');
    // Older teacher-created exam links used the admin URL. Preserve those links
    // by moving teachers to the canonical teacher-owned route.
    if (status === 'authenticated' && user?.role_slug === 'teacher' && /^\/admin\/exams\/\d+$/.test(location)) {
      setLocation(location.replace('/admin/exams/', '/teacher/exams/'));
    }
    if (status === 'authenticated') {
      const home = getRoleRoute(user);
      if (location === '/login') {
        setLocation(home);
      } else if (location === '/' || location === '') {
        setLocation(home);
      }
    }
  }, [status, location, setLocation, user]);

  if (status === 'loading') return <LoadingSplash />;

  if (status === 'anonymous') {
    return (
      <Switch>
        <Route path="/login" component={Login} />
        <Route>
          <Login />
        </Route>
      </Switch>
    );
  }

  const role = user?.role_slug;
  const isAdmin = role === 'admin';
  const isTeacher = role === 'teacher';
  const isStudent = role === 'student';

  // Avoid flashing the student 404 while a legacy teacher URL is canonicalized.
  if (isTeacher && /^\/admin\/exams\/\d+$/.test(location)) return <LoadingSplash />;

  /**
   * A member who opens another role's area — a teacher following an
   * `/admin/exams/123` link, or a student opening `/teacher` — used to fall
   * through to the generic "page not found" screen, which reads as though the
   * exam had been deleted. Send them to their own home instead.
   */
  const roleHome = getRoleRoute(user);
  const inOtherRoleArea =
    (isAdmin && location.startsWith('/teacher')) ||
    (isTeacher && location.startsWith('/admin')) ||
    (isStudent && (location.startsWith('/admin') || location.startsWith('/teacher')));

  // A teacher's legacy `/admin/exams/123` link is canonicalized above, so it
  // must not be redirected to the teacher home and lose the exam.
  const canonicalizingTeacherExam = isTeacher && /^\/admin\/exams\/\d+$/.test(location);
  if (roleHome && inOtherRoleArea && !canonicalizingTeacherExam) {
    return <Redirect to={roleHome} />;
  }

  // Admin routes
  if (isAdmin && location.startsWith('/admin')) {
    return (
      <AdminShell>
        <Switch>
          <Route path="/admin" component={AdminDashboard} />
          <Route path="/admin/users" component={AdminUsers} />
          <Route path="/admin/departments" component={AdminDepartments} />
          <Route path="/admin/exams/new" component={AdminExamCreate} />
          <Route path="/admin/exams/:id" component={AdminExamDetail} />
          <Route path="/admin/exams" component={AdminExams} />
          <Route path="/admin/results" component={AdminResults} />
          <Route path="/admin/settings" component={AdminSettings} />
          <Route path="/admin/invigilation" component={AdminInvigilation} />
          <Route path="/admin/results/:attemptId" component={AdminResultDetail} />
          <Route path="/admin/profile" component={Profile} />
          <Route path="/admin/:rest*" component={AdminDashboard} />
          <Route component={NotFound} />
        </Switch>
      </AdminShell>
    );
  }

  // Teacher routes
  if (isTeacher && location.startsWith('/teacher')) {
    return (
      <TeacherShell>
        <Switch>
          <Route path="/teacher" component={TeacherDashboard} />
          <Route path="/teacher/create" component={TeacherCreateExam} />
          <Route path="/teacher/exams/:id" component={AdminExamDetail} />
          <Route path="/teacher/assignments" component={TeacherAssignments} />
          <Route path="/teacher/grading" component={TeacherGrading} />
          <Route path="/teacher/invigilation" component={TeacherInvigilation} />
          <Route path="/teacher/invigilators" component={TeacherInvigilation} />
          <Route path="/teacher/incidents" component={TeacherInvigilation} />
          <Route path="/teacher/supervision-reports" component={TeacherInvigilation} />
          <Route path="/teacher/supervision" component={TeacherInvigilation} />
          <Route path="/teacher/supervision/reports" component={InvigilatorReports} />
          <Route path="/teacher/supervision/exams/:id" component={InvigilatorExam} />
          {/* Attempt details reuse the admin result-detail view; the backend
              authorizes teachers to results they manage. */}
          <Route path="/teacher/results/:attemptId" component={AdminResultDetail} />
          <Route path="/teacher/profile" component={Profile} />
          <Route path="/teacher/:rest*" component={TeacherDashboard} />
          <Route component={NotFound} />
        </Switch>
      </TeacherShell>
    );
  }

  // Student routes
  if (isStudent) {
    const isAttemptRoute = /^\/exams\/[^/]+\/attempt\/[^/]+$/.test(location);
    if (isAttemptRoute) {
      return (
        <Switch>
          <Route path="/exams/:examId/attempt/:attemptId" component={ExamAttempt} />
          <Route component={NotFound} />
        </Switch>
      );
    }

    return (
      <PortalShell>
        <Switch>
          <Route path="/" component={Dashboard} />
          <Route path="/dashboard" component={Dashboard} />
          <Route path="/login" component={Login} />
          <Route path="/exams" component={ExamList} />
          <Route path="/exams/:examId/attempt/:attemptId" component={ExamAttempt} />
          <Route path="/exams/:examId/submission/:attemptId" component={Submission} />
          <Route path="/exams/:examId" component={ExamDetails} />
          <Route path="/results" component={ResultsPage} />
          <Route path="/results/:attemptId" component={ResultDetails} />
          <Route path="/history" component={HistoryPage} />
          <Route path="/profile" component={Profile} />
          <Route component={NotFound} />
        </Switch>
      </PortalShell>
    );
  }

  // Fallback for unknown roles
  if (isAdmin) {
    return (
      <AdminShell>
        <Switch>
          <Route path="/admin" component={AdminDashboard} />
          <Route component={NotFound} />
        </Switch>
      </AdminShell>
    );
  }
  if (isTeacher) {
    return (
      <TeacherShell>
        <Switch>
          <Route path="/teacher" component={TeacherDashboard} />
          <Route component={NotFound} />
        </Switch>
      </TeacherShell>
    );
  }
  if (isStudent) {
    return (
      <PortalShell>
        <Switch>
          <Route path="/" component={Dashboard} />
          <Route path="/dashboard" component={Dashboard} />
          <Route component={NotFound} />
        </Switch>
      </PortalShell>
    );
  }

  return <RoleWorkspaceUnavailable />;
}

function App() {
  return (
    <QueryClientProvider client={queryClient}>
      <AuthProvider>
        <RouterRoot />
      </AuthProvider>
    </QueryClientProvider>
  );
}

export default App;
