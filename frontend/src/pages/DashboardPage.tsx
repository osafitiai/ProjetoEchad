import { useEffect, useState } from 'react';
import { ArrowRight, FileText, KanbanSquare, Server, Users, Wallet } from 'lucide-react';
import { NavSection } from '../components/AppShell';
import { ItOverviewTab } from '../modules/it/ItOverviewTab';
import { api } from '../services/api';

interface DashboardSummary {
  tasks: {
    pendente: number;
    em_andamento: number;
    revisao: number;
    concluido: number;
    atrasadas: number;
  };
  docs: {
    documentos: number;
    quadros_visuais: number;
  };
  hr: {
    headcount_ativo: number;
    em_ferias_hoje: number;
  };
  finance: {
    receitas: number;
    despesas: number;
    saldo: number;
  };
  upcoming_deliveries: {
    id: string;
    title: string;
    status: string;
    priority: string;
    due_date: string;
    assignee_name: string | null;
  }[];
}

export function DashboardPage({ onNavigate }: { onNavigate: (s: NavSection) => void }) {
  const [summary, setSummary] = useState<DashboardSummary | null>(null);

  useEffect(() => {
    api.get<{ ok: boolean; data: DashboardSummary }>('/dashboard/summary').then((res) => {
      if (res.data.ok) setSummary(res.data.data);
    });
  }, []);

  if (!summary) {
    return <div className="text-sm text-slate-400">Carregando visão geral executiva...</div>;
  }

  return (
    <div className="space-y-6">
      {/* KPIs Unificados */}
      <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <button
          type="button"
          onClick={() => onNavigate('planejamento')}
          className="text-left bg-slate-900 border border-slate-800 hover:border-indigo-500/50 rounded-xl p-5 transition-colors cursor-pointer"
        >
          <div className="flex items-center justify-between text-indigo-400 mb-2">
            <KanbanSquare className="w-5 h-5" />
            <ArrowRight className="w-4 h-4" />
          </div>
          <p className="text-xs text-slate-400">Planejamento</p>
          <p className="text-2xl font-bold text-slate-100 mt-1">
            {Number(summary.tasks.em_andamento || 0) + Number(summary.tasks.pendente || 0)} abertas
          </p>
          <p className="text-xs text-rose-400 mt-1">{summary.tasks.atrasadas || 0} atrasadas</p>
        </button>

        <button
          type="button"
          onClick={() => onNavigate('docs-canvas')}
          className="text-left bg-slate-900 border border-slate-800 hover:border-indigo-500/50 rounded-xl p-5 transition-colors cursor-pointer"
        >
          <div className="flex items-center justify-between text-sky-400 mb-2">
            <FileText className="w-5 h-5" />
            <ArrowRight className="w-4 h-4" />
          </div>
          <p className="text-xs text-slate-400">Docs & Canvas</p>
          <p className="text-2xl font-bold text-slate-100 mt-1">
            {Number(summary.docs.documentos || 0) + Number(summary.docs.quadros_visuais || 0)} itens
          </p>
          <p className="text-xs text-slate-400 mt-1">
            {summary.docs.documentos || 0} docs · {summary.docs.quadros_visuais || 0} canvas
          </p>
        </button>

        <button
          type="button"
          onClick={() => onNavigate('rh')}
          className="text-left bg-slate-900 border border-slate-800 hover:border-indigo-500/50 rounded-xl p-5 transition-colors cursor-pointer"
        >
          <div className="flex items-center justify-between text-emerald-400 mb-2">
            <Users className="w-5 h-5" />
            <ArrowRight className="w-4 h-4" />
          </div>
          <p className="text-xs text-slate-400">Recursos Humanos</p>
          <p className="text-2xl font-bold text-slate-100 mt-1">
            {summary.hr.headcount_ativo || 0} ativos
          </p>
          <p className="text-xs text-amber-400 mt-1">
            {summary.hr.em_ferias_hoje || 0} em férias hoje
          </p>
        </button>

        <button
          type="button"
          onClick={() => onNavigate('financeiro')}
          className="text-left bg-slate-900 border border-slate-800 hover:border-indigo-500/50 rounded-xl p-5 transition-colors cursor-pointer"
        >
          <div className="flex items-center justify-between text-amber-400 mb-2">
            <Wallet className="w-5 h-5" />
            <ArrowRight className="w-4 h-4" />
          </div>
          <p className="text-xs text-slate-400">Saldo do Mês</p>
          <p className="text-2xl font-bold text-slate-100 mt-1">
            {Number(summary.finance.saldo || 0).toLocaleString('pt-BR', {
              style: 'currency',
              currency: 'BRL',
            })}
          </p>
          <p className="text-xs text-slate-400 mt-1">
            Receitas:{' '}
            {Number(summary.finance.receitas || 0).toLocaleString('pt-BR', {
              style: 'currency',
              currency: 'BRL',
            })}
          </p>
        </button>
      </div>

      {/* Pilar de TI */}
      <div className="space-y-3">
        <div className="flex items-center justify-between">
          <h3 className="text-sm font-semibold text-slate-100 flex items-center gap-2">
            <Server className="w-4 h-4 text-indigo-400" />
            Pilar de TI
          </h3>
          <button
            type="button"
            onClick={() => onNavigate('ti')}
            className="text-xs text-indigo-400 hover:text-indigo-300 cursor-pointer"
          >
            Abrir Tecnologia (TI) →
          </button>
        </div>
        <ItOverviewTab />
      </div>

      {/* Próximas 5 entregas críticas */}
      <div className="bg-slate-900 border border-slate-800 rounded-xl p-5">
        <h3 className="text-sm font-semibold text-slate-100 mb-3">
          Próximas 5 Entregas Críticas
        </h3>
        {summary.upcoming_deliveries.length === 0 ? (
          <p className="text-xs text-slate-400">Nenhuma entrega pendente com prazo definido.</p>
        ) : (
          <div className="divide-y divide-slate-800/70">
            {summary.upcoming_deliveries.map((t) => (
              <div key={t.id} className="py-2.5 flex items-center justify-between text-sm">
                <div>
                  <p className="font-medium text-slate-100">{t.title}</p>
                  <p className="text-xs text-slate-400">
                    {t.assignee_name || 'Sem responsável'} · Prioridade: {t.priority}
                  </p>
                </div>
                <span className="text-xs text-slate-300">{t.due_date}</span>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
}
