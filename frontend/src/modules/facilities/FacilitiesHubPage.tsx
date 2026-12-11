import { useState } from 'react';
import { Building, Car, Shield, Wrench } from 'lucide-react';
import { HardFacilitiesPage } from './HardFacilitiesPage';

type FacTab = 'hard' | 'soft' | 'workplace' | 'contratos';

export function FacilitiesHubPage() {
  const [tab, setTab] = useState<FacTab>('hard');

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap gap-2 bg-slate-900 border border-slate-800 rounded-xl p-2">
        <button
          type="button"
          onClick={() => setTab('hard')}
          className={`inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            tab === 'hard' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          <Wrench className="w-4 h-4" />
          Hard Facilities & Laudos
        </button>
        <button
          type="button"
          onClick={() => setTab('soft')}
          className={`inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            tab === 'soft' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          <Shield className="w-4 h-4" />
          Soft & Portaria
        </button>
        <button
          type="button"
          onClick={() => setTab('workplace')}
          className={`inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            tab === 'workplace' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          <Car className="w-4 h-4" />
          Workplace & Estacionamento
        </button>
        <button
          type="button"
          onClick={() => setTab('contratos')}
          className={`inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-medium cursor-pointer ${
            tab === 'contratos' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
          }`}
        >
          <Building className="w-4 h-4" />
          Contratos & Consumo
        </button>
      </div>

      {tab === 'hard' ? (
        <HardFacilitiesPage />
      ) : (
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-8 text-center text-sm text-slate-400">
          Submódulo <strong>{tab}</strong> preparado para a próxima etapa de Facilities.
        </div>
      )}
    </div>
  );
}
