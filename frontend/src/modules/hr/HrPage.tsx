import React, { useEffect, useState } from 'react';
import { Building2, CalendarCheck, Check, Mail, Megaphone, Plus, Sparkles, Trash2, Users, X } from 'lucide-react';
import { api } from '../../services/api';
import { AnnouncementsTab } from './engagement/AnnouncementsTab';
import { FeedbackTab } from './engagement/FeedbackTab';
import { GoalsTab } from './engagement/GoalsTab';
import { HrAutomationsTab } from './engagement/HrAutomationsTab';
import { HrCommsSettingsTab } from './engagement/HrCommsSettingsTab';
import { HrEngagementAnalyticsTab } from './engagement/HrEngagementAnalyticsTab';

interface Department {
  id: string;
  name: string;
  cost_center_code: string;
  budget_limit: string | number;
}

interface Employee {
  id: string;
  department_id: string | null;
  department_name?: string | null;
  full_name: string;
  role_title: string;
  email: string;
  hire_date: string | null;
  status: 'ativo' | 'ferias' | 'afastado' | 'desligado';
}

interface WorkloadItem {
  employee_id: string;
  open_tasks: number;
  overdue_tasks: number;
}

interface LeaveItem {
  id: string;
  employee_id: string;
  employee_name: string;
  leave_type: 'ferias' | 'licenca_medica' | 'folga' | 'treinamento';
  start_date: string;
  end_date: string;
  status: 'solicitado' | 'aprovado' | 'recusado';
  notes: string | null;
}

export function HrPage() {
  const [tab, setTab] = useState<'colaboradores' | 'departamentos' | 'ferias' | 'comunicados' | 'feedbacks' | 'metas' | 'indicadores' | 'smtp-layouts' | 'automacoes'>('colaboradores');
  const [departments, setDepartments] = useState<Department[]>([]);
  const [employees, setEmployees] = useState<Employee[]>([]);
  const [workloadMap, setWorkloadMap] = useState<Record<string, WorkloadItem>>({});
  const [leaves, setLeaves] = useState<LeaveItem[]>([]);

  // Formulários rápidos
  const [empForm, setEmpForm] = useState({ full_name: '', role_title: '', email: '', department_id: '' });
  const [deptForm, setDeptForm] = useState({ name: '', cost_center_code: '', budget_limit: '' });
  const [leaveForm, setLeaveForm] = useState({
    employee_id: '',
    leave_type: 'ferias',
    start_date: '',
    end_date: '',
  });

  async function loadAll() {
    const [depRes, empRes, wlRes, lvRes] = await Promise.all([
      api.get<{ ok: boolean; data: Department[] }>('/hr/departments'),
      api.get<{ ok: boolean; data: Employee[] }>('/hr/employees'),
      api.get<{ ok: boolean; data: WorkloadItem[] }>('/hr/workload'),
      api.get<{ ok: boolean; data: LeaveItem[] }>('/hr/leaves'),
    ]);
    setDepartments(depRes.data.data || []);
    setEmployees(empRes.data.data || []);
    const map: Record<string, WorkloadItem> = {};
    for (const w of wlRes.data.data || []) {
      map[w.employee_id] = w;
    }
    setWorkloadMap(map);
    setLeaves(lvRes.data.data || []);
  }

  useEffect(() => {
    loadAll();
  }, []);

  async function handleCreateEmployee(e: React.FormEvent) {
    e.preventDefault();
    await api.post('/hr/employees', empForm);
    setEmpForm({ full_name: '', role_title: '', email: '', department_id: '' });
    loadAll();
  }

  async function handleDeleteEmployee(id: string) {
    await api.delete(`/hr/employees/${id}`);
    loadAll();
  }

  async function handleCreateDepartment(e: React.FormEvent) {
    e.preventDefault();
    await api.post('/hr/departments', {
      ...deptForm,
      budget_limit: Number(deptForm.budget_limit || 0),
    });
    setDeptForm({ name: '', cost_center_code: '', budget_limit: '' });
    loadAll();
  }

  async function handleDeleteDepartment(id: string) {
    await api.delete(`/hr/departments/${id}`);
    loadAll();
  }

  async function handleCreateLeave(e: React.FormEvent) {
    e.preventDefault();
    await api.post('/hr/leaves', leaveForm);
    setLeaveForm({ employee_id: '', leave_type: 'ferias', start_date: '', end_date: '' });
    loadAll();
  }

  async function handleLeaveStatus(id: string, status: 'aprovado' | 'recusado') {
    await api.patch(`/hr/leaves/${id}`, { status });
    loadAll();
  }

  return (
    <div className="space-y-5">
      {/* Abas */}
      <div className="flex flex-wrap gap-2 bg-slate-900 border border-slate-800 rounded-xl p-2">
        <button
          type="button"
          onClick={() => setTab('colaboradores')}
          className={`inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            tab === 'colaboradores' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          <Users className="w-4 h-4" />
          Diretório de Colaboradores
        </button>
        <button
          type="button"
          onClick={() => setTab('departamentos')}
          className={`inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            tab === 'departamentos' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          <Building2 className="w-4 h-4" />
          Departamentos & Centros de Custo
        </button>
        <button
          type="button"
          onClick={() => setTab('ferias')}
          className={`inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            tab === 'ferias' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          <CalendarCheck className="w-4 h-4" />
          Férias & Ausências
        </button>
        <button
          type="button"
          onClick={() => setTab('comunicados')}
          className={`inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            tab === 'comunicados' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          <Megaphone className="w-4 h-4" />
          Mural & Comunicados
        </button>
        <button
          type="button"
          onClick={() => setTab('feedbacks')}
          className={`inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            tab === 'feedbacks' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          <Users className="w-4 h-4" />
          Feedbacks
        </button>
        <button
          type="button"
          onClick={() => setTab('metas')}
          className={`inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            tab === 'metas' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          Metas & OKRs
        </button>
        <button
          type="button"
          onClick={() => setTab('indicadores')}
          className={`inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            tab === 'indicadores' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          Indicadores RH
        </button>
        <button
          type="button"
          onClick={() => setTab('smtp-layouts')}
          className={`inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            tab === 'smtp-layouts' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          <Mail className="w-4 h-4" />
          Estúdio SMTP & Layouts
        </button>
        <button
          type="button"
          onClick={() => setTab('automacoes')}
          className={`inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            tab === 'automacoes' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          <Sparkles className="w-4 h-4" />
          Rotinas Automatizadas
        </button>
      </div>

      {/* Aba Colaboradores */}
      {tab === 'colaboradores' && (
        <div className="space-y-4">
          <form
            onSubmit={handleCreateEmployee}
            className="bg-slate-900 border border-slate-800 rounded-xl p-4 grid grid-cols-1 md:grid-cols-5 gap-3"
          >
            <input
              type="text"
              required
              placeholder="Nome completo"
              value={empForm.full_name}
              onChange={(e) => setEmpForm({ ...empForm, full_name: e.target.value })}
              className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <input
              type="text"
              required
              placeholder="Cargo"
              value={empForm.role_title}
              onChange={(e) => setEmpForm({ ...empForm, role_title: e.target.value })}
              className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <input
              type="email"
              required
              placeholder="E-mail"
              value={empForm.email}
              onChange={(e) => setEmpForm({ ...empForm, email: e.target.value })}
              className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <select
              value={empForm.department_id}
              onChange={(e) => setEmpForm({ ...empForm, department_id: e.target.value })}
              className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            >
              <option value="">Departamento...</option>
              {departments.map((d) => (
                <option key={d.id} value={d.id}>
                  {d.name}
                </option>
              ))}
            </select>
            <button
              type="submit"
              className="inline-flex items-center justify-center gap-1.5 bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-medium rounded-lg px-3 py-2 cursor-pointer"
            >
              <Plus className="w-3.5 h-3.5" />
              Adicionar
            </button>
          </form>

          <div className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
            <table className="w-full text-left text-sm">
              <thead>
                <tr className="border-b border-slate-800 text-xs text-slate-400 bg-slate-950/40">
                  <th className="py-3 px-4">Colaborador</th>
                  <th className="py-3 px-3">Cargo</th>
                  <th className="py-3 px-3">Departamento</th>
                  <th className="py-3 px-3">Carga de Tarefas</th>
                  <th className="py-3 px-3">Status</th>
                  <th className="py-3 px-4 text-right">Ações</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-800/70">
                {employees.map((emp) => {
                  const wl = workloadMap[emp.id];
                  return (
                    <tr key={emp.id} className="hover:bg-slate-800/30">
                      <td className="py-3 px-4">
                        <p className="font-medium text-slate-100">{emp.full_name}</p>
                        <p className="text-xs text-slate-400">{emp.email}</p>
                      </td>
                      <td className="py-3 px-3 text-xs text-slate-300">{emp.role_title}</td>
                      <td className="py-3 px-3 text-xs text-slate-300">
                        {emp.department_name || '—'}
                      </td>
                      <td className="py-3 px-3 text-xs">
                        <span className="px-2 py-0.5 rounded bg-slate-800 text-slate-200 mr-1.5">
                          {wl?.open_tasks ?? 0} abertas
                        </span>
                        {(wl?.overdue_tasks ?? 0) > 0 && (
                          <span className="px-2 py-0.5 rounded bg-rose-500/20 text-rose-300">
                            {wl.overdue_tasks} atrasadas
                          </span>
                        )}
                      </td>
                      <td className="py-3 px-3 text-xs">
                        <span className="px-2 py-0.5 rounded-full bg-emerald-500/20 text-emerald-300 capitalize">
                          {emp.status}
                        </span>
                      </td>
                      <td className="py-3 px-4 text-right">
                        <button
                          type="button"
                          onClick={() => handleDeleteEmployee(emp.id)}
                          className="text-slate-400 hover:text-rose-400 cursor-pointer"
                          title="Excluir"
                        >
                          <Trash2 className="w-4 h-4" />
                        </button>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* Aba Departamentos */}
      {tab === 'departamentos' && (
        <div className="space-y-4">
          <form
            onSubmit={handleCreateDepartment}
            className="bg-slate-900 border border-slate-800 rounded-xl p-4 grid grid-cols-1 md:grid-cols-4 gap-3"
          >
            <input
              type="text"
              required
              placeholder="Nome do departamento"
              value={deptForm.name}
              onChange={(e) => setDeptForm({ ...deptForm, name: e.target.value })}
              className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <input
              type="text"
              required
              placeholder="Centro de Custo (ex: CC-TI-001)"
              value={deptForm.cost_center_code}
              onChange={(e) => setDeptForm({ ...deptForm, cost_center_code: e.target.value })}
              className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <input
              type="number"
              step="0.01"
              placeholder="Teto Orçamentário Mensal (R$)"
              value={deptForm.budget_limit}
              onChange={(e) => setDeptForm({ ...deptForm, budget_limit: e.target.value })}
              className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <button
              type="submit"
              className="inline-flex items-center justify-center gap-1.5 bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-medium rounded-lg px-3 py-2 cursor-pointer"
            >
              <Plus className="w-3.5 h-3.5" />
              Criar Departamento
            </button>
          </form>

          <div className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
            <table className="w-full text-left text-sm">
              <thead>
                <tr className="border-b border-slate-800 text-xs text-slate-400 bg-slate-950/40">
                  <th className="py-3 px-4">Departamento</th>
                  <th className="py-3 px-3">Centro de Custo</th>
                  <th className="py-3 px-3 text-right">Orçamento Mensal</th>
                  <th className="py-3 px-4 text-right">Ações</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-800/70">
                {departments.map((d) => (
                  <tr key={d.id} className="hover:bg-slate-800/30">
                    <td className="py-3 px-4 font-medium text-slate-100">{d.name}</td>
                    <td className="py-3 px-3 text-xs text-slate-300">{d.cost_center_code}</td>
                    <td className="py-3 px-3 text-xs text-right text-slate-200">
                      {Number(d.budget_limit || 0).toLocaleString('pt-BR', {
                        style: 'currency',
                        currency: 'BRL',
                      })}
                    </td>
                    <td className="py-3 px-4 text-right">
                      <button
                        type="button"
                        onClick={() => handleDeleteDepartment(d.id)}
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
      )}

      {/* Aba Férias & Ausências */}
      {tab === 'ferias' && (
        <div className="space-y-4">
          <form
            onSubmit={handleCreateLeave}
            className="bg-slate-900 border border-slate-800 rounded-xl p-4 grid grid-cols-1 md:grid-cols-5 gap-3"
          >
            <select
              required
              value={leaveForm.employee_id}
              onChange={(e) => setLeaveForm({ ...leaveForm, employee_id: e.target.value })}
              className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            >
              <option value="">Colaborador...</option>
              {employees.map((e) => (
                <option key={e.id} value={e.id}>
                  {e.full_name}
                </option>
              ))}
            </select>
            <select
              value={leaveForm.leave_type}
              onChange={(e) => setLeaveForm({ ...leaveForm, leave_type: e.target.value })}
              className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            >
              <option value="ferias">Férias</option>
              <option value="licenca_medica">Licença Médica</option>
              <option value="folga">Folga</option>
              <option value="treinamento">Treinamento</option>
            </select>
            <input
              type="date"
              required
              value={leaveForm.start_date}
              onChange={(e) => setLeaveForm({ ...leaveForm, start_date: e.target.value })}
              className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <input
              type="date"
              required
              value={leaveForm.end_date}
              onChange={(e) => setLeaveForm({ ...leaveForm, end_date: e.target.value })}
              className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <button
              type="submit"
              className="inline-flex items-center justify-center gap-1.5 bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-medium rounded-lg px-3 py-2 cursor-pointer"
            >
              <Plus className="w-3.5 h-3.5" />
              Solicitar
            </button>
          </form>

          <div className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
            <table className="w-full text-left text-sm">
              <thead>
                <tr className="border-b border-slate-800 text-xs text-slate-400 bg-slate-950/40">
                  <th className="py-3 px-4">Colaborador</th>
                  <th className="py-3 px-3">Tipo</th>
                  <th className="py-3 px-3">Período</th>
                  <th className="py-3 px-3">Status</th>
                  <th className="py-3 px-4 text-right">Aprovação</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-800/70">
                {leaves.map((lv) => (
                  <tr key={lv.id} className="hover:bg-slate-800/30">
                    <td className="py-3 px-4 font-medium text-slate-100">{lv.employee_name}</td>
                    <td className="py-3 px-3 text-xs text-slate-300 capitalize">{lv.leave_type}</td>
                    <td className="py-3 px-3 text-xs text-slate-300">
                      {lv.start_date} até {lv.end_date}
                    </td>
                    <td className="py-3 px-3 text-xs">
                      <span
                        className={`px-2 py-0.5 rounded-full capitalize ${
                          lv.status === 'aprovado'
                            ? 'bg-emerald-500/20 text-emerald-300'
                            : lv.status === 'recusado'
                            ? 'bg-rose-500/20 text-rose-300'
                            : 'bg-amber-500/20 text-amber-300'
                        }`}
                      >
                        {lv.status}
                      </span>
                    </td>
                    <td className="py-3 px-4 text-right space-x-2">
                      {lv.status === 'solicitado' && (
                        <>
                          <button
                            type="button"
                            onClick={() => handleLeaveStatus(lv.id, 'aprovado')}
                            className="p-1 rounded bg-emerald-600/20 text-emerald-300 hover:bg-emerald-600/40 cursor-pointer"
                            title="Aprovar"
                          >
                            <Check className="w-3.5 h-3.5" />
                          </button>
                          <button
                            type="button"
                            onClick={() => handleLeaveStatus(lv.id, 'recusado')}
                            className="p-1 rounded bg-rose-600/20 text-rose-300 hover:bg-rose-600/40 cursor-pointer"
                            title="Recusar"
                          >
                            <X className="w-3.5 h-3.5" />
                          </button>
                        </>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}
      {tab === 'comunicados' && <AnnouncementsTab />}
      {tab === 'feedbacks' && <FeedbackTab />}
      {tab === 'metas' && <GoalsTab />}
      {tab === 'indicadores' && <HrEngagementAnalyticsTab />}
      {tab === 'smtp-layouts' && <HrCommsSettingsTab />}
      {tab === 'automacoes' && <HrAutomationsTab />}
    </div>
  );
}
