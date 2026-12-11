import React, { useEffect, useState } from 'react';
import { FileCheck2, Plus, Wrench, X } from 'lucide-react';
import { useCompany } from '../../contexts/CompanyContext';
import { api } from '../../services/api';

interface LocationItem {
  id: string;
  name: string;
  city: string | null;
}

interface HardAsset {
  id: string;
  asset_code: string;
  discipline: string;
  equipment_type: string;
  floor_zone: string | null;
  next_maintenance_date: string | null;
  status: string;
  location_name: string;
}

interface ComplianceDoc {
  id: string;
  doc_category: string;
  title: string;
  valid_until: string;
  status: string;
  location_name: string;
}

export function HardFacilitiesPage() {
  const { selectedCompanyId } = useCompany();
  const [locations, setLocations] = useState<LocationItem[]>([]);
  const [selectedLocId, setSelectedLocId] = useState('');
  const [summary, setSummary] = useState({
    operational_assets: 0,
    preventive_due_30d: 0,
    compliance_alerts: 0,
    open_facility_tickets: 0,
  });
  const [assets, setAssets] = useState<HardAsset[]>([]);
  const [compliance, setCompliance] = useState<ComplianceDoc[]>([]);
  const [subTab, setSubTab] = useState<'ativos' | 'laudos'>('ativos');
  const [discipline, setDiscipline] = useState('');

  const [maintAsset, setMaintAsset] = useState<HardAsset | null>(null);
  const [maintForm, setMaintForm] = useState({
    maintenance_type: 'preventiva',
    performed_date: new Date().toISOString().slice(0, 10),
    next_due_date: '',
    vendor_name: '',
    cost: '0',
    notes: '',
  });

  async function loadAll() {
    const [locRes, sumRes, astRes, compRes] = await Promise.all([
      api.get<{ ok: boolean; data: LocationItem[] }>('/facilities/locations', {
        params: selectedCompanyId ? { company_id: selectedCompanyId } : undefined,
      }),
      api.get<{ ok: boolean; data: typeof summary }>('/facilities/hard/summary', {
        params: selectedLocId ? { location_id: selectedLocId } : undefined,
      }),
      api.get<{ ok: boolean; data: HardAsset[] }>('/facilities/hard/assets', {
        params: {
          ...(selectedLocId ? { location_id: selectedLocId } : {}),
          ...(discipline ? { discipline } : {}),
        },
      }),
      api.get<{ ok: boolean; data: ComplianceDoc[] }>('/facilities/compliance', {
        params: selectedLocId ? { location_id: selectedLocId } : undefined,
      }),
    ]);

    if (locRes.data.ok) setLocations(locRes.data.data || []);
    if (sumRes.data.ok) setSummary(sumRes.data.data);
    if (astRes.data.ok) setAssets(astRes.data.data || []);
    if (compRes.data.ok) setCompliance(compRes.data.data || []);
  }

  useEffect(() => {
    loadAll();
  }, [selectedCompanyId, selectedLocId, discipline]);

  async function submitMaint(e: React.FormEvent) {
    e.preventDefault();
    if (!maintAsset) return;
    await api.post(`/facilities/hard/assets/${maintAsset.id}/maintenance`, {
      ...maintForm,
      cost: Number(maintForm.cost || 0),
    });
    setMaintAsset(null);
    loadAll();
  }

  return (
    <div className="space-y-5">
      {/* Seletor de Unidade + KPIs */}
      <div className="flex flex-wrap items-center justify-between gap-3 bg-slate-900 border border-slate-800 rounded-xl p-3">
        <select
          value={selectedLocId}
          onChange={(e) => setSelectedLocId(e.target.value)}
          className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
        >
          <option value="">Todas as Unidades Físicas</option>
          {locations.map((l) => (
            <option key={l.id} value={l.id}>
              {l.name} {l.city ? `(${l.city})` : ''}
            </option>
          ))}
        </select>

        <div className="flex gap-2">
          <button
            type="button"
            onClick={() => setSubTab('ativos')}
            className={`px-3 py-1.5 rounded-lg text-xs font-medium cursor-pointer ${
              subTab === 'ativos' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
            }`}
          >
            Hard Facilities
          </button>
          <button
            type="button"
            onClick={() => setSubTab('laudos')}
            className={`px-3 py-1.5 rounded-lg text-xs font-medium cursor-pointer ${
              subTab === 'laudos' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
            }`}
          >
            Laudos & Certificações
          </button>
        </div>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <p className="text-xs text-slate-400">Ativos Operacionais</p>
          <p className="text-2xl font-bold text-emerald-400 mt-1">{summary.operational_assets}</p>
        </div>
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <p className="text-xs text-slate-400">Preventivas (30d)</p>
          <p className="text-2xl font-bold text-amber-400 mt-1">{summary.preventive_due_30d}</p>
        </div>
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <p className="text-xs text-slate-400">Laudos/AVCB/PMOC em Alerta</p>
          <p className="text-2xl font-bold text-rose-400 mt-1">{summary.compliance_alerts}</p>
        </div>
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <p className="text-xs text-slate-400">Chamados Prediais Abertos</p>
          <p className="text-2xl font-bold text-indigo-400 mt-1">{summary.open_facility_tickets}</p>
        </div>
      </div>

      {subTab === 'ativos' ? (
        <div className="space-y-3">
          <div className="flex flex-wrap gap-2">
            {[
              { id: '', label: 'Todas Disciplinas' },
              { id: 'climatizacao_hvac', label: 'Climatização / PMOC' },
              { id: 'eletrica_iluminacao', label: 'Elétrica & Geradores' },
              { id: 'hidraulica', label: 'Hidráulica' },
              { id: 'seguranca_incendio', label: 'Incêndio / Extintores' },
              { id: 'civil_mobiliario', label: 'Civil & Mobiliário' },
            ].map((d) => (
              <button
                key={d.id}
                type="button"
                onClick={() => setDiscipline(d.id)}
                className={`text-xs px-3 py-1.5 rounded-lg border cursor-pointer ${
                  discipline === d.id
                    ? 'bg-indigo-600 border-indigo-500 text-white'
                    : 'bg-slate-900 border-slate-800 text-slate-300'
                }`}
              >
                {d.label}
              </button>
            ))}
          </div>

          <div className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
            <table className="w-full text-left text-sm">
              <thead>
                <tr className="border-b border-slate-800 text-xs text-slate-400 bg-slate-950/40">
                  <th className="py-3 px-4">Tag</th>
                  <th className="py-3 px-3">Equipamento</th>
                  <th className="py-3 px-3">Unidade / Zona</th>
                  <th className="py-3 px-3">Próx. Preventiva</th>
                  <th className="py-3 px-4 text-right">Ações</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-800/70">
                {assets.map((a) => (
                  <tr key={a.id} className="hover:bg-slate-800/30">
                    <td className="py-3 px-4 font-mono text-xs text-indigo-300">{a.asset_code}</td>
                    <td className="py-3 px-3 font-medium text-slate-100">{a.equipment_type}</td>
                    <td className="py-3 px-3 text-xs text-slate-300">
                      {a.location_name} {a.floor_zone ? `· ${a.floor_zone}` : ''}
                    </td>
                    <td className="py-3 px-3 text-xs text-slate-300">
                      {a.next_maintenance_date || '—'}
                    </td>
                    <td className="py-3 px-4 text-right">
                      <button
                        type="button"
                        onClick={() => setMaintAsset(a)}
                        className="inline-flex items-center gap-1 text-xs bg-slate-800 hover:bg-slate-700 text-indigo-300 px-2.5 py-1 rounded cursor-pointer"
                      >
                        <Wrench className="w-3.5 h-3.5" />
                        Registrar Preventiva
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      ) : (
        <div className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
          <table className="w-full text-left text-sm">
            <thead>
              <tr className="border-b border-slate-800 text-xs text-slate-400 bg-slate-950/40">
                <th className="py-3 px-4">Laudo / Certificação</th>
                <th className="py-3 px-3">Unidade</th>
                <th className="py-3 px-3">Validade</th>
                <th className="py-3 px-4">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-800/70">
              {compliance.map((c) => (
                <tr key={c.id} className="hover:bg-slate-800/30">
                  <td className="py-3 px-4 font-medium text-slate-100 flex items-center gap-2">
                    <FileCheck2 className="w-4 h-4 text-indigo-400" />
                    {c.title}
                  </td>
                  <td className="py-3 px-3 text-xs text-slate-300">{c.location_name}</td>
                  <td className="py-3 px-3 text-xs text-slate-300">{c.valid_until}</td>
                  <td className="py-3 px-4 text-xs capitalize text-slate-200">{c.status}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {/* Modal Manutenção */}
      {maintAsset && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
          <form onSubmit={submitMaint} className="w-full max-w-md bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-3">
            <div className="flex justify-between items-center">
              <h4 className="text-sm font-semibold text-slate-100">
                Registrar Manutenção ({maintAsset.asset_code})
              </h4>
              <button type="button" onClick={() => setMaintAsset(null)} className="text-slate-400 cursor-pointer">
                <X className="w-4 h-4" />
              </button>
            </div>
            <select
              value={maintForm.maintenance_type}
              onChange={(e) => setMaintForm({ ...maintForm, maintenance_type: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            >
              <option value="preventiva">Preventiva</option>
              <option value="corretiva">Corretiva</option>
              <option value="inspecao_pmoc">Inspeção PMOC</option>
              <option value="recarga_teste">Recarga / Teste</option>
            </select>
            <input
              type="date"
              required
              value={maintForm.performed_date}
              onChange={(e) => setMaintForm({ ...maintForm, performed_date: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <input
              type="number"
              step="0.01"
              placeholder="Custo (R$)"
              value={maintForm.cost}
              onChange={(e) => setMaintForm({ ...maintForm, cost: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <button type="submit" className="w-full inline-flex items-center justify-center gap-1 bg-indigo-600 hover:bg-indigo-500 text-white text-xs py-2 rounded-lg cursor-pointer">
              <Plus className="w-3.5 h-3.5" />
              Salvar Registro
            </button>
          </form>
        </div>
      )}
    </div>
  );
}
