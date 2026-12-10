import React, { useEffect, useMemo, useState } from 'react';
import {
  CheckCircle2,
  Download,
  FileUp,
  X,
  XCircle,
} from 'lucide-react';
import { useCompany } from '../../contexts/CompanyContext';
import { api } from '../../services/api';

interface BillingInvoice {
  id: string;
  company_id: string | null;
  company_name: string | null;
  contract_id: string | null;
  contract_system_name: string | null;
  source_channel: string;
  doc_kind: string;
  vendor_cnpj: string | null;
  vendor_name_extracted: string | null;
  invoice_number: string | null;
  competence_month: string | null;
  amount: string | number | null;
  due_date: string | null;
  match_status: 'fila_conferencia' | 'vinculado_auto' | 'aprovado_manual' | 'rejeitado';
  divergence_reason: string | null;
}

interface ContractOption {
  id: string;
  system_name: string;
  vendor_name: string;
}

function brl(v: number | string | null): string {
  if (v === null || v === undefined) return '—';
  return Number(v).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

export function BillingPage() {
  const { companies, selectedCompanyId } = useCompany();
  const [invoices, setInvoices] = useState<BillingInvoice[]>([]);
  const [contracts, setContracts] = useState<ContractOption[]>([]);
  const [activeTab, setActiveTab] = useState<
    'fila_conferencia' | 'vinculado_auto' | 'aprovado_manual' | 'rejeitado'
  >('fila_conferencia');
  const [uploading, setUploading] = useState(false);

  const [approveItem, setApproveItem] = useState<BillingInvoice | null>(null);
  const [approveForm, setApproveForm] = useState({
    company_id: '',
    contract_id: '',
    amount: '',
    due_date: '',
  });

  async function loadAll() {
    const [bRes, cRes] = await Promise.all([
      api.get<{ ok: boolean; data: BillingInvoice[] }>('/it/billing', {
        params: selectedCompanyId ? { company_id: selectedCompanyId } : undefined,
      }),
      api.get<{ ok: boolean; data: ContractOption[] }>('/it/contracts'),
    ]);
    if (bRes.data.ok) setInvoices(bRes.data.data || []);
    if (cRes.data.ok) setContracts(cRes.data.data || []);
  }

  useEffect(() => {
    loadAll();
  }, [selectedCompanyId]);

  const counts = useMemo(() => {
    const map = {
      fila_conferencia: 0,
      vinculado_auto: 0,
      aprovado_manual: 0,
      rejeitado: 0,
    };
    for (const inv of invoices) {
      map[inv.match_status]++;
    }
    return map;
  }, [invoices]);

  const filtered = useMemo(
    () => invoices.filter((i) => i.match_status === activeTab),
    [invoices, activeTab]
  );

  async function handleFiles(fileList: FileList | null) {
    if (!fileList || fileList.length === 0) return;
    setUploading(true);
    try {
      const formData = new FormData();
      Array.from(fileList).forEach((f) => formData.append('files[]', f));
      await api.post('/it/billing/upload', formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });
      await loadAll();
    } finally {
      setUploading(false);
    }
  }

  function openApprove(inv: BillingInvoice) {
    setApproveItem(inv);
    setApproveForm({
      company_id: inv.company_id || selectedCompanyId || companies[0]?.id || '',
      contract_id: inv.contract_id || '',
      amount: String(inv.amount ?? ''),
      due_date: inv.due_date || new Date().toISOString().slice(0, 10),
    });
  }

  async function submitApprove(e: React.FormEvent) {
    e.preventDefault();
    if (!approveItem) return;
    await api.post(`/it/billing/${approveItem.id}/approve`, {
      ...approveForm,
      amount: Number(approveForm.amount || 0),
    });
    setApproveItem(null);
    loadAll();
  }

  async function handleReject(id: string) {
    await api.patch(`/it/billing/${id}/reject`, {
      reason: 'Rejeitado na conferência manual.',
    });
    loadAll();
  }

  return (
    <div className="space-y-5">
      {/* Área de Upload Drag-and-Drop */}
      <label
        onDragOver={(e) => e.preventDefault()}
        onDrop={(e) => {
          e.preventDefault();
          handleFiles(e.dataTransfer.files);
        }}
        className="flex flex-col items-center justify-center border-2 border-dashed border-slate-700 hover:border-indigo-500 rounded-xl p-6 bg-slate-900/60 cursor-pointer transition-colors"
      >
        <FileUp className="w-7 h-7 text-indigo-400 mb-2" />
        <p className="text-sm font-medium text-slate-200">
          {uploading
            ? 'Processando arquivos...'
            : 'Importação Rápida de Portal: arraste XMLs (NFe/NFSe) ou PDFs (Boletos/Faturas)'}
        </p>
        <p className="text-xs text-slate-400 mt-1">Ou clique para selecionar múltiplos arquivos</p>
        <input
          type="file"
          multiple
          accept=".xml,.pdf"
          onChange={(e) => handleFiles(e.target.files)}
          className="hidden"
        />
      </label>

      {/* Abas de Status */}
      <div className="flex flex-wrap gap-2 bg-slate-900 border border-slate-800 rounded-xl p-2">
        <button
          type="button"
          onClick={() => setActiveTab('fila_conferencia')}
          className={`inline-flex items-center gap-2 px-3.5 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            activeTab === 'fila_conferencia'
              ? 'bg-amber-600 text-white'
              : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          Fila de Conferência
          <span className="px-1.5 py-0.5 rounded-full bg-black/30 text-[11px]">
            {counts.fila_conferencia}
          </span>
        </button>
        <button
          type="button"
          onClick={() => setActiveTab('vinculado_auto')}
          className={`inline-flex items-center gap-2 px-3.5 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            activeTab === 'vinculado_auto'
              ? 'bg-emerald-600 text-white'
              : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          Vinculados Automaticamente ({counts.vinculado_auto})
        </button>
        <button
          type="button"
          onClick={() => setActiveTab('aprovado_manual')}
          className={`inline-flex items-center gap-2 px-3.5 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            activeTab === 'aprovado_manual'
              ? 'bg-indigo-600 text-white'
              : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          Aprovados no Financeiro ({counts.aprovado_manual})
        </button>
        <button
          type="button"
          onClick={() => setActiveTab('rejeitado')}
          className={`inline-flex items-center gap-2 px-3.5 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            activeTab === 'rejeitado'
              ? 'bg-rose-600 text-white'
              : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          Rejeitados ({counts.rejeitado})
        </button>
      </div>

      {/* Tabela */}
      <div className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
        <table className="w-full text-left text-sm">
          <thead>
            <tr className="border-b border-slate-800 text-xs text-slate-400 bg-slate-950/40">
              <th className="py-3 px-4">Fornecedor / CNPJ</th>
              <th className="py-3 px-3">Empresa / Contrato</th>
              <th className="py-3 px-3">Vencimento</th>
              <th className="py-3 px-3 text-right">Valor</th>
              <th className="py-3 px-3">Divergência</th>
              <th className="py-3 px-4 text-right">Ações</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-800/70">
            {filtered.map((inv) => (
              <tr key={inv.id} className="hover:bg-slate-800/30">
                <td className="py-3 px-4">
                  <p className="font-medium text-slate-100">
                    {inv.vendor_name_extracted || inv.invoice_number || inv.doc_kind.toUpperCase()}
                  </p>
                  <p className="text-xs text-slate-400">
                    CNPJ: {inv.vendor_cnpj || '—'} · {inv.source_channel}
                  </p>
                </td>
                <td className="py-3 px-3 text-xs text-slate-300">
                  <p>{inv.company_name || 'Não identificada'}</p>
                  <p className="text-slate-500">{inv.contract_system_name || 'Sem contrato'}</p>
                </td>
                <td className="py-3 px-3 text-xs text-slate-300">{inv.due_date || '—'}</td>
                <td className="py-3 px-3 text-xs text-right font-medium text-slate-200">
                  {brl(inv.amount)}
                </td>
                <td className="py-3 px-3 text-xs text-amber-300 max-w-[220px]">
                  {inv.divergence_reason || '—'}
                </td>
                <td className="py-3 px-4 text-right space-x-1.5">
                  <a
                    href={`${(import.meta.env.VITE_API_URL || 'http://localhost:8000/api')}/it/billing/${inv.id}/download`}
                    target="_blank"
                    rel="noreferrer"
                    className="inline-flex p-1.5 rounded bg-slate-800 hover:bg-slate-700 text-slate-200"
                    title="Visualizar Arquivo"
                  >
                    <Download className="w-3.5 h-3.5" />
                  </a>
                  {inv.match_status === 'fila_conferencia' && (
                    <>
                      <button
                        type="button"
                        onClick={() => openApprove(inv)}
                        className="p-1.5 rounded bg-emerald-600/20 hover:bg-emerald-600/40 text-emerald-300 cursor-pointer"
                        title="Conciliar e Aprovar para o Financeiro"
                      >
                        <CheckCircle2 className="w-3.5 h-3.5" />
                      </button>
                      <button
                        type="button"
                        onClick={() => handleReject(inv.id)}
                        className="p-1.5 rounded bg-rose-600/20 hover:bg-rose-600/40 text-rose-300 cursor-pointer"
                        title="Rejeitar"
                      >
                        <XCircle className="w-3.5 h-3.5" />
                      </button>
                    </>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      {/* Modal Conciliar e Aprovar */}
      {approveItem && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
          <form
            onSubmit={submitApprove}
            className="w-full max-w-md bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-3"
          >
            <div className="flex items-center justify-between">
              <h4 className="text-sm font-semibold text-slate-100">
                Conciliar e Aprovar para o Financeiro
              </h4>
              <button
                type="button"
                onClick={() => setApproveItem(null)}
                className="text-slate-400 cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <select
              required
              value={approveForm.company_id}
              onChange={(e) => setApproveForm({ ...approveForm, company_id: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            >
              <option value="">Empresa Tomadora...</option>
              {companies.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.trade_name}
                </option>
              ))}
            </select>

            <select
              value={approveForm.contract_id}
              onChange={(e) => setApproveForm({ ...approveForm, contract_id: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            >
              <option value="">Contrato (opcional)...</option>
              {contracts.map((ct) => (
                <option key={ct.id} value={ct.id}>
                  {ct.system_name} ({ct.vendor_name})
                </option>
              ))}
            </select>

            <input
              type="number"
              step="0.01"
              required
              placeholder="Valor (R$)"
              value={approveForm.amount}
              onChange={(e) => setApproveForm({ ...approveForm, amount: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />

            <input
              type="date"
              required
              value={approveForm.due_date}
              onChange={(e) => setApproveForm({ ...approveForm, due_date: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />

            <div className="flex justify-end gap-2 pt-2">
              <button
                type="button"
                onClick={() => setApproveItem(null)}
                className="px-3 py-1.5 text-xs text-slate-300 cursor-pointer"
              >
                Cancelar
              </button>
              <button
                type="submit"
                className="px-4 py-1.5 text-xs font-medium bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg cursor-pointer"
              >
                Aprovar e Lançar
              </button>
            </div>
          </form>
        </div>
      )}
    </div>
  );
}
