import React, { useCallback, useEffect, useRef, useState } from 'react';
import {
  Background,
  BackgroundVariant,
  Connection,
  Controls,
  Edge,
  MiniMap,
  Node,
  NodeProps,
  ReactFlow,
  addEdge,
  useEdgesState,
  useNodesState,
} from '@xyflow/react';
import '@xyflow/react/dist/style.css';
import { CheckCircle2, KanbanSquare, StickyNote, Type, Square, X } from 'lucide-react';
import { api } from '../../services/api';
import { Board } from '../planning/types';
import { DocumentItem } from './types';

interface VisualCanvasProps {
  document: DocumentItem;
  workspaceId: string;
  onUpdated: (doc: DocumentItem) => void;
}

type PostItColor = 'yellow' | 'blue' | 'green' | 'pink';

interface CanvasNodeData extends Record<string, unknown> {
  kind: 'postit' | 'card' | 'text';
  label: string;
  color?: PostItColor;
  linkedTaskId?: string;
}

const POSTIT_STYLES: Record<PostItColor, string> = {
  yellow: 'bg-amber-200 text-slate-900 border-amber-300',
  blue: 'bg-sky-200 text-slate-900 border-sky-300',
  green: 'bg-emerald-200 text-slate-900 border-emerald-300',
  pink: 'bg-rose-200 text-slate-900 border-rose-300',
};

function EchadCanvasNode({ data, selected }: NodeProps<Node<CanvasNodeData>>) {
  const kind = data.kind || 'postit';
  const colorClass = POSTIT_STYLES[data.color || 'yellow'];

  if (kind === 'text') {
    return (
      <div
        className={`px-3 py-2 rounded-lg text-sm font-medium text-slate-100 bg-transparent border ${
          selected ? 'border-indigo-400' : 'border-transparent hover:border-slate-700'
        } min-w-[140px]`}
      >
        {data.label || 'Texto livre'}
      </div>
    );
  }

  if (kind === 'card') {
    return (
      <div
        className={`w-56 rounded-xl p-3 bg-slate-900 border shadow-lg text-slate-100 ${
          selected ? 'border-indigo-400 ring-2 ring-indigo-500/40' : 'border-slate-700'
        }`}
      >
        <div className="text-[10px] uppercase tracking-wider text-indigo-400 font-semibold mb-1">
          Card de Processo
        </div>
        <div className="text-sm font-medium leading-snug">{data.label}</div>
        {data.linkedTaskId && (
          <div className="mt-2 inline-flex items-center gap-1 text-[11px] text-emerald-400 bg-emerald-950/60 border border-emerald-800 px-2 py-0.5 rounded-full">
            <CheckCircle2 className="w-3 h-3" />
            Vinculado à Tarefa
          </div>
        )}
      </div>
    );
  }

  return (
    <div
      className={`w-48 min-h-[110px] rounded-lg p-3 border shadow-md flex flex-col justify-between ${colorClass} ${
        selected ? 'ring-2 ring-indigo-500' : ''
      }`}
    >
      <div className="text-sm font-medium leading-snug whitespace-pre-wrap">{data.label}</div>
      {data.linkedTaskId && (
        <div className="mt-2 inline-flex items-center gap-1 text-[11px] text-emerald-900 bg-emerald-300/70 px-2 py-0.5 rounded-full w-fit font-medium">
          <CheckCircle2 className="w-3 h-3" />
          Vinculado à Tarefa
        </div>
      )}
    </div>
  );
}

const nodeTypes = { echadNode: EchadCanvasNode };

export function VisualCanvas({ document, workspaceId, onUpdated }: VisualCanvasProps) {
  const [title, setTitle] = useState(document.title);
  const [nodes, setNodes, onNodesChange] = useNodesState<Node<CanvasNodeData>>([]);
  const [edges, setEdges, onEdgesChange] = useEdgesState<Edge>([]);
  const [selectedNodeId, setSelectedNodeId] = useState<string | null>(null);
  const [saveState, setSaveState] = useState<'idle' | 'saving' | 'saved'>('idle');

  const [boards, setBoards] = useState<Board[]>([]);
  const [convertModalOpen, setConvertModalOpen] = useState(false);
  const [targetBoardId, setTargetBoardId] = useState('');
  const [converting, setConverting] = useState(false);

  const debounceRef = useRef<number | null>(null);
  const updatedAtRef = useRef<string>(document.updated_at);

  useEffect(() => {
    setTitle(document.title);
    updatedAtRef.current = document.updated_at;
    try {
      const parsed = JSON.parse(document.content_json || '{}');
      setNodes(Array.isArray(parsed.nodes) ? parsed.nodes : []);
      setEdges(Array.isArray(parsed.edges) ? parsed.edges : []);
    } catch {
      setNodes([]);
      setEdges([]);
    }
    setSelectedNodeId(null);
  }, [document.id]);

  useEffect(() => {
    if (!workspaceId) return;
    api.get<{ ok: boolean; data: Board[] }>(`/workspaces/${workspaceId}/boards`).then((res) => {
      const list = res.data.data || [];
      setBoards(list);
      setTargetBoardId(list[0]?.id || '');
    });
  }, [workspaceId]);

  const scheduleSave = useCallback(
    (nextTitle: string, nextNodes: Node<CanvasNodeData>[], nextEdges: Edge[]) => {
      if (debounceRef.current) window.clearTimeout(debounceRef.current);
      setSaveState('saving');
      debounceRef.current = window.setTimeout(async () => {
        const res = await api.put<{ ok: boolean; data: DocumentItem }>(`/documents/${document.id}`, {
          title: nextTitle.trim() || 'Quadro Visual',
          content_json: JSON.stringify({ nodes: nextNodes, edges: nextEdges }),
          updated_at: updatedAtRef.current,
        });
        if (res.data.ok) {
          updatedAtRef.current = res.data.data.updated_at;
          onUpdated(res.data.data);
          setSaveState('saved');
        }
      }, 1500);
    },
    [document.id, onUpdated]
  );

  const onConnect = useCallback(
    (connection: Connection) => {
      setEdges((eds) => {
        const next = addEdge({ ...connection, animated: true }, eds);
        scheduleSave(title, nodes, next);
        return next;
      });
    },
    [nodes, scheduleSave, setEdges, title]
  );

  function addNode(kind: 'postit' | 'card' | 'text', color: PostItColor = 'yellow') {
    const labelPrompt =
      kind === 'postit'
        ? 'Nova ideia...'
        : kind === 'card'
        ? 'Novo processo / etapa'
        : 'Texto livre';

    const newNode: Node<CanvasNodeData> = {
      id: `n-${Date.now()}`,
      type: 'echadNode',
      position: { x: 120 + Math.random() * 220, y: 100 + Math.random() * 180 },
      data: { kind, label: labelPrompt, color },
    };

    const nextNodes = [...nodes, newNode];
    setNodes(nextNodes);
    scheduleSave(title, nextNodes, edges);
  }

  const selectedNode = nodes.find((n) => n.id === selectedNodeId) || null;

  function updateSelectedLabel(newLabel: string) {
    if (!selectedNode) return;
    const nextNodes = nodes.map((n) =>
      n.id === selectedNode.id ? { ...n, data: { ...n.data, label: newLabel } } : n
    );
    setNodes(nextNodes);
    scheduleSave(title, nextNodes, edges);
  }

  async function handleConvertToTask(e: React.FormEvent) {
    e.preventDefault();
    if (!selectedNode || !targetBoardId) return;
    setConverting(true);
    try {
      const res = await api.post<{ ok: boolean; data: { id: string } }>('/tasks', {
        board_id: targetBoardId,
        title: selectedNode.data.label || 'Tarefa do Canvas',
        status: 'pendente',
        priority: 'media',
      });

      const taskId = res.data.data.id;
      const nextNodes = nodes.map((n) =>
        n.id === selectedNode.id ? { ...n, data: { ...n.data, linkedTaskId: taskId } } : n
      );
      setNodes(nextNodes);
      scheduleSave(title, nextNodes, edges);
      setConvertModalOpen(false);
    } finally {
      setConverting(false);
    }
  }

  return (
    <div className="bg-slate-900 border border-slate-800 rounded-xl flex flex-col h-[calc(100vh-140px)] overflow-hidden">
      {/* Barra superior */}
      <div className="px-4 py-2.5 border-b border-slate-800 flex flex-wrap items-center justify-between gap-3 bg-slate-950/40">
        <div className="flex flex-wrap items-center gap-2">
          <input
            type="text"
            value={title}
            onChange={(e) => {
              setTitle(e.target.value);
              scheduleSave(e.target.value, nodes, edges);
            }}
            className="bg-transparent text-sm font-semibold text-slate-100 focus:outline-none border-b border-transparent focus:border-indigo-500 px-1"
          />
          <div className="w-px h-5 bg-slate-800 mx-1" />
          <button
            type="button"
            onClick={() => addNode('postit', 'yellow')}
            className="inline-flex items-center gap-1 text-xs px-2.5 py-1.5 rounded-lg bg-amber-500/20 text-amber-300 hover:bg-amber-500/30 cursor-pointer"
          >
            <StickyNote className="w-3.5 h-3.5" />
            Post-it
          </button>
          <button
            type="button"
            onClick={() => addNode('postit', 'blue')}
            className="text-xs px-2 py-1.5 rounded-lg bg-sky-500/20 text-sky-300 hover:bg-sky-500/30 cursor-pointer"
          >
            Azul
          </button>
          <button
            type="button"
            onClick={() => addNode('postit', 'green')}
            className="text-xs px-2 py-1.5 rounded-lg bg-emerald-500/20 text-emerald-300 hover:bg-emerald-500/30 cursor-pointer"
          >
            Verde
          </button>
          <button
            type="button"
            onClick={() => addNode('postit', 'pink')}
            className="text-xs px-2 py-1.5 rounded-lg bg-rose-500/20 text-rose-300 hover:bg-rose-500/30 cursor-pointer"
          >
            Rosa
          </button>
          <button
            type="button"
            onClick={() => addNode('card')}
            className="inline-flex items-center gap-1 text-xs px-2.5 py-1.5 rounded-lg bg-indigo-500/20 text-indigo-300 hover:bg-indigo-500/30 cursor-pointer"
          >
            <Square className="w-3.5 h-3.5" />
            Card
          </button>
          <button
            type="button"
            onClick={() => addNode('text')}
            className="inline-flex items-center gap-1 text-xs px-2.5 py-1.5 rounded-lg bg-slate-800 text-slate-300 hover:bg-slate-700 cursor-pointer"
          >
            <Type className="w-3.5 h-3.5" />
            Texto
          </button>
        </div>

        <div className="flex items-center gap-3">
          {selectedNode && (selectedNode.data.kind === 'postit' || selectedNode.data.kind === 'card') && (
            <button
              type="button"
              onClick={() => setConvertModalOpen(true)}
              className="inline-flex items-center gap-1.5 text-xs font-medium px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white cursor-pointer"
            >
              <KanbanSquare className="w-3.5 h-3.5" />
              Converter em Tarefa
            </button>
          )}
          <span className="text-xs text-slate-400">
            {saveState === 'saving' ? 'Salvando...' : saveState === 'saved' ? 'Salvo agora' : ''}
          </span>
        </div>
      </div>

      {/* Edição rápida do nó selecionado */}
      {selectedNode && (
        <div className="px-4 py-2 border-b border-slate-800 bg-slate-900 flex items-center gap-3">
          <span className="text-xs text-slate-400">Texto do item:</span>
          <input
            type="text"
            value={selectedNode.data.label}
            onChange={(e) => updateSelectedLabel(e.target.value)}
            className="flex-1 bg-slate-950 border border-slate-800 rounded px-2.5 py-1 text-xs text-slate-100 focus:outline-none focus:ring-1 focus:ring-indigo-500"
          />
        </div>
      )}

      {/* Área React Flow */}
      <div className="flex-1 relative">
        <ReactFlow
          nodes={nodes}
          edges={edges}
          nodeTypes={nodeTypes}
          onNodesChange={(changes) => {
            onNodesChange(changes);
            scheduleSave(title, nodes, edges);
          }}
          onEdgesChange={(changes) => {
            onEdgesChange(changes);
            scheduleSave(title, nodes, edges);
          }}
          onConnect={onConnect}
          onNodeClick={(_, node) => setSelectedNodeId(node.id)}
          onPaneClick={() => setSelectedNodeId(null)}
          fitView
        >
          <Background variant={BackgroundVariant.Dots} gap={18} size={1} color="#334155" />
          <Controls />
          <MiniMap nodeStrokeWidth={3} pannable zoomable />
        </ReactFlow>
      </div>

      {/* Mini-modal Converter em Tarefa */}
      {convertModalOpen && selectedNode && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
          <form
            onSubmit={handleConvertToTask}
            className="w-full max-w-sm bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-4 shadow-2xl"
          >
            <div className="flex items-center justify-between">
              <h4 className="text-sm font-semibold text-slate-100">Converter em Tarefa</h4>
              <button
                type="button"
                onClick={() => setConvertModalOpen(false)}
                className="text-slate-400 hover:text-white cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <p className="text-xs text-slate-400">
              Item: <span className="text-slate-200 font-medium">{selectedNode.data.label}</span>
            </p>

            <div>
              <label className="block text-xs text-slate-400 mb-1.5">Quadro de destino</label>
              <select
                value={targetBoardId}
                onChange={(e) => setTargetBoardId(e.target.value)}
                required
                className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-sm text-slate-100"
              >
                {boards.length === 0 && <option value="">Nenhum quadro disponível</option>}
                {boards.map((b) => (
                  <option key={b.id} value={b.id}>
                    {b.name}
                  </option>
                ))}
              </select>
            </div>

            <div className="flex justify-end gap-2 pt-2">
              <button
                type="button"
                onClick={() => setConvertModalOpen(false)}
                className="px-3 py-1.5 text-xs text-slate-300 hover:text-white rounded-lg hover:bg-slate-800 cursor-pointer"
              >
                Cancelar
              </button>
              <button
                type="submit"
                disabled={converting || !targetBoardId}
                className="px-3 py-1.5 text-xs font-medium bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-white rounded-lg cursor-pointer"
              >
                {converting ? 'Criando...' : 'Criar Tarefa'}
              </button>
            </div>
          </form>
        </div>
      )}
    </div>
  );
}
