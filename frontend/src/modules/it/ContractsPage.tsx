import React, { useEffect, useMemo, useState } from 'react';
import {
  AlertTriangle,
  Building2,
  CalendarClock,
  KanbanSquare,
  Plus,
  Users,
  Wallet,
  X,
} from 'lucide-react';
import { useCompany } from '../../contexts/CompanyContext';
import { api } from '../../services/api';

interface ContractItem {
  id: string;
  company_id: string;
  company_name: string;
  department_id: string;
  department_name: string;
  cost_center_code: string;
  manager_employee_id: string;
  manager_name: string;
  vendor_name: string;
  system_name: string;
  category: string;
  billing_cycle: string;
  contract_value: string | number;
  monthly_equivalent_value: string | number;
  payment_method: string;
  renewal_date: string;
  notice_days: number;
  status: string;
  days_to_renewal: number;
  in_notice_window: boolean;
}

interface ContractSummary {
  mrr: number;
  arr: number;
  active_count: number;
  renewing_45d: number;
  by_company: { id: string; trade_name: string; mrr: string | number }[];
  by_department: { id: string; name: string; cost_center_code: string; mrr: string | number }[];
}

interface LookupOption {
  id: string;
  name?: string;
  full_name?: string;
}

function brl(v: number | string): string {
  return Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

export function ContractsPage() {
  const { companies, selectedCompanyId } = useCompany();
  const [contracts, setContracts] = useState<ContractItem[]>([]);
  const [summary, setSummary] = useState<ContractSummary>({
    mrr: 0,
    arr: 0,
    active_count: 0,
    renewing_45d: 0,
    by_company: [],
    by_department: [],
  });
  const [departments, setDepartments] = useState<LookupOption[]>([]);
  const [employees, setEmployees] = useState<LookupOption[]>([]);
  const [viewMode, setViewMode] = useState<'empresa' | 'gestor'>('empresa');
  const [filterStatus, setFilterStatus] = useState('');

  const [modalOpen, setModalOpen] = useState(false);
  const [form, setForm] = useState({
    company_id: '',
    department_id: '',
    manager_employee_id: '',
    vendor_name: '',
    system_name: '',
    category: 'saas',
    billing_cycle: 'mensal',
    contract_value: '',
    payment_method: 'boleto',
    renewal_date: '',
    notice_days: '30',
  });

  async function loadAll() {
    const params: Record<string, string> = {};
    if (selectedCompanyId) params.company_id = selectedCompanyId;
    if (filterStatus) params.status = filterStatus;

    const [cRes, sRes, lRes] = await Promise.all([
      api.get<{ ok: boolean; data: ContractItem[] }>('/it/contracts', { params }),
      api.get<{ ok: boolean; data: ContractSummary }>('/it/contracts/summary', {
        params: selectedCompanyId ? { company_id: selectedCompanyId } : undefined,
      }),
      api.get<{ ok: boolean; data: { departments: LookupOption[]; employees: LookupOption[] } }>(
        '/planning/lookups'
      ),
    ]);

    if (cRes.data.ok) setContracts(cRes.data.data || []);
    if (sRes.data.ok) setSummary(sRes.data.data);
    if (lRes.data.ok) {
      setDepartments(lRes.data.data.departments || []);
      setEmployees(lRes.data.data.employees || []);
    }
  }

  useEffect(() => {
    loadAll();
  }, [selectedCompanyId, filterStatus]);

  const grouped = useMemo(() => {
    const map: Record<string, { label: string; mrr: number; items: ContractItem[] }> = {};
    for (const c of contracts) {
      const key = viewMode === 'empresa' ? c.company_id : c.manager_employee_id;
      const label =
        viewMode === 'empresa'
          ? c.company_name
          : `${c.manager_name} · ${c.department_name} (${c.cost_center_code})`;
      if (!map[key]) map[key] = { label, mrr: 0, items: [] };
      map[key].items.push(c);
      map[key].mrr += Number(c.monthly_equivalent_value || 0);
    }
    return Object.values(map);
  }, [contracts, viewMode]);

  async function handleCreate(e: React.FormEvent) {
    e.preventDefault();
    await api.post('/it/contracts', {
      ...form,
      company_id: form.company_id || selectedCompanyId || companies[0]?.id || '',
      contract_value: Number(form.contract_value || 0),
      notice_days: Number(form.notice_days || 30),
    });
    setModalOpen(false);
    loadAll();
  }

  async function handleForecast(id: string) {
    const res = await api.post<{ ok: boolean; data: { created_entries: number } }>(
      `/it/contracts/${id}/generate-financial-forecast`,
      { months: 3 }
    );
    if (res.data.ok) {
      alert(`Previsão gerada no Financeiro: ${res.data.data.created_entries} lançamento(s).`);
    }
  }

  async function handleRenewalTask(id: string) {
    const res = await api.post<{ ok: boolean }>(`/it/contracts/${id}/create-renewal-task`);
    if (res.data.ok) {
      alert('Tarefa de renovação criada no Planejamento.');
    }
  }

  return (
    <div className="space-y-5">
      {/* KPIs */}
      <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <p className="text-xs text-slate-400">MRR de TI (Custo Mensal)</p>
          <p className="text-2xl font-bold text-indigo-400 mt-1">{brl(summary.mrr)}</p>
        </div>
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <p className="text-xs text-slate-400">Projeção Anual (ARR)</p>
          <p className="text-2xl font-bold text-slate-100 mt-1">{brl(summary.arr)}</p>
        </div>
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <p className="text-xs text-slate-400">Contratos Ativos</p>
          <p className="text-2xl font-bold text-emerald-400 mt-1">{summary.active_count}</p>
        </div>
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <p className="text-xs text-slate-400">Renovação nos próximos 45d</p>
          <p className="text-2xl font-bold text-amber-400 mt-1">{summary.renewing_45d}</p>
        </div>
      </div>

      {/* Barra de controles */}
      <div className="bg-slate-900 border border-slate-800 rounded-xl p-4 flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-2 bg-slate-950 border border-slate-800 rounded-lg p-1">
          <button
            type="button"
            onClick={() => setViewMode('empresa')}
            className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-medium cursor-pointer ${
              viewMode === 'empresa' ? 'bg-indigo-600 text-white' : 'text-slate-400 hover:text-white'
            }`}
          >
            <Building2 className="w-3.5 h-3.5" />
            Consolidado por Empresa
          </button>
          <button
            type="button"
            onClick={() => setViewMode('gestor')}
            className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-medium cursor-pointer ${
              viewMode === 'gestor' ? 'bg-indigo-600 text-white' : 'text-slate-400 hover:text-white'
            }`}
          >
            <Users className="w-3.5 h-3.5" />
            Por Gestor de Setor
          </button>
        </div>

        <div className="flex items-center gap-3">
          <select
            value={filterStatus}
            onChange={(e) => setFilterStatus(e.target.value)}
            className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-200"
          >
            <option value="">Todos os status</option>
            <option value="ativo">Ativo</option>
            <option value="em_renovacao">Em Renovação</option>
            <option value="suspenso">Suspenso</option>
            <option value="cancelado">Cancelado</option>
          </select>
          <button
            type="button"
            onClick={() => setModalOpen(true)}
            className="inline-flex items-center gap-1.5 bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-medium px-3.5 py-2 rounded-lg cursor-pointer"
          >
            <Plus className="w-4 h-4" />
            Novo Contrato
          </button>
        </div>
      </div>

      {/* Grupos de Contratos */}
      {grouped.map((grp) => (
        <div key={grp.label} className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
          <div className="px-4 py-3 border-b border-slate-800 flex items-center justify-between bg-slate-950/40">
            <span className="text-sm font-semibold text-slate-100">{grp.label}</span>
            <span className="text-xs text-indigo-300 font-medium">MRR: {brl(grp.mrr)}</span>
          </div>
          <table className="w-full text-left text-sm">
            <thead>
              <tr className="border-b border-slate-800 text-xs text-slate-400">
                <th className="py-2.5 px-4">Sistema / Fornecedor</th>
                <th className="py-2.5 px-3">Ciclo</th>
                <th className="py-2.5 px-3">Mensalizado</th>
                <th className="py-2.5 px-3">Renovação</th>
                <th className="py-2.5 px-3">Status</th>
                <th className="py-2.5 px-4 text-right">Ações</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-800/70">
              {grp.items.map((c) => (
                <tr key={c.id} className="hover:bg-slate-800/30">
                  <td className="py-3 px-4">
                    <p className="font-medium text-slate-100">{c.system_name}</p>
                    <p className="text-xs text-slate-400">
                      {c.vendor_name} · {c.department_name}
                    </p>
                  </td>
                  <td className="py-3 px-3 text-xs capitalize text-slate-300">{c.billing_cycle}</td>
                  <td className="py-3 px-3 text-xs font-medium text-slate-200">
                    {brl(c.monthly_equivalent_value)}
                  </td>
                  <td className="py-3 px-3 text-xs">
                    <span
                      className={`inline-flex items-center gap-1 ${
                        c.in_notice_window ? 'text-amber-400 font-semibold' : 'text-slate-300'
                      }`}
                    >
                      {c.in_notice_window && <AlertTriangle className="w-3.5 h-3.5" />}
                      <CalendarClock className="w-3.5 h-3.5" />
                      {c.renewal_date} ({c.days_to_renewal}d)
                    </span>
                  </td>
                  <td className="py-3 px-3 text-xs">
                    <span className="px-2 py-0.5 rounded-full bg-slate-800 text-slate-200 capitalize">
                      {c.status.replace('_', ' ')}
                    </span>
                  </td>
                  <td className="py-3 px-4 text-right space-x-1.5">
                    <button
                      type="button"
                      onClick={() => handleForecast(c.id)}
                      className="p-1.5 rounded bg-slate-800 hover:bg-slate-700 text-emerald-300 cursor-pointer"
                      title="Projetar no Financeiro"
                    >
                      <Wallet className="w-3.5 h-3.5" />
                    </button>
                    <button
                      type="button"
                      onClick={() => handleRenewalTask(c.id)}
                      className="p-1.5 rounded bg-slate-800 hover:bg-slate-700 text-indigo-300 cursor-pointer"
                      title="Criar Tarefa de Renovação"
                    >
                      <KanbanSquare className="w-3.5 h-3.5" />
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ))}

      {/* Modal Novo Contrato */}
      {modalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
          <form
            onSubmit={handleCreate}
            className="w-full max-w-lg bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-3"
          >
            <div className="flex items-center justify-between">
              <h4 className="text-sm font-semibold text-slate-100">Novo Contrato / SaaS</h4>
              <button type="button" onClick={() => setModalOpen(false)} className="text-slate-400">
                <X className="w-4 h-4" />
              </button>
            </div>
            <div className="grid grid-cols-2 gap-3">
              <select
                required
                value={form.company_id || selectedCompanyId}
                onChange={(e) => setForm({ ...form, company_id: e.target.value })}
                className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
              >
                <option value="">Empresa...</option>
                {companies.map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.trade_name}
                  </option>
                ))}
              </select>
              <select
                required
                value={form.department_id}
                onChange={(e) => setForm({ ...form, department_id: e.target.value })}
                className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
              >
                <option value="">Setor / Centro de Custo...</option>
                {departments.map((d) => (
                  <option key={d.id} value={d.id}>
                    {d.name}
                  </option>
                ))}
              </select>
              <select
                required
                value={form.manager_employee_id}
                onChange={(e) => setForm({ ...form, manager_employee_id: e.target.value })}
                className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
              >
                <option value="">Gestor responsável...</option>
                {employees.map((emp) => (
                  <option key={emp.id} value={emp.id}>
                    {emp.full_name}
                  </option>
                ))}
              </select>
              <input
                type="text"
                required
                placeholder="Fornecedor (ex: Microsoft)"
                value={form.vendor_name}
                onChange={(e) => setForm({ ...form, vendor_name: e.target.value })}
                className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
              />
              <input
                type="text"
                required
                placeholder="Sistema / Software"
                value={form.system_name}
                onChange={(e) => setForm({ ...form, system_name: e.target.value })}
                className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
              />
              <select
                value={form.billing_cycle}
                onChange={(e) => setForm({ ...form, billing_cycle: e.target.value })}
                className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
              >
                <option value="mensal">Mensal</option>
                <option value="trimestral">Trimestral</option>
                <option value="semestral">Semestral</option>
                <option value="anual">Anual</option>
                <option value="sob_demanda">Sob Demanda</option>
              </select>
              <input
                type="number"
                step="0.01"
                required
                placeholder="Valor do ciclo (R$)"
                value={form.contract_value}
                onChange={(e) => setForm({ ...form, contract_value: e.target.value })}
                className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
              />
              <input
                type="date"
                required
                value={form.renewal_date}
                onChange={(e) => setForm({ ...form, renewal_date: e.target.value })}
                className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
              />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <button
                type="button"
                onClick={() => setModalOpen(false)}
                className="px-3 py-1.5 text-xs text-slate-300 cursor-pointer"
              >
                Cancelar
              </button>
              <button
                type="submit"
                className="px-4 py-1.5 text-xs font-medium bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg cursor-pointer"
              >
                Salvar Contrato
              </button>
            </div>
          </form>
        </div>
      )}
    </div>
  );
}
