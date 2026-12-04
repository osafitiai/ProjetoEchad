import { useState } from 'react';
import { RhModule } from './modules/rh';
import { PlanejamentoModule } from './modules/planejamento';
import { FinanceiroModule } from './modules/financeiro';
import { DocsModule } from './modules/docs';
import { CanvasModule } from './modules/canvas';

type TabKey = 'rh' | 'planejamento' | 'financeiro' | 'docs' | 'canvas';

const TABS: { key: TabKey; label: string }[] = [
  { key: 'planejamento', label: 'Planejamento' },
  { key: 'canvas', label: 'Quadros Visuais' },
  { key: 'docs', label: 'Documentos' },
  { key: 'rh', label: 'RH' },
  { key: 'financeiro', label: 'Financeiro' },
];

export function App() {
  const [activeTab, setActiveTab] = useState<TabKey>('planejamento');

  return (
    <div className="min-h-screen bg-slate-950 text-slate-100">
      <header className="border-b border-slate-800 bg-slate-900/80 px-6 py-4">
        <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-xl font-bold tracking-tight text-white">Echad</h1>
            <p className="text-xs text-slate-400">
              Gestão Visual, Documentação, Tarefas e Backoffice (KingHost Nativo)
            </p>
          </div>
          <nav className="flex flex-wrap gap-2">
            {TABS.map((tab) => (
              <button
                key={tab.key}
                type="button"
                onClick={() => setActiveTab(tab.key)}
                className={`rounded-lg px-3 py-1.5 text-sm font-medium transition ${
                  activeTab === tab.key
                    ? 'bg-indigo-600 text-white'
                    : 'bg-slate-800 text-slate-300 hover:bg-slate-700'
                }`}
              >
                {tab.label}
              </button>
            ))}
          </nav>
        </div>
      </header>

      <main className="mx-auto max-w-6xl px-6 py-8">
        {activeTab === 'planejamento' && <PlanejamentoModule />}
        {activeTab === 'canvas' && <CanvasModule />}
        {activeTab === 'docs' && <DocsModule />}
        {activeTab === 'rh' && <RhModule />}
        {activeTab === 'financeiro' && <FinanceiroModule />}
      </main>
    </div>
  );
}

export default App;
