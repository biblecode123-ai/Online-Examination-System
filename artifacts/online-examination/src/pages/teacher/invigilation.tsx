import { useEffect, useState } from 'react';
import { useLocation } from 'wouter';
import { ClipboardCheck, ClipboardList, FileCheck2, ShieldAlert, Users } from 'lucide-react';
import { TeacherInvigilators } from './invigilators';
import { TeacherIncidents } from './incidents';
import { TeacherSupervisionReports } from './supervision-reports';
import { InvigilatorDashboard } from '../invigilator/dashboard';

type InvigilationTab = 'invigilators' | 'incidents' | 'reports' | 'mine';

const tabs: Array<{ id: InvigilationTab; label: string; icon: React.ReactNode }> = [
  { id: 'invigilators', label: 'Invigilators', icon: <Users size={17} /> },
  { id: 'incidents', label: 'Incidents', icon: <ShieldAlert size={17} /> },
  { id: 'reports', label: 'Supervision reports', icon: <FileCheck2 size={17} /> },
  { id: 'mine', label: 'My invigilation', icon: <ClipboardList size={17} /> },
];

function tabFromLocation(location: string): InvigilationTab {
  const query = location.split('?')[1] ?? '';
  const requested = new URLSearchParams(query).get('tab');
  if (requested === 'incidents' || requested === 'reports' || requested === 'mine') return requested;
  if (location.includes('/teacher/incidents')) return 'incidents';
  if (location.includes('/teacher/supervision-reports')) return 'reports';
  if (location.includes('/teacher/supervision')) return 'mine';
  return 'invigilators';
}

export function TeacherInvigilation() {
  const [location, setLocation] = useLocation();
  const [activeTab, setActiveTab] = useState<InvigilationTab>(() => tabFromLocation(location));

  useEffect(() => {
    setActiveTab(tabFromLocation(location));
  }, [location]);

  const selectTab = (tab: InvigilationTab) => {
    setActiveTab(tab);
    setLocation(`/teacher/invigilation?tab=${tab}`);
  };

  return (
    <div className="page invigilation-workspace">
      <div className="invigilation-heading">
        <div>
          <span className="invigilation-heading-icon"><ClipboardCheck size={22} /></span>
          <div>
            <h1>Invigilation</h1>
            <p>Manage assignments, incidents, reports and your own supervision duties.</p>
          </div>
        </div>
      </div>

      <div className="tabs-bar invigilation-tabs" role="tablist" aria-label="Invigilation workspace">
        {tabs.map((tab) => (
          <button
            key={tab.id}
            type="button"
            role="tab"
            aria-selected={activeTab === tab.id}
            className={`tab-button ${activeTab === tab.id ? 'tab-active' : ''}`}
            onClick={() => selectTab(tab.id)}
          >
            {tab.icon}
            {tab.label}
          </button>
        ))}
      </div>

      <div className="invigilation-panel" role="tabpanel">
        {activeTab === 'invigilators' && <TeacherInvigilators />}
        {activeTab === 'incidents' && <TeacherIncidents />}
        {activeTab === 'reports' && <TeacherSupervisionReports />}
        {activeTab === 'mine' && <InvigilatorDashboard />}
      </div>
    </div>
  );
}
