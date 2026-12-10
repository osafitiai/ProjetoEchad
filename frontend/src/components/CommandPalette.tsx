import { useEffect, useRef, useState } from 'react';
import { FileText, HardDrive, KanbanSquare, KeyRound, Search, Users, Wallet, X } from 'lucide-react';
import { NavSection } from './AppShell';
import { api } from '../services/api';

interface SearchResult {
  tasks: { id: string; title: string; status: string }[];
  documents: { id: string; title: string; doc_type: string }[];
  employees: { id: string; full_name: string; role_title: string }[];
  financial_entries: { id: string; description: string; entry_type: string; amount: string | number }[];
  it_assets?: { id: string; asset_tag: string; manufacturer: string; model: string }[];
  it_contracts?: { id: string; system_name: string; vendor_name: string }[];
  it_credentials?: { id: string; system_name: string }[];
}

interface CommandPaletteProps {
  open: boolean;
  onClose: () => void;
  onNavigate: (section: NavSection) => void;
}

export function CommandPalette({ open, onClose, onNavigate }: CommandPaletteProps) {
  const [query, setQuery] = useState('');
  const [results, setResults] = useState<SearchResult>({
    tasks: [],
    documents: [],
    employees: [],
    financial_entries: [],
  });
  const [loading, setLoading] = useState(false);
  const inputRef = useRef<HTMLInputElement | null>(null);

  useEffect(() => {
    if (open) {
      setTimeout(() => inputRef.current?.focus(), 50);
    } else {
      setQuery('');
    }
  }, [open]);

  useEffect(() => {
    if (!open) return;
    const timer = window.setTimeout(async () => {
      if (!query.trim()) {
        setResults({ tasks: [], documents: [], employees: [], financial_entries: [] });
        return;
      }
      setLoading(true);
      try {
        const res = await api.get<{ ok: boolean; data: SearchResult }>('/search', {
          params: { q: query.trim() },
        });
        if (res.data.ok) setResults(res.data.data);
      } finally {
        setLoading(false);
      }
    }, 300);

    return () => window.clearTimeout(timer);
  }, [query, open]);

  if (!open) return null;

  function go(section: NavSection) {
    onNavigate(section);
    onClose();
  }

  return (
    <div className="fixed inset-0 z-50 flex items-start justify-center pt-20 bg-black/60 p-4" onClick={onClose}>
      <div
        className="w-full max-w-xl bg-slate-900 border border-slate-800 rounded-2xl shadow-2xl overflow-hidden"
        onClick={(e) => e.stopPropagation()}
      >
        <div className="flex items-center gap-3 px-4 py-3 border-b border-slate-800">
          <Search className="w-4 h-4 text-slate-400" />
          <input
            ref={inputRef}
            type="text"
            value={query}
            onChange={(e) => setQuery(e.target.value)}
            placeholder="Buscar tarefas, documentos, colaboradores ou lançamentos..."
            className="flex-1 bg-transparent text-sm text-slate-100 placeholder-slate-500 focus:outline-none"
          />
          <button type="button" onClick={onClose} className="text-slate-400 hover:text-white cursor-pointer">
            <X className="w-4 h-4" />
          </button>
        </div>

        <div className="max-h-96 overflow-y-auto p-3 space-y-4 text-sm">
          {loading && <p className="text-xs text-slate-400 px-2">Buscando...</p>}

          {results.tasks.length > 0 && (
            <div>
              <p className="text-[11px] uppercase text-slate-400 font-semibold px-2 mb-1">Tarefas</p>
              {results.tasks.map((t) => (
                <button
                  key={t.id}
                  type="button"
                  onClick={() => go('planejamento')}
                  className="w-full flex items-center gap-2.5 px-2.5 py-2 rounded-lg hover:bg-slate-800 text-left text-slate-200 cursor-pointer"
                >
                  <KanbanSquare className="w-4 h-4 text-indigo-400 shrink-0" />
                  <span className="truncate">{t.title}</span>
                </button>
              ))}
            </div>
          )}

          {results.documents.length > 0 && (
            <div>
              <p className="text-[11px] uppercase text-slate-400 font-semibold px-2 mb-1">Docs & Canvas</p>
              {results.documents.map((d) => (
                <button
                  key={d.id}
                  type="button"
                  onClick={() => go('docs-canvas')}
                  className="w-full flex items-center gap-2.5 px-2.5 py-2 rounded-lg hover:bg-slate-800 text-left text-slate-200 cursor-pointer"
                >
                  <FileText className="w-4 h-4 text-sky-400 shrink-0" />
                  <span className="truncate">{d.title}</span>
                </button>
              ))}
            </div>
          )}

          {results.employees.length > 0 && (
            <div>
              <p className="text-[11px] uppercase text-slate-400 font-semibold px-2 mb-1">Colaboradores</p>
              {results.employees.map((emp) => (
                <button
                  key={emp.id}
                  type="button"
                  onClick={() => go('rh')}
                  className="w-full flex items-center gap-2.5 px-2.5 py-2 rounded-lg hover:bg-slate-800 text-left text-slate-200 cursor-pointer"
                >
                  <Users className="w-4 h-4 text-emerald-400 shrink-0" />
                  <span className="truncate">{emp.full_name} — {emp.role_title}</span>
                </button>
              ))}
            </div>
          )}

          {results.financial_entries.length > 0 && (
            <div>
              <p className="text-[11px] uppercase text-slate-400 font-semibold px-2 mb-1">Financeiro</p>
              {results.financial_entries.map((f) => (
                <button
                  key={f.id}
                  type="button"
                  onClick={() => go('financeiro')}
                  className="w-full flex items-center gap-2.5 px-2.5 py-2 rounded-lg hover:bg-slate-800 text-left text-slate-200 cursor-pointer"
                >
                  <Wallet className="w-4 h-4 text-amber-400 shrink-0" />
                  <span className="truncate">{f.description}</span>
                </button>
              ))}
            </div>
          )}

          {(results.it_assets?.length || 0) > 0 && (
            <div>
              <p className="text-[11px] uppercase text-slate-400 font-semibold px-2 mb-1">Ativos de TI</p>
              {results.it_assets?.map((a) => (
                <button
                  key={a.id}
                  type="button"
                  onClick={() => go('ti')}
                  className="w-full flex items-center gap-2.5 px-2.5 py-2 rounded-lg hover:bg-slate-800 text-left text-slate-200 cursor-pointer"
                >
                  <HardDrive className="w-4 h-4 text-indigo-400 shrink-0" />
                  <span className="truncate">{a.asset_tag} — {a.manufacturer} {a.model}</span>
                </button>
              ))}
            </div>
          )}

          {(results.it_contracts?.length || 0) > 0 && (
            <div>
              <p className="text-[11px] uppercase text-slate-400 font-semibold px-2 mb-1">Contratos TI</p>
              {results.it_contracts?.map((c) => (
                <button
                  key={c.id}
                  type="button"
                  onClick={() => go('ti')}
                  className="w-full flex items-center gap-2.5 px-2.5 py-2 rounded-lg hover:bg-slate-800 text-left text-slate-200 cursor-pointer"
                >
                  <Wallet className="w-4 h-4 text-emerald-400 shrink-0" />
                  <span className="truncate">{c.system_name} ({c.vendor_name})</span>
                </button>
              ))}
            </div>
          )}

          {(results.it_credentials?.length || 0) > 0 && (
            <div>
              <p className="text-[11px] uppercase text-slate-400 font-semibold px-2 mb-1">Cofre de Senhas</p>
              {results.it_credentials?.map((cr) => (
                <button
                  key={cr.id}
                  type="button"
                  onClick={() => go('ti')}
                  className="w-full flex items-center gap-2.5 px-2.5 py-2 rounded-lg hover:bg-slate-800 text-left text-slate-200 cursor-pointer"
                >
                  <KeyRound className="w-4 h-4 text-amber-400 shrink-0" />
                  <span className="truncate">{cr.system_name}</span>
                </button>
              ))}
            </div>
          )}

          {!loading &&
            query.trim() !== '' &&
            results.tasks.length === 0 &&
            results.documents.length === 0 &&
            results.employees.length === 0 &&
            results.financial_entries.length === 0 && (
              <p className="text-xs text-slate-500 px-2 py-4 text-center">
                Nenhum resultado encontrado para "{query}".
              </p>
            )}
        </div>
      </div>
    </div>
  );
}
