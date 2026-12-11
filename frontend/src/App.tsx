import { useEffect, useState } from 'react';
import { AuthProvider, useAuth } from './contexts/AuthContext';
import { CompanyProvider } from './contexts/CompanyContext';
import { LoginPage } from './pages/LoginPage';
import { AppShell, NavSection } from './components/AppShell';
import { CommandPalette } from './components/CommandPalette';
import { BoardPage } from './modules/planning/BoardPage';
import { DocsCanvasPage } from './modules/docs/DocsCanvasPage';
import { HrPage } from './modules/hr/HrPage';
import { FinancePage } from './modules/finance/FinancePage';
import { ItHubPage } from './modules/it/ItHubPage';
import { FacilitiesHubPage } from './modules/facilities/FacilitiesHubPage';
import { TicketsPage } from './modules/it/tickets/TicketsPage';
import { AdminUsersPage } from './pages/AdminUsersPage';
import { DashboardPage } from './pages/DashboardPage';
import { Workspace } from './modules/planning/types';
import { api } from './services/api';

function AuthenticatedApp() {
  const { user, loading } = useAuth();
  const [activeSection, setActiveSection] = useState<NavSection>('planejamento');
  const [workspaces, setWorkspaces] = useState<Workspace[]>([]);
  const [selectedWorkspaceId, setSelectedWorkspaceId] = useState<string>('');
  const [searchOpen, setSearchOpen] = useState(false);

  useEffect(() => {
    const onKeyDown = (e: KeyboardEvent) => {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        setSearchOpen((prev) => !prev);
      }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, []);

  useEffect(() => {
    if (!user) return;
    api.get<{ ok: boolean; data: Workspace[] }>('/workspaces').then((res) => {
      const list = res.data.data || [];
      setWorkspaces(list);
      if (list.length > 0) {
        setSelectedWorkspaceId((prev) => prev || list[0].id);
      }
    });
  }, [user]);

  if (loading) {
    return (
      <div className="min-h-screen bg-slate-950 text-slate-300 flex items-center justify-center text-sm">
        Carregando Projeto Echad...
      </div>
    );
  }

  if (!user) {
    return <LoginPage />;
  }

  return (
    <AppShell
      activeSection={activeSection}
      onSelectSection={setActiveSection}
      workspaces={workspaces}
      selectedWorkspaceId={selectedWorkspaceId}
      onSelectWorkspace={setSelectedWorkspaceId}
      onOpenSearch={() => setSearchOpen(true)}
    >
      {activeSection === 'visao-geral' ? (
        <DashboardPage onNavigate={setActiveSection} />
      ) : activeSection === 'planejamento' ? (
        <BoardPage workspaceId={selectedWorkspaceId} />
      ) : activeSection === 'docs-canvas' ? (
        <DocsCanvasPage workspaceId={selectedWorkspaceId} />
      ) : activeSection === 'rh' ? (
        <HrPage />
      ) : activeSection === 'financeiro' ? (
        <FinancePage />
      ) : activeSection === 'ti' ? (
        <ItHubPage />
      ) : activeSection === 'facilities' ? (
        <FacilitiesHubPage />
      ) : activeSection === 'chamados' ? (
        <TicketsPage />
      ) : (
        <AdminUsersPage />
      )}
      <CommandPalette
        open={searchOpen}
        onClose={() => setSearchOpen(false)}
        onNavigate={setActiveSection}
      />
    </AppShell>
  );
}

export function App() {
  return (
    <AuthProvider>
      <CompanyProvider>
        <AuthenticatedApp />
      </CompanyProvider>
    </AuthProvider>
  );
}

export default App;
