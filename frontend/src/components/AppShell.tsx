import React, { useState } from 'react';
import {
  LayoutDashboard,
  KanbanSquare,
  FileText,
  LifeBuoy,
  Users,
  Wallet,
  ChevronLeft,
  ChevronRight,
  LogOut,
  Search,
  Server,
  Settings,
  Wrench,
} from 'lucide-react';
import { useAuth } from '../contexts/AuthContext';
import { useCompany } from '../contexts/CompanyContext';
import { Workspace } from '../modules/planning/types';

export type NavSection =
  | 'visao-geral'
  | 'planejamento'
  | 'docs-canvas'
  | 'rh'
  | 'financeiro'
  | 'ti'
  | 'facilities'
  | 'chamados'
  | 'configuracoes';

interface AppShellProps {
  activeSection: NavSection;
  onSelectSection: (section: NavSection) => void;
  workspaces?: Workspace[];
  selectedWorkspaceId?: string;
  onSelectWorkspace?: (workspaceId: string) => void;
  onOpenSearch?: () => void;
  children: React.ReactNode;
}

const MENU_ITEMS: { id: NavSection; label: string; icon: React.ComponentType<{ className?: string }> }[] = [
  { id: 'visao-geral', label: 'Visão Geral', icon: LayoutDashboard },
  { id: 'planejamento', label: 'Planejamento', icon: KanbanSquare },
  { id: 'docs-canvas', label: 'Docs & Canvas', icon: FileText },
  { id: 'rh', label: 'RH', icon: Users },
  { id: 'financeiro', label: 'Financeiro', icon: Wallet },
  { id: 'ti', label: 'Tecnologia (TI)', icon: Server },
  { id: 'facilities', label: 'Facilities', icon: Wrench },
  { id: 'chamados', label: 'Chamados (Help Desk)', icon: LifeBuoy },
];

export function AppShell({
  activeSection,
  onSelectSection,
  workspaces = [],
  selectedWorkspaceId = '',
  onSelectWorkspace,
  onOpenSearch,
  children,
}: AppShellProps) {
  const { user, logout } = useAuth();
  const { companies, selectedCompanyId, setSelectedCompanyId } = useCompany();
  const [collapsed, setCollapsed] = useState(false);

  return (
    <div className="min-h-screen bg-slate-950 text-slate-100 flex">
      <aside
        className={`${
          collapsed ? 'w-20' : 'w-64'
        } bg-slate-900 border-r border-slate-800 flex flex-col transition-all duration-200`}
      >
        <div className="h-16 px-4 border-b border-slate-800 flex items-center justify-between">
          {!collapsed && (
            <div className="flex items-center gap-2.5 overflow-hidden">
              <div className="w-8 h-8 rounded-lg bg-indigo-600 flex items-center justify-center font-bold text-sm shrink-0">
                E
              </div>
              <div className="truncate">
                <p className="text-sm font-semibold leading-tight truncate">Projeto Echad</p>
                <p className="text-xs text-slate-400 truncate">{user?.tenant_name || 'Empresa Matriz'}</p>
              </div>
            </div>
          )}
          <button
            type="button"
            onClick={() => setCollapsed((prev) => !prev)}
            title={collapsed ? 'Expandir menu' : 'Recolher menu'}
            className="p-1.5 rounded-lg text-slate-400 hover:text-slate-100 hover:bg-slate-800 transition-colors cursor-pointer"
          >
            {collapsed ? <ChevronRight className="w-4 h-4" /> : <ChevronLeft className="w-4 h-4" />}
          </button>
        </div>

        <nav className="flex-1 p-3 space-y-1">
          {MENU_ITEMS.map((item) => {
            const Icon = item.icon;
            const isActive = activeSection === item.id;
            return (
              <button
                key={item.id}
                type="button"
                onClick={() => onSelectSection(item.id)}
                title={collapsed ? item.label : undefined}
                className={`w-full flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors cursor-pointer ${
                  isActive
                    ? 'bg-indigo-600 text-white'
                    : 'text-slate-300 hover:bg-slate-800 hover:text-white'
                }`}
              >
                <Icon className="w-5 h-5 shrink-0" />
                {!collapsed && <span className="truncate">{item.label}</span>}
              </button>
            );
          })}
          {user?.role_code?.toUpperCase() === 'ADMIN' && (
            <button
              type="button"
              onClick={() => onSelectSection('configuracoes')}
              title={collapsed ? 'Configurações' : undefined}
              className={`w-full flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors cursor-pointer ${
                activeSection === 'configuracoes'
                  ? 'bg-indigo-600 text-white'
                  : 'text-slate-300 hover:bg-slate-800 hover:text-white'
              }`}
            >
              <Settings className="w-5 h-5 shrink-0" />
              {!collapsed && <span className="truncate">Configurações</span>}
            </button>
          )}
        </nav>

        <div className="p-3 border-t border-slate-800">
          {!collapsed && user && (
            <div className="px-3 py-2 mb-2">
              <p className="text-xs font-medium text-slate-200 truncate">{user.name}</p>
              <p className="text-xs text-slate-400 truncate">{user.email}</p>
            </div>
          )}
          <button
            type="button"
            onClick={logout}
            title={collapsed ? 'Sair' : undefined}
            className="w-full flex items-center gap-3 px-3 py-2 rounded-lg text-sm text-rose-400 hover:bg-rose-950/40 transition-colors cursor-pointer"
          >
            <LogOut className="w-5 h-5 shrink-0" />
            {!collapsed && <span>Sair</span>}
          </button>
        </div>
      </aside>

      <main className="flex-1 flex flex-col min-w-0">
        <header className="h-16 px-6 border-b border-slate-800 bg-slate-900/50 flex items-center justify-between gap-4">
          <div className="flex items-center gap-4">
            <h2 className="text-base font-semibold text-slate-100">
              {MENU_ITEMS.find((m) => m.id === activeSection)?.label || 'Configurações'}
            </h2>
            <select
              value={selectedCompanyId}
              onChange={(e) => setSelectedCompanyId(e.target.value)}
              aria-label="Selecionar Empresa"
              className="bg-slate-950 border border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500"
            >
              <option value="">Todas as Empresas - Consolidado</option>
              {companies.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.trade_name}
                </option>
              ))}
            </select>
            {workspaces.length > 0 && onSelectWorkspace && (
              <select
                value={selectedWorkspaceId}
                onChange={(e) => onSelectWorkspace(e.target.value)}
                aria-label="Selecionar Workspace"
                className="bg-slate-950 border border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500"
              >
                {workspaces.map((ws) => (
                  <option key={ws.id} value={ws.id}>
                    {ws.name}
                  </option>
                ))}
              </select>
            )}
          </div>
          <div className="flex items-center gap-3">
            {onOpenSearch && (
              <button
                type="button"
                onClick={onOpenSearch}
                className="inline-flex items-center gap-2 bg-slate-950 border border-slate-800 hover:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-400 cursor-pointer"
              >
                <Search className="w-3.5 h-3.5" />
                <span>Buscar...</span>
                <kbd className="px-1.5 py-0.5 text-[10px] bg-slate-800 rounded text-slate-300">
                  Ctrl+K
                </kbd>
              </button>
            )}
            <span className="text-xs text-slate-400 hidden sm:inline">
              Ambiente: {user?.tenant_slug || 'empresa-matriz'}
            </span>
          </div>
        </header>
        <div className="flex-1 p-6 overflow-auto">{children}</div>
      </main>
    </div>
  );
}
