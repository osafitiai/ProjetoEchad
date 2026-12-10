import { useState } from 'react';
import { FileCode2, FileSpreadsheet, HardDrive, KeyRound, LayoutDashboard } from 'lucide-react';
import { BillingPage } from './BillingPage';
import { ContractsPage } from './ContractsPage';
import { InventoryPage } from './InventoryPage';
import { ItOverviewTab } from './ItOverviewTab';
import { VaultPage } from './VaultPage';

type ItSubTab = 'resumo' | 'cofre' | 'inventario' | 'contratos' | 'cobrancas';

export function ItHubPage() {
  const [tab, setTab] = useState<ItSubTab>('cofre');

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap gap-2 bg-slate-900 border border-slate-800 rounded-xl p-2">
        <button
          type="button"
          onClick={() => setTab('resumo')}
          className={`inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            tab === 'resumo' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          <LayoutDashboard className="w-4 h-4" />
          Resumo TI
        </button>
        <button
          type="button"
          onClick={() => setTab('cofre')}
          className={`inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            tab === 'cofre' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          <KeyRound className="w-4 h-4" />
          Cofre de Senhas
        </button>
        <button
          type="button"
          onClick={() => setTab('inventario')}
          className={`inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            tab === 'inventario' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          <HardDrive className="w-4 h-4" />
          Inventário
        </button>
        <button
          type="button"
          onClick={() => setTab('contratos')}
          className={`inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            tab === 'contratos' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          <FileSpreadsheet className="w-4 h-4" />
          Contratos & SaaS
        </button>
        <button
          type="button"
          onClick={() => setTab('cobrancas')}
          className={`inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            tab === 'cobrancas' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          <FileCode2 className="w-4 h-4" />
          Cobranças & XML
        </button>
      </div>

      {tab === 'resumo' ? (
        <ItOverviewTab />
      ) : tab === 'cofre' ? (
        <VaultPage />
      ) : tab === 'inventario' ? (
        <InventoryPage />
      ) : tab === 'contratos' ? (
        <ContractsPage />
      ) : (
        <BillingPage />
      )}
    </div>
  );
}
