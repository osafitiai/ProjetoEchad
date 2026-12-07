import { useEffect, useState } from 'react';
import { FileText, LayoutGrid, Plus, Trash2 } from 'lucide-react';
import { api } from '../../services/api';
import { DocumentEditor } from './DocumentEditor';
import { VisualCanvas } from './VisualCanvas';
import { DocumentItem, DocumentType } from './types';

interface DocsCanvasPageProps {
  workspaceId: string;
}

export function DocsCanvasPage({ workspaceId }: DocsCanvasPageProps) {
  const [items, setItems] = useState<DocumentItem[]>([]);
  const [selectedDoc, setSelectedDoc] = useState<DocumentItem | null>(null);
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    if (!workspaceId) return;
    setLoading(true);
    api
      .get<{ ok: boolean; data: DocumentItem[] }>(`/workspaces/${workspaceId}/documents`)
      .then((res) => {
        const list = res.data.data || [];
        setItems(list);
        if (list.length > 0) {
          loadDocument(list[0].id);
        } else {
          setSelectedDoc(null);
        }
      })
      .finally(() => setLoading(false));
  }, [workspaceId]);

  async function loadDocument(id: string) {
    const res = await api.get<{ ok: boolean; data: DocumentItem }>(`/documents/${id}`);
    if (res.data.ok) {
      setSelectedDoc(res.data.data);
    }
  }

  async function handleCreate(docType: DocumentType) {
    if (!workspaceId) return;
    const title = docType === 'documento' ? 'Novo Documento' : 'Novo Quadro Visual';
    const res = await api.post<{ ok: boolean; data: DocumentItem }>('/documents', {
      workspace_id: workspaceId,
      title,
      doc_type: docType,
    });
    if (res.data.ok) {
      const created = res.data.data;
      setItems((prev) => [created, ...prev]);
      setSelectedDoc(created);
    }
  }

  async function handleDelete(id: string) {
    await api.delete(`/documents/${id}`);
    setItems((prev) => prev.filter((d) => d.id !== id));
    if (selectedDoc?.id === id) {
      setSelectedDoc(null);
    }
  }

  function handleUpdated(updated: DocumentItem) {
    setItems((prev) => prev.map((d) => (d.id === updated.id ? updated : d)));
    setSelectedDoc(updated);
  }

  const docs = items.filter((i) => i.doc_type === 'documento');
  const canvases = items.filter((i) => i.doc_type === 'quadro_visual');

  return (
    <div className="flex flex-col lg:flex-row gap-5 h-full">
      {/* Barra lateral interna */}
      <aside className="w-full lg:w-72 shrink-0 bg-slate-900 border border-slate-800 rounded-xl p-4 flex flex-col gap-4">
        <div className="grid grid-cols-2 gap-2">
          <button
            type="button"
            onClick={() => handleCreate('documento')}
            className="inline-flex items-center justify-center gap-1.5 text-xs font-medium bg-indigo-600 hover:bg-indigo-500 text-white py-2 px-2.5 rounded-lg cursor-pointer"
          >
            <Plus className="w-3.5 h-3.5" />
            Novo Doc
          </button>
          <button
            type="button"
            onClick={() => handleCreate('quadro_visual')}
            className="inline-flex items-center justify-center gap-1.5 text-xs font-medium bg-slate-800 hover:bg-slate-700 text-slate-100 py-2 px-2.5 rounded-lg cursor-pointer"
          >
            <Plus className="w-3.5 h-3.5" />
            Novo Canvas
          </button>
        </div>

        {loading && <p className="text-xs text-slate-400">Carregando...</p>}

        <div className="space-y-4 overflow-y-auto flex-1">
          <div>
            <h4 className="text-[11px] uppercase tracking-wider text-slate-400 font-semibold mb-2">
              Documentos ({docs.length})
            </h4>
            <div className="space-y-1">
              {docs.map((doc) => (
                <div
                  key={doc.id}
                  className={`group flex items-center justify-between rounded-lg px-2.5 py-2 text-xs cursor-pointer ${
                    selectedDoc?.id === doc.id
                      ? 'bg-indigo-600/20 text-indigo-300 border border-indigo-500/40'
                      : 'text-slate-300 hover:bg-slate-800'
                  }`}
                  onClick={() => loadDocument(doc.id)}
                >
                  <span className="flex items-center gap-2 truncate">
                    <FileText className="w-3.5 h-3.5 shrink-0" />
                    <span className="truncate">{doc.title}</span>
                  </span>
                  <button
                    type="button"
                    onClick={(e) => {
                      e.stopPropagation();
                      handleDelete(doc.id);
                    }}
                    className="opacity-0 group-hover:opacity-100 text-slate-400 hover:text-rose-400 p-0.5 cursor-pointer"
                    title="Excluir"
                  >
                    <Trash2 className="w-3.5 h-3.5" />
                  </button>
                </div>
              ))}
            </div>
          </div>

          <div>
            <h4 className="text-[11px] uppercase tracking-wider text-slate-400 font-semibold mb-2">
              Quadros Visuais ({canvases.length})
            </h4>
            <div className="space-y-1">
              {canvases.map((cv) => (
                <div
                  key={cv.id}
                  className={`group flex items-center justify-between rounded-lg px-2.5 py-2 text-xs cursor-pointer ${
                    selectedDoc?.id === cv.id
                      ? 'bg-indigo-600/20 text-indigo-300 border border-indigo-500/40'
                      : 'text-slate-300 hover:bg-slate-800'
                  }`}
                  onClick={() => loadDocument(cv.id)}
                >
                  <span className="flex items-center gap-2 truncate">
                    <LayoutGrid className="w-3.5 h-3.5 shrink-0" />
                    <span className="truncate">{cv.title}</span>
                  </span>
                  <button
                    type="button"
                    onClick={(e) => {
                      e.stopPropagation();
                      handleDelete(cv.id);
                    }}
                    className="opacity-0 group-hover:opacity-100 text-slate-400 hover:text-rose-400 p-0.5 cursor-pointer"
                    title="Excluir"
                  >
                    <Trash2 className="w-3.5 h-3.5" />
                  </button>
                </div>
              ))}
            </div>
          </div>
        </div>
      </aside>

      {/* Área principal */}
      <div className="flex-1 min-w-0">
        {!selectedDoc ? (
          <div className="bg-slate-900 border border-slate-800 rounded-xl p-10 text-center text-sm text-slate-400">
            Selecione um documento ou quadro visual na barra lateral, ou crie um novo.
          </div>
        ) : selectedDoc.doc_type === 'documento' ? (
          <DocumentEditor document={selectedDoc} onUpdated={handleUpdated} />
        ) : (
          <VisualCanvas
            document={selectedDoc}
            workspaceId={workspaceId}
            onUpdated={handleUpdated}
          />
        )}
      </div>
    </div>
  );
}
