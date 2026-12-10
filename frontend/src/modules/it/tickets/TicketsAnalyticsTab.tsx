import { useEffect, useState } from 'react';
import { BarChart3, Download } from 'lucide-react';
import { useCompany } from '../../../contexts/CompanyContext';
import { api } from '../../../services/api';

interface AnalyticsData {
  summary: {
    total: number;
    abertos: number;
    em_andamento: number;
    sla_ok: number;
    sla_breached: number;
  };
  by_queue: {
    assigned_queue: string;
    total: number;
    avg_csat: number | null;
    avg_resolution_mins: number | null;
  }[];
  by_category: {
    category: string;
    total: number;
  }[];
}

export function TicketsAnalyticsTab() {
  const { selectedCompanyId } = useCompany();
  const [data, setData] = useState<AnalyticsData | null>(null);

  useEffect(() => {
    api
      .get<{ ok: boolean; data: AnalyticsData }>('/it/tickets/analytics', {
        params: selectedCompanyId ? { company_id: selectedCompanyId } : undefined,
      })
      .then((res) => {
        if (res.data.ok) setData(res.data.data);
      });
  }, [selectedCompanyId]);

  if (!data) {
    return <div className="text-xs text-slate-400">Carregando indicadores de SLA...</div>;
  }

  const total = Number(data.summary.total || 0);
  const slaOk = Number(data.summary.sla_ok || 0);
  const slaPct = total > 0 ? Math.round((slaOk / total) * 100) : 100;

  function exportCsv() {
    if (!data) return;
    const rows = [
      ['Metrica', 'Valor'],
      ['Total de Chamados', String(total)],
      ['Abertos', String(data.summary.abertos || 0)],
      ['Em Andamento', String(data.summary.em_andamento || 0)],
      ['SLA Cumprido (%)', `${slaPct}%`],
      ['SLA Estourado', String(data.summary.sla_breached || 0)],
      ...data.by_queue.map((q) => [
        `Fila ${q.assigned_queue}`,
        `Total: ${q.total} | TMA: ${q.avg_resolution_mins ?? 0}m | CSAT: ${q.avg_csat ?? '-'}`,
      ]),
    ];
    const csv = rows.map((r) => r.join(';')).join('\n');
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `service-review-ti-${new Date().toISOString().slice(0, 10)}.csv`;
    a.click();
    URL.revokeObjectURL(url);
  }

  return (
    <div className="space-y-5">
      <div className="flex items-center justify-between">
        <h3 className="text-sm font-semibold text-slate-100 flex items-center gap-2">
          <BarChart3 className="w-4 h-4 text-indigo-400" />
          Indicadores & Service Review (SLA)
        </h3>
        <button
          type="button"
          onClick={exportCsv}
          className="inline-flex items-center gap-1.5 text-xs bg-slate-800 hover:bg-slate-700 text-slate-200 px-3 py-1.5 rounded-lg cursor-pointer"
        >
          <Download className="w-3.5 h-3.5" />
          Exportar Relatório CSV
        </button>
      </div>

      {/* KPIs */}
      <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <p className="text-xs text-slate-400">SLA Global Cumprido</p>
          <p className="text-2xl font-bold text-emerald-400 mt-1">{slaPct}%</p>
        </div>
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <p className="text-xs text-slate-400">Total de Chamados</p>
          <p className="text-2xl font-bold text-slate-100 mt-1">{total}</p>
        </div>
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <p className="text-xs text-slate-400">Em Aberto / Andamento</p>
          <p className="text-2xl font-bold text-indigo-400 mt-1">
            {Number(data.summary.abertos || 0) + Number(data.summary.em_andamento || 0)}
          </p>
        </div>
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <p className="text-xs text-slate-400">SLA Estourado</p>
          <p className="text-2xl font-bold text-rose-400 mt-1">{data.summary.sla_breached || 0}</p>
        </div>
      </div>

      {/* Comparativo TI Interno vs Resolve */}
      <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
        {data.by_queue.map((q) => (
          <div key={q.assigned_queue} className="bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-2">
            <h4 className="text-sm font-semibold text-slate-100">
              {q.assigned_queue === 'ti_interno' ? 'TI Interno (Osafi)' : 'Resolve (Infraestrutura)'}
            </h4>
            <div className="grid grid-cols-3 gap-2 text-xs pt-1">
              <div>
                <p className="text-slate-400">Atendidos</p>
                <p className="text-base font-bold text-slate-100">{q.total}</p>
              </div>
              <div>
                <p className="text-slate-400">TMA Médio</p>
                <p className="text-base font-bold text-indigo-300">{q.avg_resolution_mins ?? 0} min</p>
              </div>
              <div>
                <p className="text-slate-400">Média CSAT</p>
                <p className="text-base font-bold text-amber-300">{q.avg_csat ?? '—'} ★</p>
              </div>
            </div>
          </div>
        ))}
      </div>

      {/* Top Categorias */}
      <div className="bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-3">
        <h4 className="text-sm font-semibold text-slate-100">Top Categorias de Problema</h4>
        <div className="space-y-2">
          {data.by_category.map((c) => (
            <div key={c.category} className="flex items-center justify-between text-xs">
              <span className="text-slate-300 capitalize">{c.category.replace(/_/g, ' ')}</span>
              <span className="font-semibold text-slate-100">{c.total}</span>
            </div>
          ))}
        </div>
      </div>
    </div>
  );
}
