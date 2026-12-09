import React, { useEffect, useMemo, useState } from 'react';
import {
  AlertTriangle,
  ArrowRightLeft,
  CheckCircle2,
  FileText,
  HardDrive,
  Plus,
  Printer,
  Search,
  X,
} from 'lucide-react';
import { useCompany } from '../../contexts/CompanyContext';
import { api } from '../../services/api';

interface AssetItem {
  id: string;
  company_id: string;
  company_name: string;
  department_id: string | null;
  department_name: string | null;
  assigned_employee_id: string | null;
  employee_name: string | null;
  asset_tag: string;
  category: string;
  manufacturer: string;
  model: string;
  serial_number: string;
  acquisition_value: string | number;
  warranty_until: string | null;
  status: string;
  location: string | null;
  specs_json: string | null;
}

interface AssetSummary {
  by_status: { status: string; total: number }[];
  by_category: { category: string; total: number }[];
  warranty_expiring_60d: number;
}

interface MovementItem {
  id: string;
  movement_type: string;
  from_employee_name: string | null;
  to_employee_name: string | null;
  from_location: string | null;
  to_location: string | null;
  term_signed: number;
  term_signed_at: string | null;
  performed_by_name: string | null;
  notes: string | null;
  created_at: string;
}

interface LookupOption {
  id: string;
  name?: string;
  full_name?: string;
}

export function InventoryPage() {
  const { companies, selectedCompanyId } = useCompany();
  const [assets, setAssets] = useState<AssetItem[]>([]);
  const [summary, setSummary] = useState<AssetSummary>({
    by_status: [],
    by_category: [],
    warranty_expiring_60d: 0,
  });
  const [departments, setDepartments] = useState<LookupOption[]>([]);
  const [employees, setEmployees] = useState<LookupOption[]>([]);

  const [q, setQ] = useState('');
  const [filterDept, setFilterDept] = useState('');
  const [filterCat, setFilterCat] = useState('');
  const [filterStatus, setFilterStatus] = useState('');

  const [createOpen, setCreateOpen] = useState(false);
  const [createForm, setCreateForm] = useState({
    company_id: '',
    asset_tag: '',
    category: 'notebook',
    manufacturer: '',
    model: '',
    serial_number: '',
    department_id: '',
    assigned_employee_id: '',
    acquisition_value: '',
    warranty_until: '',
    location: '',
  });

  const [drawerAsset, setDrawerAsset] = useState<AssetItem | null>(null);
  const [history, setHistory] = useState<MovementItem[]>([]);
  const [moveForm, setMoveForm] = useState({
    movement_type: 'entrega',
    to_employee_id: '',
    to_location: '',
    notes: '',
  });
  const [termText, setTermText] = useState<string | null>(null);

  async function loadLookups() {
    const res = await api.get<{
      ok: boolean;
      data: { departments: LookupOption[]; employees: LookupOption[] };
    }>('/planning/lookups');
    if (res.data.ok) {
      setDepartments(res.data.data.departments || []);
      setEmployees(res.data.data.employees || []);
    }
  }

  async function loadData() {
    const params: Record<string, string> = {};
    if (selectedCompanyId) params.company_id = selectedCompanyId;
    if (filterDept) params.department_id = filterDept;
    if (filterCat) params.category = filterCat;
    if (filterStatus) params.status = filterStatus;
    if (q.trim()) params.q = q.trim();

    const [listRes, sumRes] = await Promise.all([
      api.get<{ ok: boolean; data: AssetItem[] }>('/it/assets', { params }),
      api.get<{ ok: boolean; data: AssetSummary }>('/it/assets/summary', {
        params: selectedCompanyId ? { company_id: selectedCompanyId } : undefined,
      }),
    ]);

    if (listRes.data.ok) setAssets(listRes.data.data || []);
    if (sumRes.data.ok) setSummary(sumRes.data.data);
  }

  useEffect(() => {
    loadLookups();
  }, []);

  useEffect(() => {
    loadData();
  }, [selectedCompanyId, filterDept, filterCat, filterStatus, q]);

  const kpis = useMemo(() => {
    const map: Record<string, number> = {};
    let total = 0;
    for (const s of summary.by_status) {
      map[s.status] = Number(s.total || 0);
      total += Number(s.total || 0);
    }
    return {
      total,
      emUso: map.em_uso || 0,
      disponivel: map.disponivel || 0,
      warranty60d: summary.warranty_expiring_60d || 0,
    };
  }, [summary]);

  async function handleCreate(e: React.FormEvent) {
    e.preventDefault();
    await api.post('/it/assets', {
      ...createForm,
      company_id: createForm.company_id || selectedCompanyId || companies[0]?.id || '',
      acquisition_value: Number(createForm.acquisition_value || 0),
    });
    setCreateOpen(false);
    setCreateForm({
      company_id: '',
      asset_tag: '',
      category: 'notebook',
      manufacturer: '',
      model: '',
      serial_number: '',
      department_id: '',
      assigned_employee_id: '',
      acquisition_value: '',
      warranty_until: '',
      location: '',
    });
    loadData();
  }

  async function openAssetDrawer(asset: AssetItem) {
    setDrawerAsset(asset);
    setTermText(null);
    const res = await api.get<{ ok: boolean; data: MovementItem[] }>(`/it/assets/${asset.id}/history`);
    if (res.data.ok) setHistory(res.data.data || []);
  }

  async function handleMove(e: React.FormEvent) {
    e.preventDefault();
    if (!drawerAsset) return;
    await api.post(`/it/assets/${drawerAsset.id}/move`, moveForm);
    await loadData();
    await openAssetDrawer(drawerAsset);
    setMoveForm({ movement_type: 'entrega', to_employee_id: '', to_location: '', notes: '' });
  }

  async function handleGenerateTerm() {
    if (!drawerAsset) return;
    const res = await api.post<{ ok: boolean; data: { term_text: string } }>(
      `/it/assets/${drawerAsset.id}/generate-term`
    );
    if (res.data.ok) {
      setTermText(res.data.data.term_text);
      await openAssetDrawer(drawerAsset);
    }
  }

  async function handleConfirmSignature(movementId: string) {
    await api.patch(`/it/assets/movements/${movementId}/confirm-signature`);
    if (drawerAsset) await openAssetDrawer(drawerAsset);
  }

  return (
    <div className="space-y-5">
      {/* KPIs */}
      <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <p className="text-xs text-slate-400">Total de Ativos</p>
          <p className="text-2xl font-bold text-slate-100 mt-1">{kpis.total}</p>
        </div>
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <p className="text-xs text-slate-400">Em Uso</p>
          <p className="text-2xl font-bold text-indigo-400 mt-1">{kpis.emUso}</p>
        </div>
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <p className="text-xs text-slate-400">Disponíveis em Estoque</p>
          <p className="text-2xl font-bold text-emerald-400 mt-1">{kpis.disponivel}</p>
        </div>
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <p className="text-xs text-slate-400">Garantias Vencendo (60d)</p>
          <p className="text-2xl font-bold text-amber-400 mt-1">{kpis.warranty60d}</p>
        </div>
      </div>

      {/* Filtros e Ações */}
      <div className="bg-slate-900 border border-slate-800 rounded-xl p-4 flex flex-wrap items-center justify-between gap-3">
        <div className="flex flex-wrap items-center gap-2.5 flex-1">
          <div className="relative min-w-[200px] flex-1 max-w-xs">
            <Search className="w-4 h-4 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2" />
            <input
              type="text"
              value={q}
              onChange={(e) => setQ(e.target.value)}
              placeholder="Patrimônio, série ou colaborador..."
              className="w-full bg-slate-950 border border-slate-800 rounded-lg pl-9 pr-3 py-2 text-xs text-slate-100"
            />
          </div>
          <select
            value={filterDept}
            onChange={(e) => setFilterDept(e.target.value)}
            className="bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-2 text-xs text-slate-200"
          >
            <option value="">Todos os setores</option>
            {departments.map((d) => (
              <option key={d.id} value={d.id}>
                {d.name}
              </option>
            ))}
          </select>
          <select
            value={filterCat}
            onChange={(e) => setFilterCat(e.target.value)}
            className="bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-2 text-xs text-slate-200"
          >
            <option value="">Todas categorias</option>
            <option value="notebook">Notebook</option>
            <option value="desktop">Desktop</option>
            <option value="monitor">Monitor</option>
            <option value="periferico">Periférico</option>
            <option value="mobile">Mobile</option>
            <option value="rede">Rede</option>
            <option value="servidor">Servidor</option>
          </select>
          <select
            value={filterStatus}
            onChange={(e) => setFilterStatus(e.target.value)}
            className="bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-2 text-xs text-slate-200"
          >
            <option value="">Todos status</option>
            <option value="disponivel">Disponível</option>
            <option value="em_uso">Em Uso</option>
            <option value="manutencao">Manutenção</option>
            <option value="baixado">Baixado</option>
            <option value="extraviado">Extraviado</option>
          </select>
        </div>

        <button
          type="button"
          onClick={() => setCreateOpen(true)}
          className="inline-flex items-center gap-1.5 bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-medium px-3.5 py-2 rounded-lg cursor-pointer"
        >
          <Plus className="w-4 h-4" />
          Novo Equipamento
        </button>
      </div>

      {/* Tabela */}
      <div className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
        <table className="w-full text-left text-sm">
          <thead>
            <tr className="border-b border-slate-800 text-xs text-slate-400 bg-slate-950/40">
              <th className="py-3 px-4">Patrimônio</th>
              <th className="py-3 px-3">Equipamento</th>
              <th className="py-3 px-3">Empresa / Setor</th>
              <th className="py-3 px-3">Responsável</th>
              <th className="py-3 px-3">Garantia</th>
              <th className="py-3 px-4">Status</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-800/70">
            {assets.map((a) => (
              <tr
                key={a.id}
                onClick={() => openAssetDrawer(a)}
                className="hover:bg-slate-800/30 cursor-pointer"
              >
                <td className="py-3 px-4">
                  <span className="font-mono text-xs px-2 py-1 rounded bg-slate-800 text-indigo-300">
                    {a.asset_tag}
                  </span>
                </td>
                <td className="py-3 px-3">
                  <div className="flex items-center gap-2">
                    <HardDrive className="w-4 h-4 text-slate-400 shrink-0" />
                    <div>
                      <p className="font-medium text-slate-100">
                        {a.manufacturer} {a.model}
                      </p>
                      <p className="text-xs text-slate-400">SN: {a.serial_number}</p>
                    </div>
                  </div>
                </td>
                <td className="py-3 px-3 text-xs text-slate-300">
                  {a.company_name} · {a.department_name || '—'}
                </td>
                <td className="py-3 px-3 text-xs text-slate-200">
                  {a.employee_name || <span className="text-slate-500">Em estoque</span>}
                </td>
                <td className="py-3 px-3 text-xs text-slate-400">
                  {a.warranty_until ? (
                    <span className="inline-flex items-center gap-1">
                      {new Date(`${a.warranty_until}T00:00:00`) < new Date() && (
                        <AlertTriangle className="w-3.5 h-3.5 text-rose-400" />
                      )}
                      {a.warranty_until}
                    </span>
                  ) : (
                    '—'
                  )}
                </td>
                <td className="py-3 px-4 text-xs">
                  <span className="px-2 py-0.5 rounded-full bg-slate-800 text-slate-200 capitalize">
                    {a.status.replace('_', ' ')}
                  </span>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      {/* Modal Novo Equipamento */}
      {createOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
          <form
            onSubmit={handleCreate}
            className="w-full max-w-lg bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-3"
          >
            <div className="flex items-center justify-between">
              <h4 className="text-sm font-semibold text-slate-100">Novo Equipamento</h4>
              <button type="button" onClick={() => setCreateOpen(false)} className="text-slate-400">
                <X className="w-4 h-4" />
              </button>
            </div>
            <div className="grid grid-cols-2 gap-3">
              <select
                required
                value={createForm.company_id || selectedCompanyId}
                onChange={(e) => setCreateForm({ ...createForm, company_id: e.target.value })}
                className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
              >
                <option value="">Empresa...</option>
                {companies.map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.trade_name}
                  </option>
                ))}
              </select>
              <input
                type="text"
                required
                placeholder="Patrimônio (ex: TI-001)"
                value={createForm.asset_tag}
                onChange={(e) => setCreateForm({ ...createForm, asset_tag: e.target.value })}
                className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
              />
              <select
                value={createForm.category}
                onChange={(e) => setCreateForm({ ...createForm, category: e.target.value })}
                className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
              >
                <option value="notebook">Notebook</option>
                <option value="desktop">Desktop</option>
                <option value="monitor">Monitor</option>
                <option value="periferico">Periférico</option>
                <option value="mobile">Mobile</option>
                <option value="rede">Rede</option>
                <option value="servidor">Servidor</option>
              </select>
              <input
                type="text"
                required
                placeholder="Fabricante (ex: Dell)"
                value={createForm.manufacturer}
                onChange={(e) => setCreateForm({ ...createForm, manufacturer: e.target.value })}
                className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
              />
              <input
                type="text"
                required
                placeholder="Modelo (ex: Latitude 5440)"
                value={createForm.model}
                onChange={(e) => setCreateForm({ ...createForm, model: e.target.value })}
                className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
              />
              <input
                type="text"
                required
                placeholder="Número de Série"
                value={createForm.serial_number}
                onChange={(e) => setCreateForm({ ...createForm, serial_number: e.target.value })}
                className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
              />
              <select
                value={createForm.assigned_employee_id}
                onChange={(e) =>
                  setCreateForm({ ...createForm, assigned_employee_id: e.target.value })
                }
                className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
              >
                <option value="">Em estoque (sem responsável)</option>
                {employees.map((emp) => (
                  <option key={emp.id} value={emp.id}>
                    {emp.full_name}
                  </option>
                ))}
              </select>
              <input
                type="date"
                value={createForm.warranty_until}
                onChange={(e) => setCreateForm({ ...createForm, warranty_until: e.target.value })}
                className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
              />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <button
                type="button"
                onClick={() => setCreateOpen(false)}
                className="px-3 py-1.5 text-xs text-slate-300 cursor-pointer"
              >
                Cancelar
              </button>
              <button
                type="submit"
                className="px-4 py-1.5 text-xs font-medium bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg cursor-pointer"
              >
                Salvar Equipamento
              </button>
            </div>
          </form>
        </div>
      )}

      {/* Drawer Lateral de Detalhes e Movimentação */}
      {drawerAsset && (
        <div className="fixed inset-0 z-50 flex justify-end bg-black/60">
          <div className="w-full max-w-lg bg-slate-900 border-l border-slate-800 h-full p-6 overflow-y-auto space-y-5">
            <div className="flex items-start justify-between">
              <div>
                <span className="text-xs font-mono text-indigo-400">{drawerAsset.asset_tag}</span>
                <h3 className="text-lg font-semibold text-slate-100">
                  {drawerAsset.manufacturer} {drawerAsset.model}
                </h3>
                <p className="text-xs text-slate-400">SN: {drawerAsset.serial_number}</p>
              </div>
              <button
                type="button"
                onClick={() => setDrawerAsset(null)}
                className="text-slate-400 hover:text-white cursor-pointer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            {/* Movimentar Ativo */}
            <form
              onSubmit={handleMove}
              className="bg-slate-950 border border-slate-800 rounded-xl p-4 space-y-3"
            >
              <div className="flex items-center gap-2 text-xs font-semibold text-slate-200">
                <ArrowRightLeft className="w-4 h-4 text-indigo-400" />
                Movimentar Ativo
              </div>
              <div className="grid grid-cols-2 gap-2.5">
                <select
                  value={moveForm.movement_type}
                  onChange={(e) => setMoveForm({ ...moveForm, movement_type: e.target.value })}
                  className="bg-slate-900 border border-slate-800 rounded-lg px-2.5 py-1.5 text-xs text-slate-100"
                >
                  <option value="entrega">Entrega</option>
                  <option value="devolucao">Devolução</option>
                  <option value="transferencia">Transferência</option>
                  <option value="manutencao">Manutenção</option>
                  <option value="baixa">Baixa</option>
                </select>
                <select
                  value={moveForm.to_employee_id}
                  onChange={(e) => setMoveForm({ ...moveForm, to_employee_id: e.target.value })}
                  className="bg-slate-900 border border-slate-800 rounded-lg px-2.5 py-1.5 text-xs text-slate-100"
                >
                  <option value="">Colaborador destino...</option>
                  {employees.map((emp) => (
                    <option key={emp.id} value={emp.id}>
                      {emp.full_name}
                    </option>
                  ))}
                </select>
              </div>
              <input
                type="text"
                placeholder="Observações / Localização"
                value={moveForm.notes}
                onChange={(e) => setMoveForm({ ...moveForm, notes: e.target.value })}
                className="w-full bg-slate-900 border border-slate-800 rounded-lg px-2.5 py-1.5 text-xs text-slate-100"
              />
              <div className="flex items-center justify-between pt-1">
                <button
                  type="button"
                  onClick={handleGenerateTerm}
                  className="inline-flex items-center gap-1.5 text-xs text-indigo-400 hover:text-indigo-300 cursor-pointer"
                >
                  <FileText className="w-3.5 h-3.5" />
                  Gerar Termo de Responsabilidade
                </button>
                <button
                  type="submit"
                  className="px-3 py-1.5 text-xs font-medium bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg cursor-pointer"
                >
                  Registrar
                </button>
              </div>
            </form>

            {/* Visualização do Termo */}
            {termText && (
              <div className="bg-slate-950 border border-indigo-500/40 rounded-xl p-4 space-y-2">
                <div className="flex items-center justify-between">
                  <span className="text-xs font-semibold text-indigo-300">
                    Termo Gerado (Salvo no Docs)
                  </span>
                  <button
                    type="button"
                    onClick={() => window.print()}
                    className="inline-flex items-center gap-1 text-xs text-slate-300 hover:text-white cursor-pointer"
                  >
                    <Printer className="w-3.5 h-3.5" />
                    Imprimir / PDF
                  </button>
                </div>
                <pre className="text-xs text-slate-300 whitespace-pre-wrap font-sans">
                  {termText}
                </pre>
              </div>
            )}

            {/* Histórico */}
            <div className="space-y-2">
              <h4 className="text-xs font-semibold uppercase text-slate-400">
                Linha do Tempo de Movimentações
              </h4>
              {history.map((m) => (
                <div
                  key={m.id}
                  className="bg-slate-950 border border-slate-800 rounded-lg p-3 text-xs space-y-1"
                >
                  <div className="flex items-center justify-between">
                    <span className="font-semibold text-slate-200 uppercase">
                      {m.movement_type}
                    </span>
                    <span className="text-slate-400">{m.created_at}</span>
                  </div>
                  <p className="text-slate-300">
                    {m.from_employee_name || 'Estoque'} → {m.to_employee_name || 'Estoque'}
                  </p>
                  <div className="flex items-center justify-between pt-1">
                    <span className="text-slate-500">Por: {m.performed_by_name || 'Sistema'}</span>
                    {m.term_signed ? (
                      <span className="inline-flex items-center gap-1 text-emerald-400">
                        <CheckCircle2 className="w-3.5 h-3.5" />
                        Assinado
                      </span>
                    ) : (
                      <button
                        type="button"
                        onClick={() => handleConfirmSignature(m.id)}
                        className="text-amber-400 hover:text-amber-300 cursor-pointer"
                      >
                        Confirmar Assinatura
                      </button>
                    )}
                  </div>
                </div>
              ))}
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
