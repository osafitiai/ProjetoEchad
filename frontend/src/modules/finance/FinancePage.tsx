import React, { useEffect, useMemo, useState } from 'react';
import { AlertTriangle, Plus, Trash2 } from 'lucide-react';
import { api } from '../../services/api';

interface FinancialEntry {
  id: string;
  department_id: string | null;
  department_name?: string | null;
  entry_type: 'receita' | 'despesa' | 'orcamento';
  description: string;
  amount: string | number;
  due_date: string | null;
  status: 'previsto' | 'pago' | 'atrasado' | 'cancelado' | 'pendente';
}

interface BudgetRow {
  department_id: string;
  department_name: string;
  cost_center_code: string;
  approved_budget: number;
  actual_expenses: number;
  committed_tasks: number;
  available_balance: number;
  consumption_pct: number;
}

function brl(v: number | string): string {
  return Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

export function FinancePage() {
  const [entries, setEntries] = useState<FinancialEntry[]>([]);
  const [budgets, setBudgets] = useState<BudgetRow[]>([]);
  const [filterType, setFilterType] = useState('');
  const [form, setForm] = useState({
    entry_type: 'despesa',
    description: '',
    amount: '',
    due_date: '',
    status: 'previsto',
    department_id: '',
  });

  async function loadAll() {
    const [eRes, bRes] = await Promise.all([
      api.get<{ ok: boolean; data: FinancialEntry[] }>('/finance/entries', {
        params: filterType ? { entry_type: filterType } : undefined,
      }),
      api.get<{ ok: boolean; data: BudgetRow[] }>('/finance/budget-vs-actual'),
    ]);
    setEntries(eRes.data.data || []);
    setBudgets(bRes.data.data || []);
  }

  useEffect(() => {
    loadAll();
  }, [filterType]);

  const totals = useMemo(() => {
    let receitas = 0;
    let despesasPagas = 0;
    let previstoPagar = 0;
    for (const e of entries) {
      const amt = Number(e.amount || 0);
      if (e.status === 'cancelado') continue;
      if (e.entry_type === 'receita') receitas += amt;
      if (e.entry_type === 'despesa') {
        if (e.status === 'pago') despesasPagas += amt;
        else previstoPagar += amt;
      }
    }
    return {
      receitas,
      despesasPagas,
      previstoPagar,
      saldo: receitas - despesasPagas,
    };
  }, [entries]);

  async function handleCreate(e: React.FormEvent) {
    e.preventDefault();
    await api.post('/finance/entries', {
      ...form,
      amount: Number(form.amount || 0),
    });
    setForm({
      entry_type: 'despesa',
      description: '',
      amount: '',
      due_date: '',
      status: 'previsto',
      department_id: '',
    });
    loadAll();
  }

  async function handleDelete(id: string) {
    await api.delete(`/finance/entries/${id}`);
    loadAll();
  }

  return (
    <div className="space-y-6">
      {/* Cards de resumo */}
      <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <p className="text-xs text-slate-400">Receitas</p>
          <p className="text-xl font-bold text-emerald-400 mt-1">{brl(totals.receitas)}</p>
        </div>
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <p className="text-xs text-slate-400">Despesas Pagas</p>
          <p className="text-xl font-bold text-rose-400 mt-1">{brl(totals.despesasPagas)}</p>
        </div>
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <p className="text-xs text-slate-400">Previsto a Pagar</p>
          <p className="text-xl font-bold text-amber-400 mt-1">{brl(totals.previstoPagar)}</p>
        </div>
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <p className="text-xs text-slate-400">Saldo</p>
          <p className="text-xl font-bold text-indigo-400 mt-1">{brl(totals.saldo)}</p>
        </div>
      </div>

      {/* Orçado vs Comprometido vs Realizado */}
      <div className="bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-4">
        <h3 className="text-sm font-semibold text-slate-100">
          Orçado vs. Comprometido (Planejamento) vs. Realizado por Centro de Custo
        </h3>
        <div className="space-y-4">
          {budgets.map((b) => {
            const alert = b.consumption_pct >= 85;
            const barWidth = Math.min(100, Math.max(0, b.consumption_pct));
            return (
              <div key={b.department_id} className="space-y-1.5">
                <div className="flex flex-wrap items-center justify-between text-xs">
                  <span className="font-medium text-slate-200">
                    {b.department_name} ({b.cost_center_code})
                  </span>
                  <div className="flex items-center gap-3 text-slate-400">
                    <span>Orçado: {brl(b.approved_budget)}</span>
                    <span>Realizado: {brl(b.actual_expenses)}</span>
                    <span>Comprometido: {brl(b.committed_tasks)}</span>
                    <span className={alert ? 'text-rose-400 font-semibold flex items-center gap-1' : 'text-slate-200'}>
                      {alert && <AlertTriangle className="w-3.5 h-3.5" />}
                      {b.consumption_pct}%
                    </span>
                  </div>
                </div>
                <div className="h-2.5 bg-slate-950 rounded-full overflow-hidden border border-slate-800">
                  <div
                    className={`h-full transition-all ${alert ? 'bg-rose-500' : 'bg-indigo-500'}`}
                    style={{ width: `${barWidth}%` }}
                  />
                </div>
              </div>
            );
          })}
        </div>
      </div>

      {/* Novo Lançamento */}
      <form
        onSubmit={handleCreate}
        className="bg-slate-900 border border-slate-800 rounded-xl p-4 grid grid-cols-1 md:grid-cols-6 gap-3"
      >
        <select
          value={form.entry_type}
          onChange={(e) => setForm({ ...form, entry_type: e.target.value })}
          className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
        >
          <option value="despesa">Despesa</option>
          <option value="receita">Receita</option>
          <option value="orcamento">Orçamento</option>
        </select>
        <input
          type="text"
          required
          placeholder="Descrição"
          value={form.description}
          onChange={(e) => setForm({ ...form, description: e.target.value })}
          className="md:col-span-2 bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
        />
        <input
          type="number"
          step="0.01"
          required
          placeholder="Valor (R$)"
          value={form.amount}
          onChange={(e) => setForm({ ...form, amount: e.target.value })}
          className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
        />
        <input
          type="date"
          value={form.due_date}
          onChange={(e) => setForm({ ...form, due_date: e.target.value })}
          className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
        />
        <button
          type="submit"
          className="inline-flex items-center justify-center gap-1.5 bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-medium rounded-lg px-3 py-2 cursor-pointer"
        >
          <Plus className="w-3.5 h-3.5" />
          Lançar
        </button>
      </form>

      {/* Tabela de Lançamentos */}
      <div className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
        <div className="px-4 py-3 border-b border-slate-800 flex items-center justify-between">
          <h4 className="text-sm font-semibold text-slate-100">Lançamentos Financeiros</h4>
          <select
            value={filterType}
            onChange={(e) => setFilterType(e.target.value)}
            className="bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-1 text-xs text-slate-200"
          >
            <option value="">Todos os tipos</option>
            <option value="receita">Receitas</option>
            <option value="despesa">Despesas</option>
            <option value="orcamento">Orçamento</option>
          </select>
        </div>
        <table className="w-full text-left text-sm">
          <thead>
            <tr className="border-b border-slate-800 text-xs text-slate-400 bg-slate-950/40">
              <th className="py-2.5 px-4">Descrição</th>
              <th className="py-2.5 px-3">Tipo</th>
              <th className="py-2.5 px-3">Vencimento</th>
              <th className="py-2.5 px-3">Status</th>
              <th className="py-2.5 px-3 text-right">Valor</th>
              <th className="py-2.5 px-4 text-right">Ações</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-800/70">
            {entries.map((e) => (
              <tr key={e.id} className="hover:bg-slate-800/30">
                <td className="py-2.5 px-4 text-slate-100 font-medium">{e.description}</td>
                <td className="py-2.5 px-3 text-xs capitalize text-slate-300">{e.entry_type}</td>
                <td className="py-2.5 px-3 text-xs text-slate-400">{e.due_date || '—'}</td>
                <td className="py-2.5 px-3 text-xs capitalize text-slate-300">{e.status}</td>
                <td className="py-2.5 px-3 text-xs text-right font-medium text-slate-200">
                  {brl(e.amount)}
                </td>
                <td className="py-2.5 px-4 text-right">
                  <button
                    type="button"
                    onClick={() => handleDelete(e.id)}
                    className="text-slate-400 hover:text-rose-400 cursor-pointer"
                  >
                    <Trash2 className="w-4 h-4" />
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}
