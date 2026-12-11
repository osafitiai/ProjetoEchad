import React, { useEffect, useState } from 'react';
import { Calendar, Plus, Target, TrendingUp, X } from 'lucide-react';
import { useCompany } from '../../../contexts/CompanyContext';
import { api } from '../../../services/api';

interface GoalCycle {
  id: string;
  title: string;
  status: string;
}

interface KeyResult {
  id: string;
  title: string;
  metric_type: string;
  target_value: string | number;
  current_value: string | number;
  unit_label: string | null;
  progress_percent: string | number;
}

interface GoalItem {
  id: string;
  scope_level: string;
  title: string;
  owner_name: string;
  company_name: string | null;
  department_name: string | null;
  progress_percent: string | number;
  health_status: string;
  due_date: string | null;
  key_results: KeyResult[];
}

export function GoalsTab() {
  const { selectedCompanyId } = useCompany();
  const [cycles, setCycles] = useState<GoalCycle[]>([]);
  const [selectedCycleId, setSelectedCycleId] = useState('');
  const [goals, setGoals] = useState<GoalItem[]>([]);
  const [employees, setEmployees] = useState<{ id: string; full_name: string }[]>([]);

  const [cycleModal, setCycleModal] = useState(false);
  const [cycleTitle, setCycleTitle] = useState('');

  const [goalModal, setGoalModal] = useState(false);
  const [goalForm, setGoalForm] = useState({
    scope_level: 'individual',
    owner_employee_id: '',
    title: '',
    kr_title: '',
    kr_target: '100',
  });

  const [checkinKr, setCheckinKr] = useState<KeyResult | null>(null);
  const [checkinVal, setCheckinVal] = useState('');
  const [checkinHealth, setCheckinHealth] = useState('no_prazo');
  const [checkinComment, setCheckinComment] = useState('');

  async function loadAll() {
    const [cRes, gRes, lRes] = await Promise.all([
      api.get<{ ok: boolean; data: GoalCycle[] }>('/hr/goal-cycles'),
      api.get<{ ok: boolean; data: GoalItem[] }>('/hr/goals', {
        params: {
          ...(selectedCompanyId ? { company_id: selectedCompanyId } : {}),
          ...(selectedCycleId ? { cycle_id: selectedCycleId } : {}),
        },
      }),
      api.get<{ ok: boolean; data: { employees: { id: string; full_name: string }[] } }>(
        '/planning/lookups'
      ),
    ]);

    if (cRes.data.ok) setCycles(cRes.data.data || []);
    if (gRes.data.ok) setGoals(gRes.data.data || []);
    if (lRes.data.ok) setEmployees(lRes.data.data.employees || []);
  }

  useEffect(() => {
    loadAll();
  }, [selectedCompanyId, selectedCycleId]);

  async function handleCreateCycle(e: React.FormEvent) {
    e.preventDefault();
    await api.post('/hr/goal-cycles', { title: cycleTitle });
    setCycleTitle('');
    setCycleModal(false);
    loadAll();
  }

  async function handleCreateGoal(e: React.FormEvent) {
    e.preventDefault();
    await api.post('/hr/goals', {
      cycle_id: selectedCycleId || null,
      company_id: selectedCompanyId || null,
      scope_level: goalForm.scope_level,
      owner_employee_id: goalForm.owner_employee_id,
      title: goalForm.title,
      key_results: goalForm.kr_title
        ? [
            {
              title: goalForm.kr_title,
              metric_type: 'percentual',
              target_value: Number(goalForm.kr_target || 100),
            },
          ]
        : [],
    });
    setGoalModal(false);
    setGoalForm({ scope_level: 'individual', owner_employee_id: '', title: '', kr_title: '', kr_target: '100' });
    loadAll();
  }

  async function handleCheckin(e: React.FormEvent) {
    e.preventDefault();
    if (!checkinKr) return;
    await api.post(`/hr/key-results/${checkinKr.id}/checkin`, {
      new_value: Number(checkinVal || 0),
      health_status: checkinHealth,
      comment: checkinComment || 'Atualização de progresso',
    });
    setCheckinKr(null);
    setCheckinComment('');
    loadAll();
  }

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3 bg-slate-900 border border-slate-800 rounded-xl p-3">
        <div className="flex items-center gap-2">
          <Calendar className="w-4 h-4 text-indigo-400" />
          <select
            value={selectedCycleId}
            onChange={(e) => setSelectedCycleId(e.target.value)}
            className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-1.5 text-xs text-slate-100"
          >
            <option value="">Todas / Metas Contínuas</option>
            {cycles.map((c) => (
              <option key={c.id} value={c.id}>
                {c.title}
              </option>
            ))}
          </select>
          <button
            type="button"
            onClick={() => setCycleModal(true)}
            className="text-xs px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 cursor-pointer"
          >
            + Configurar Ciclos
          </button>
        </div>

        <button
          type="button"
          onClick={() => setGoalModal(true)}
          className="inline-flex items-center gap-1.5 bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-medium px-3.5 py-2 rounded-lg cursor-pointer"
        >
          <Plus className="w-4 h-4" />
          Nova Meta
        </button>
      </div>

      {/* Lista de Metas */}
      <div className="space-y-4">
        {goals.map((g) => (
          <div key={g.id} className="bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div className="flex items-center gap-2">
                <Target className="w-4 h-4 text-indigo-400" />
                <span className="text-[11px] uppercase px-2 py-0.5 rounded bg-slate-800 text-indigo-300">
                  {g.scope_level}
                </span>
                <h4 className="text-sm font-semibold text-slate-100">{g.title}</h4>
              </div>
              <span className="text-xs font-bold text-emerald-400">{g.progress_percent}%</span>
            </div>

            <div className="h-2 bg-slate-950 rounded-full overflow-hidden border border-slate-800">
              <div
                className="h-full bg-indigo-500 transition-all"
                style={{ width: `${Math.min(100, Number(g.progress_percent || 0))}%` }}
              />
            </div>

            <div className="text-xs text-slate-400 flex flex-wrap gap-3">
              <span>Responsável: {g.owner_name}</span>
              <span>Saúde: {g.health_status.replace('_', ' ')}</span>
              {g.due_date && <span>Prazo: {g.due_date}</span>}
            </div>

            {g.key_results.length > 0 && (
              <div className="space-y-2 pt-2 border-t border-slate-800/80">
                {g.key_results.map((kr) => (
                  <div
                    key={kr.id}
                    className="flex items-center justify-between bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs"
                  >
                    <span className="text-slate-200">{kr.title}</span>
                    <div className="flex items-center gap-3">
                      <span className="text-slate-400">
                        {kr.current_value} / {kr.target_value} ({kr.progress_percent}%)
                      </span>
                      <button
                        type="button"
                        onClick={() => {
                          setCheckinKr(kr);
                          setCheckinVal(String(kr.current_value));
                        }}
                        className="inline-flex items-center gap-1 text-indigo-400 hover:text-indigo-300 cursor-pointer"
                      >
                        <TrendingUp className="w-3.5 h-3.5" />
                        Check-in
                      </button>
                    </div>
                  </div>
                ))}
              </div>
            )}
          </div>
        ))}
      </div>

      {/* Modal Ciclo */}
      {cycleModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
          <form onSubmit={handleCreateCycle} className="w-full max-w-sm bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-3">
            <div className="flex justify-between items-center">
              <h4 className="text-sm font-semibold text-slate-100">Novo Ciclo Flexível</h4>
              <button type="button" onClick={() => setCycleModal(false)} className="text-slate-400 cursor-pointer">
                <X className="w-4 h-4" />
              </button>
            </div>
            <input
              type="text"
              required
              placeholder="Ex: Ciclo Estratégico 2027"
              value={cycleTitle}
              onChange={(e) => setCycleTitle(e.target.value)}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <button type="submit" className="w-full bg-indigo-600 hover:bg-indigo-500 text-white text-xs py-2 rounded-lg cursor-pointer">
              Criar Ciclo
            </button>
          </form>
        </div>
      )}

      {/* Modal Nova Meta */}
      {goalModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
          <form onSubmit={handleCreateGoal} className="w-full max-w-md bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-3">
            <div className="flex justify-between items-center">
              <h4 className="text-sm font-semibold text-slate-100">Nova Meta / OKR</h4>
              <button type="button" onClick={() => setGoalModal(false)} className="text-slate-400 cursor-pointer">
                <X className="w-4 h-4" />
              </button>
            </div>
            <select
              value={goalForm.scope_level}
              onChange={(e) => setGoalForm({ ...goalForm, scope_level: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            >
              <option value="holding">Holding Osafi</option>
              <option value="empresa">Empresa</option>
              <option value="setor">Setor</option>
              <option value="individual">Individual</option>
            </select>
            <select
              required
              value={goalForm.owner_employee_id}
              onChange={(e) => setGoalForm({ ...goalForm, owner_employee_id: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            >
              <option value="">Responsável...</option>
              {employees.map((e) => (
                <option key={e.id} value={e.id}>
                  {e.full_name}
                </option>
              ))}
            </select>
            <input
              type="text"
              required
              placeholder="Título da Meta"
              value={goalForm.title}
              onChange={(e) => setGoalForm({ ...goalForm, title: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <input
              type="text"
              placeholder="Resultado-Chave principal (opcional)"
              value={goalForm.kr_title}
              onChange={(e) => setGoalForm({ ...goalForm, kr_title: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <button type="submit" className="w-full bg-indigo-600 hover:bg-indigo-500 text-white text-xs py-2 rounded-lg cursor-pointer">
              Salvar Meta
            </button>
          </form>
        </div>
      )}

      {/* Modal Check-in */}
      {checkinKr && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
          <form onSubmit={handleCheckin} className="w-full max-w-sm bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-3">
            <div className="flex justify-between items-center">
              <h4 className="text-sm font-semibold text-slate-100">Check-in: {checkinKr.title}</h4>
              <button type="button" onClick={() => setCheckinKr(null)} className="text-slate-400 cursor-pointer">
                <X className="w-4 h-4" />
              </button>
            </div>
            <input
              type="number"
              step="0.01"
              required
              value={checkinVal}
              onChange={(e) => setCheckinVal(e.target.value)}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <select
              value={checkinHealth}
              onChange={(e) => setCheckinHealth(e.target.value)}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            >
              <option value="no_prazo">No Prazo</option>
              <option value="em_atencao">Em Atenção</option>
              <option value="critico">Crítico</option>
              <option value="concluido">Concluído</option>
            </select>
            <input
              type="text"
              required
              placeholder="Comentário de evidência"
              value={checkinComment}
              onChange={(e) => setCheckinComment(e.target.value)}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <button type="submit" className="w-full bg-emerald-600 hover:bg-emerald-500 text-white text-xs py-2 rounded-lg cursor-pointer">
              Registrar Check-in
            </button>
          </form>
        </div>
      )}
    </div>
  );
}
