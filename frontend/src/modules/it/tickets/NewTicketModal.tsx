import React, { useEffect, useMemo, useState } from 'react';
import { Clock, ShieldAlert, Wrench, X } from 'lucide-react';
import { useCompany } from '../../../contexts/CompanyContext';
import { api } from '../../../services/api';

interface ContextData {
  employee_id: string | null;
  companies: { id: string; trade_name: string; cnpj: string }[];
  my_assets: { id: string; asset_tag: string; manufacturer: string; model: string }[];
  suggested_docs?: { id: string; title: string }[];
}

interface NewTicketModalProps {
  open: boolean;
  onClose: () => void;
  onCreated: () => void;
}

export function NewTicketModal({ open, onClose, onCreated }: NewTicketModalProps) {
  const { selectedCompanyId } = useCompany();
  const [ctx, setCtx] = useState<ContextData>({ employee_id: null, companies: [], my_assets: [] });
  const [form, setForm] = useState({
    company_id: '',
    category: 'erp_sistemas',
    system_scope: 'exclusivo_empresa',
    affected_scope: 'individual',
    work_impact: 'parcial_com_contorno',
    asset_id: '',
    subject: '',
    description: '',
  });
  const [submitting, setSubmitting] = useState(false);

  useEffect(() => {
    if (!open) return;
    api.get<{ ok: boolean; data: ContextData }>('/it/tickets/context').then((res) => {
      if (res.data.ok) {
        setCtx(res.data.data);
        setForm((prev) => ({
          ...prev,
          company_id: prev.company_id || selectedCompanyId || res.data.data.companies[0]?.id || '',
        }));
      }
    });
  }, [open, selectedCompanyId]);

  const preview = useMemo(() => {
    const resolveCats = ['hardware_posto', 'rede_internet', 'telefonia_impressao'];
    const queue = resolveCats.includes(form.category) ? 'Resolve (Infraestrutura)' : 'TI Interno';

    let priority: 'P1' | 'P2' | 'P3' | 'P4' = 'P4';
    if (
      form.category === 'seguranca' ||
      (form.work_impact === 'parado_total' &&
        (form.affected_scope === 'toda_empresa' ||
          form.affected_scope === 'multiplas_empresas' ||
          form.system_scope === 'compartilhado_holding'))
    ) {
      priority = 'P1';
    } else if (form.work_impact === 'parado_total') {
      priority = 'P2';
    } else if (form.work_impact === 'parcial_com_contorno') {
      priority = 'P3';
    }

    const slaMap = {
      P1: '15 min resposta · 2h úteis solução',
      P2: '30 min resposta · 4h úteis solução',
      P3: '1h resposta · 8h úteis solução',
      P4: '2h resposta · 12h úteis solução',
    };

    return { queue, priority, sla: slaMap[priority] };
  }, [form.category, form.system_scope, form.affected_scope, form.work_impact]);

  if (!open) return null;

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setSubmitting(true);
    try {
      await api.post('/it/tickets', form);
      onCreated();
      onClose();
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
      <form
        onSubmit={handleSubmit}
        className="w-full max-w-2xl bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-4 max-h-[90vh] overflow-y-auto"
      >
        <div className="flex items-center justify-between">
          <h3 className="text-base font-semibold text-slate-100">Abrir Novo Chamado (Help Desk)</h3>
          <button type="button" onClick={onClose} className="text-slate-400 hover:text-white cursor-pointer">
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Preview Dinâmico */}
        <div className="bg-slate-950 border border-indigo-500/40 rounded-xl p-3.5 flex flex-wrap items-center justify-between gap-3 text-xs">
          <div className="flex items-center gap-2 text-indigo-300 font-medium">
            <Wrench className="w-4 h-4" />
            Fila: <strong>{preview.queue}</strong>
          </div>
          <div className="flex items-center gap-2 text-amber-300 font-medium">
            <ShieldAlert className="w-4 h-4" />
            Prioridade: <strong>{preview.priority}</strong>
          </div>
          <div className="flex items-center gap-2 text-slate-300">
            <Clock className="w-4 h-4 text-emerald-400" />
            SLA (Seg–Sáb 08h–18h): {preview.sla}
          </div>
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label className="block text-xs text-slate-400 mb-1">Empresa Impactada</label>
            <select
              required
              value={form.company_id}
              onChange={(e) => setForm({ ...form, company_id: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            >
              <option value="">Selecione...</option>
              {ctx.companies.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.trade_name}
                </option>
              ))}
            </select>
          </div>

          <div>
            <label className="block text-xs text-slate-400 mb-1">Categoria / Problema</label>
            <select
              value={form.category}
              onChange={(e) => setForm({ ...form, category: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            >
              <option value="erp_sistemas">ERP & Sistemas</option>
              <option value="email_workspace">E-mail & Workspace</option>
              <option value="acessos_permissoes">Acessos & Permissões</option>
              <option value="hardware_posto">Hardware / Posto de Trabalho</option>
              <option value="rede_internet">Rede & Internet</option>
              <option value="telefonia_impressao">Telefonia & Impressão</option>
              <option value="seguranca">Segurança da Informação</option>
              <option value="outros">Outros</option>
            </select>
          </div>

          <div>
            <label className="block text-xs text-slate-400 mb-1">Escopo do Sistema</label>
            <select
              value={form.system_scope}
              onChange={(e) => setForm({ ...form, system_scope: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            >
              <option value="exclusivo_empresa">Exclusivo da Empresa</option>
              <option value="compartilhado_holding">Compartilhado Holding</option>
            </select>
          </div>

          <div>
            <label className="block text-xs text-slate-400 mb-1">Quem está afetado?</label>
            <select
              value={form.affected_scope}
              onChange={(e) => setForm({ ...form, affected_scope: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            >
              <option value="individual">Apenas eu (Individual)</option>
              <option value="setor">Meu Setor</option>
              <option value="toda_empresa">Toda a Empresa</option>
              <option value="multiplas_empresas">Múltiplas Empresas</option>
            </select>
          </div>

          <div>
            <label className="block text-xs text-slate-400 mb-1">Situação do Trabalho</label>
            <select
              value={form.work_impact}
              onChange={(e) => setForm({ ...form, work_impact: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            >
              <option value="parado_total">Parado Total (sem contorno)</option>
              <option value="parcial_com_contorno">Parcial com Contorno</option>
              <option value="duvida_solicitacao">Dúvida / Solicitação</option>
            </select>
          </div>

          <div>
            <label className="block text-xs text-slate-400 mb-1">Equipamento (Opcional)</label>
            <select
              value={form.asset_id}
              onChange={(e) => setForm({ ...form, asset_id: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            >
              <option value="">Nenhum equipamento vinculado</option>
              {ctx.my_assets.map((a) => (
                <option key={a.id} value={a.id}>
                  {a.asset_tag} — {a.manufacturer} {a.model}
                </option>
              ))}
            </select>
          </div>
        </div>

        <input
          type="text"
          required
          placeholder="Assunto resumido do chamado"
          value={form.subject}
          onChange={(e) => setForm({ ...form, subject: e.target.value })}
          className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-sm text-slate-100"
        />

        <textarea
          rows={4}
          required
          placeholder="Descreva o problema, mensagens de erro ou passos para reproduzir..."
          value={form.description}
          onChange={(e) => setForm({ ...form, description: e.target.value })}
          className="w-full bg-slate-950 border border-slate-800 rounded-lg p-3 text-sm text-slate-100"
        />

        <div className="flex justify-end gap-2 pt-2">
          <button type="button" onClick={onClose} className="px-4 py-2 text-xs text-slate-300 cursor-pointer">
            Cancelar
          </button>
          <button
            type="submit"
            disabled={submitting}
            className="px-4 py-2 text-xs font-medium bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg cursor-pointer"
          >
            {submitting ? 'Abrindo...' : 'Abrir Chamado'}
          </button>
        </div>
      </form>
    </div>
  );
}
