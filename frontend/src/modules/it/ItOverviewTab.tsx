import { useEffect, useState } from 'react';
import { FileCode2, HardDrive, KeyRound, Receipt } from 'lucide-react';
import { useCompany } from '../../contexts/CompanyContext';
import { api } from '../../services/api';

export interface ItOverviewData {
  assets_total: number;
  assets_in_use_pct: number;
  contracts_mrr: number;
  billing_pending_review: number;
  credentials_expiring_15d: number;
}

export function ItOverviewTab() {
  const { selectedCompanyId } = useCompany();
  const [data, setData] = useState<ItOverviewData | null>(null);

  useEffect(() => {
    api
      .get<{ ok: boolean; data: ItOverviewData }>('/it/overview', {
        params: selectedCompanyId ? { company_id: selectedCompanyId } : undefined,
      })
      .then((res) => {
        if (res.data.ok) setData(res.data.data);
      });
  }, [selectedCompanyId]);

  if (!data) {
    return <div className="text-xs text-slate-400">Carregando resumo de TI...</div>;
  }

  return (
    <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
      <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
        <HardDrive className="w-5 h-5 text-indigo-400 mb-2" />
        <p className="text-xs text-slate-400">Ativos de TI</p>
        <p className="text-2xl font-bold text-slate-100 mt-1">{data.assets_total}</p>
        <p className="text-xs text-slate-400 mt-1">{data.assets_in_use_pct}% em uso</p>
      </div>
      <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
        <Receipt className="w-5 h-5 text-emerald-400 mb-2" />
        <p className="text-xs text-slate-400">MRR Contratos SaaS</p>
        <p className="text-2xl font-bold text-slate-100 mt-1">
          {Number(data.contracts_mrr || 0).toLocaleString('pt-BR', {
            style: 'currency',
            currency: 'BRL',
          })}
        </p>
      </div>
      <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
        <FileCode2 className="w-5 h-5 text-amber-400 mb-2" />
        <p className="text-xs text-slate-400">Cobranças na Fila</p>
        <p className="text-2xl font-bold text-amber-400 mt-1">{data.billing_pending_review}</p>
      </div>
      <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
        <KeyRound className="w-5 h-5 text-rose-400 mb-2" />
        <p className="text-xs text-slate-400">Senhas Expirando (15d)</p>
        <p className="text-2xl font-bold text-rose-400 mt-1">{data.credentials_expiring_15d}</p>
      </div>
    </div>
  );
}
