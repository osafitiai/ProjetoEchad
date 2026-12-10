import { useEffect, useMemo, useState } from 'react';
import { AlertTriangle, Clock, PauseCircle, Plus, Search } from 'lucide-react';
import { useCompany } from '../../../contexts/CompanyContext';
import { api } from '../../../services/api';
import { NewTicketModal } from './NewTicketModal';
import { TicketsAnalyticsTab } from './TicketsAnalyticsTab';
import { TicketComment, TicketDetail, TicketDetailDrawer, TicketWatcher } from './TicketDetailDrawer';

interface TicketItem {
  id: string;
  ticket_code: string;
  company_id: string;
  company_name: string;
  requester_name: string;
  assigned_name: string | null;
  assigned_queue: 'ti_interno' | 'resolve';
  priority: 'P1' | 'P2' | 'P3' | 'P4';
  status: string;
  subject: string;
  description: string;
  resolution_due_at: string;
  sla_paused_at: string | null;
  created_at: string;
}

const PRIO_BADGE: Record<string, string> = {
  P1: 'bg-rose-500/20 text-rose-300 border-rose-500/40',
  P2: 'bg-orange-500/20 text-orange-300 border-orange-500/40',
  P3: 'bg-sky-500/20 text-sky-300 border-sky-500/40',
  P4: 'bg-slate-700 text-slate-300 border-slate-600',
};

function formatSlaCountdown(dueAt: string, pausedAt: string | null, status: string): { text: string; color: string } {
  if (status === 'resolvido' || status === 'concluido') {
    return { text: 'Finalizado', color: 'text-emerald-400' };
  }
  if (pausedAt) {
    return { text: 'SLA Pausado', color: 'text-amber-400' };
  }
  const diffMs = new Date(dueAt.replace(' ', 'T')).getTime() - Date.now();
  const mins = Math.round(diffMs / 60000);
  if (mins < 0) {
    return { text: `Estourado (${Math.abs(mins)}m)`, color: 'text-rose-400 font-semibold' };
  }
  if (mins <= 60) {
    return { text: `${mins}m restantes`, color: 'text-amber-400 font-semibold' };
  }
  const hrs = Math.floor(mins / 60);
  return { text: `${hrs}h ${mins % 60}m`, color: 'text-emerald-300' };
}

export function TicketsPage() {
  const { selectedCompanyId } = useCompany();
  const [tickets, setTickets] = useState<TicketItem[]>([]);
  const [massIncidents, setMassIncidents] = useState<{ id: string; ticket_code: string; subject: string; company_name: string }[]>([]);
  const [viewTab, setViewTab] = useState<'todos' | 'ti_interno' | 'resolve' | 'analytics'>('todos');
  const [q, setQ] = useState('');
  const [filterPrio, setFilterPrio] = useState('');
  const [filterStatus, setFilterStatus] = useState('');
  const [newOpen, setNewOpen] = useState(false);

  const [selected, setSelected] = useState<TicketDetail | null>(null);
  const [comments, setComments] = useState<TicketComment[]>([]);
  const [watchers, setWatchers] = useState<TicketWatcher[]>([]);

  async function loadTickets() {
    const params: Record<string, string> = {};
    if (selectedCompanyId) params.company_id = selectedCompanyId;
    if (viewTab !== 'todos' && viewTab !== 'analytics') params.assigned_queue = viewTab;
    if (filterPrio) params.priority = filterPrio;
    if (filterStatus) params.status = filterStatus;

    const [tRes, mRes] = await Promise.all([
      api.get<{ ok: boolean; data: TicketItem[] }>('/it/tickets', { params }),
      api.get<{ ok: boolean; data: { id: string; ticket_code: string; subject: string; company_name: string }[] }>(
        '/it/tickets/active-mass-incidents'
      ),
    ]);
    if (tRes.data.ok) setTickets(tRes.data.data || []);
    if (mRes.data.ok) setMassIncidents(mRes.data.data || []);
  }

  useEffect(() => {
    loadTickets();
  }, [selectedCompanyId, viewTab, filterPrio, filterStatus]);

  const filtered = useMemo(() => {
    const term = q.trim().toLowerCase();
    if (!term) return tickets;
    return tickets.filter(
      (t) =>
        t.ticket_code.toLowerCase().includes(term) ||
        t.subject.toLowerCase().includes(term) ||
        t.requester_name.toLowerCase().includes(term)
    );
  }, [tickets, q]);

  async function openTicket(t: { id: string }) {
    const res = await api.get<{
      ok: boolean;
      data: { ticket: TicketDetail; comments: TicketComment[]; watchers: TicketWatcher[] };
    }>(`/it/tickets/${t.id}`);
    if (res.data.ok) {
      setSelected(res.data.data.ticket);
      setComments(res.data.data.comments || []);
      setWatchers(res.data.data.watchers || []);
    }
  }

  return (
    <div className="space-y-5">
      {/* Banner Preventivo de Incidente Massivo */}
      {massIncidents.length > 0 && (
        <div className="bg-rose-950/60 border border-rose-700 rounded-xl p-4 flex flex-wrap items-center justify-between gap-3">
          <div className="flex items-center gap-3 text-sm text-rose-200">
            <AlertTriangle className="w-5 h-5 text-rose-400 shrink-0" />
            <div>
              <strong>Incidente Massivo Ativo ({massIncidents[0].ticket_code}):</strong>{' '}
              {massIncidents[0].subject}
            </div>
          </div>
          <button
            type="button"
            onClick={() => openTicket({ id: massIncidents[0].id })}
            className="text-xs font-medium bg-rose-600 hover:bg-rose-500 text-white px-3 py-1.5 rounded-lg cursor-pointer"
          >
            Estou com este mesmo problema
          </button>
        </div>
      )}

      {/* Abas de Fila */}
      <div className="flex flex-wrap items-center justify-between gap-3 bg-slate-900 border border-slate-800 rounded-xl p-3">
        <div className="flex flex-wrap gap-2">
          <button
            type="button"
            onClick={() => setViewTab('todos')}
            className={`px-3.5 py-1.5 rounded-lg text-xs font-medium cursor-pointer ${
              viewTab === 'todos' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
            }`}
          >
            Todos / Meus Chamados
          </button>
          <button
            type="button"
            onClick={() => setViewTab('ti_interno')}
            className={`px-3.5 py-1.5 rounded-lg text-xs font-medium cursor-pointer ${
              viewTab === 'ti_interno' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
            }`}
          >
            Fila TI Interno
          </button>
          <button
            type="button"
            onClick={() => setViewTab('resolve')}
            className={`px-3.5 py-1.5 rounded-lg text-xs font-medium cursor-pointer ${
              viewTab === 'resolve' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
            }`}
          >
            Fila Resolve (Infra)
          </button>
          <button
            type="button"
            onClick={() => setViewTab('analytics')}
            className={`px-3.5 py-1.5 rounded-lg text-xs font-medium cursor-pointer ${
              viewTab === 'analytics' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
            }`}
          >
            Indicadores & SLA
          </button>
        </div>

        <button
          type="button"
          onClick={() => setNewOpen(true)}
          className="inline-flex items-center gap-1.5 bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-medium px-3.5 py-2 rounded-lg cursor-pointer"
        >
          <Plus className="w-4 h-4" />
          Abrir Chamado
        </button>
      </div>

      {viewTab === 'analytics' ? (
        <TicketsAnalyticsTab />
      ) : (
        <>
          {/* Filtros Rápidos */}
      <div className="bg-slate-900 border border-slate-800 rounded-xl p-3 flex flex-wrap gap-3">
        <div className="relative flex-1 min-w-[220px]">
          <Search className="w-4 h-4 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2" />
          <input
            type="text"
            value={q}
            onChange={(e) => setQ(e.target.value)}
            placeholder="Buscar por código (OSA-2026-...) ou assunto..."
            className="w-full bg-slate-950 border border-slate-800 rounded-lg pl-9 pr-3 py-2 text-xs text-slate-100"
          />
        </div>
        <select
          value={filterPrio}
          onChange={(e) => setFilterPrio(e.target.value)}
          className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-200"
        >
          <option value="">Todas prioridades</option>
          <option value="P1">P1 (Crítica)</option>
          <option value="P2">P2 (Alta)</option>
          <option value="P3">P3 (Média)</option>
          <option value="P4">P4 (Baixa)</option>
        </select>
        <select
          value={filterStatus}
          onChange={(e) => setFilterStatus(e.target.value)}
          className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-200"
        >
          <option value="">Todos status</option>
          <option value="aberto">Aberto</option>
          <option value="em_andamento">Em Andamento</option>
          <option value="aguardando_solicitante">Aguardando Solicitante</option>
          <option value="aguardando_terceiro">Aguardando Terceiro</option>
          <option value="resolvido">Resolvido</option>
          <option value="concluido">Concluído</option>
        </select>
      </div>

      {/* Tabela */}
      <div className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
        <table className="w-full text-left text-sm">
          <thead>
            <tr className="border-b border-slate-800 text-xs text-slate-400 bg-slate-950/40">
              <th className="py-3 px-4">Código</th>
              <th className="py-3 px-3">Assunto</th>
              <th className="py-3 px-3">Empresa / Fila</th>
              <th className="py-3 px-3">Prioridade</th>
              <th className="py-3 px-3">Status</th>
              <th className="py-3 px-4 text-right">SLA</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-800/70">
            {filtered.map((t) => {
              const sla = formatSlaCountdown(t.resolution_due_at, t.sla_paused_at, t.status);
              return (
                <tr
                  key={t.id}
                  onClick={() => openTicket(t)}
                  className="hover:bg-slate-800/30 cursor-pointer"
                >
                  <td className="py-3 px-4 font-mono text-xs text-indigo-300">{t.ticket_code}</td>
                  <td className="py-3 px-3">
                    <p className="font-medium text-slate-100">{t.subject}</p>
                    <p className="text-xs text-slate-400">Por: {t.requester_name}</p>
                  </td>
                  <td className="py-3 px-3 text-xs text-slate-300">
                    {t.company_name} ·{' '}
                    <span className="text-slate-400">
                      {t.assigned_queue === 'ti_interno' ? 'TI Interno' : 'Resolve'}
                    </span>
                  </td>
                  <td className="py-3 px-3">
                    <span className={`text-xs px-2 py-0.5 rounded border font-medium ${PRIO_BADGE[t.priority]}`}>
                      {t.priority}
                    </span>
                  </td>
                  <td className="py-3 px-3 text-xs capitalize text-slate-300">
                    {t.status.replace(/_/g, ' ')}
                  </td>
                  <td className={`py-3 px-4 text-right text-xs ${sla.color}`}>
                    <span className="inline-flex items-center gap-1">
                      {t.sla_paused_at ? <PauseCircle className="w-3.5 h-3.5" /> : <Clock className="w-3.5 h-3.5" />}
                      {sla.text}
                    </span>
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
        </>
      )}

      {selected && (
        <TicketDetailDrawer
          ticket={selected}
          comments={comments}
          watchers={watchers}
          onClose={() => setSelected(null)}
          onRefresh={() => {
            loadTickets();
            openTicket(selected);
          }}
        />
      )}

      <NewTicketModal open={newOpen} onClose={() => setNewOpen(false)} onCreated={loadTickets} />
    </div>
  );
}
