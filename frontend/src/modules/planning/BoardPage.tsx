import React, { useEffect, useMemo, useState } from 'react';
import {
  DndContext,
  DragEndEvent,
  PointerSensor,
  closestCorners,
  useDroppable,
  useSensor,
  useSensors,
} from '@dnd-kit/core';
import {
  SortableContext,
  useSortable,
  verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import {
  AlertTriangle,
  Calendar,
  Kanban,
  Plus,
  Table2,
  Trash2,
  X,
} from 'lucide-react';
import { api } from '../../services/api';
import {
  Board,
  PlanningLookups,
  STATUS_ORDER,
  TASK_PRIORITY_CONFIG,
  TASK_STATUS_CONFIG,
  TaskItem,
  TaskPriority,
  TaskStatus,
} from './types';

interface BoardPageProps {
  workspaceId: string;
}

function formatBRL(value: string | number): string {
  const num = Number(value || 0);
  return num.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

function isOverdue(dueDate: string | null, status: TaskStatus): boolean {
  if (!dueDate || status === 'concluido') return false;
  const today = new Date();
  today.setHours(0, 0, 0, 0);
  const due = new Date(`${dueDate}T00:00:00`);
  return due < today;
}

function KanbanColumn({
  status,
  tasks,
  onSelectTask,
}: {
  status: TaskStatus;
  tasks: TaskItem[];
  onSelectTask: (task: TaskItem) => void;
}) {
  const { setNodeRef, isOver } = useDroppable({ id: `col-${status}` });
  const cfg = TASK_STATUS_CONFIG[status];

  return (
    <div
      ref={setNodeRef}
      className={`bg-slate-900/90 border border-slate-800 border-t-4 ${cfg.borderClass} rounded-xl p-3 flex flex-col min-h-[420px] transition-colors ${
        isOver ? 'ring-2 ring-indigo-500/60' : ''
      }`}
    >
      <div className="flex items-center justify-between mb-3 px-1">
        <span className="text-sm font-semibold text-slate-200">{cfg.label}</span>
        <span className="text-xs px-2 py-0.5 rounded-full bg-slate-800 text-slate-300">
          {tasks.length}
        </span>
      </div>

      <SortableContext items={tasks.map((t) => t.id)} strategy={verticalListSortingStrategy}>
        <div className="space-y-2.5 flex-1">
          {tasks.map((task) => (
            <SortableTaskCard key={task.id} task={task} onClick={() => onSelectTask(task)} />
          ))}
        </div>
      </SortableContext>
    </div>
  );
}

function SortableTaskCard({
  task,
  onClick,
}: {
  task: TaskItem;
  onClick: () => void;
}) {
  const { attributes, listeners, setNodeRef, transform, transition, isDragging } = useSortable({
    id: task.id,
  });

  const style: React.CSSProperties = {
    transform: CSS.Transform.toString(transform),
    transition,
    opacity: isDragging ? 0.5 : 1,
  };

  const overdue = isOverdue(task.due_date, task.status);
  const priorityCfg = TASK_PRIORITY_CONFIG[task.priority] || TASK_PRIORITY_CONFIG.media;

  return (
    <div
      ref={setNodeRef}
      style={style}
      {...attributes}
      {...listeners}
      onClick={onClick}
      className="bg-slate-950 border border-slate-800 hover:border-indigo-500/50 rounded-lg p-3 cursor-pointer shadow-sm space-y-2"
    >
      <div className="flex items-start justify-between gap-2">
        <p className="text-sm font-medium text-slate-100 leading-snug">{task.title}</p>
      </div>

      <div className="flex flex-wrap items-center gap-1.5">
        <span className={`text-[11px] px-2 py-0.5 rounded-md font-medium ${priorityCfg.badgeClass}`}>
          {priorityCfg.label}
        </span>
        {task.department_name && (
          <span className="text-[11px] px-2 py-0.5 rounded-md bg-slate-800 text-slate-300">
            {task.department_name}
          </span>
        )}
      </div>

      <div className="flex items-center justify-between text-xs text-slate-400 pt-1 border-t border-slate-800/80">
        <span className="truncate max-w-[120px]">{task.assignee_name || 'Sem responsável'}</span>
        {task.due_date && (
          <span className={`flex items-center gap-1 ${overdue ? 'text-rose-400 font-medium' : ''}`}>
            {overdue && <AlertTriangle className="w-3 h-3" />}
            <Calendar className="w-3 h-3" />
            {task.due_date}
          </span>
        )}
      </div>
    </div>
  );
}

export function BoardPage({ workspaceId }: BoardPageProps) {
  const [boards, setBoards] = useState<Board[]>([]);
  const [selectedBoardId, setSelectedBoardId] = useState<string>('');
  const [tasks, setTasks] = useState<TaskItem[]>([]);
  const [lookups, setLookups] = useState<PlanningLookups>({ departments: [], employees: [] });
  const [viewMode, setViewMode] = useState<'tabela' | 'kanban'>('tabela');
  const [loading, setLoading] = useState(false);

  const [newBoardName, setNewBoardName] = useState('');
  const [creatingBoard, setCreatingBoard] = useState(false);
  const [quickTitles, setQuickTitles] = useState<Record<TaskStatus, string>>({
    pendente: '',
    em_andamento: '',
    revisao: '',
    concluido: '',
  });

  const [drawerTask, setDrawerTask] = useState<TaskItem | null>(null);
  const [drawerDesc, setDrawerDesc] = useState('');
  const [drawerCost, setDrawerCost] = useState('0');
  const [savingDrawer, setSavingDrawer] = useState(false);

  const sensors = useSensors(useSensor(PointerSensor, { activationConstraint: { distance: 6 } }));

  useEffect(() => {
    api.get<{ ok: boolean; data: PlanningLookups }>('/planning/lookups').then((res) => {
      if (res.data.ok) setLookups(res.data.data);
    });
  }, []);

  useEffect(() => {
    if (!workspaceId) return;
    setLoading(true);
    api
      .get<{ ok: boolean; data: Board[] }>(`/workspaces/${workspaceId}/boards`)
      .then((res) => {
        const list = res.data.data || [];
        setBoards(list);
        setSelectedBoardId(list[0]?.id || '');
      })
      .finally(() => setLoading(false));
  }, [workspaceId]);

  useEffect(() => {
    if (!selectedBoardId) {
      setTasks([]);
      return;
    }
    setLoading(true);
    api
      .get<{ ok: boolean; data: TaskItem[] }>(`/boards/${selectedBoardId}/tasks`)
      .then((res) => setTasks(res.data.data || []))
      .finally(() => setLoading(false));
  }, [selectedBoardId]);

  const tasksByStatus = useMemo(() => {
    const grouped: Record<TaskStatus, TaskItem[]> = {
      pendente: [],
      em_andamento: [],
      revisao: [],
      concluido: [],
    };
    for (const t of tasks) {
      if (grouped[t.status]) {
        grouped[t.status].push(t);
      } else {
        grouped.pendente.push(t);
      }
    }
    return grouped;
  }, [tasks]);

  async function handleCreateBoard(e: React.FormEvent) {
    e.preventDefault();
    if (!newBoardName.trim() || !workspaceId) return;
    setCreatingBoard(true);
    try {
      const res = await api.post<{ ok: boolean; data: Board }>('/boards', {
        workspace_id: workspaceId,
        name: newBoardName.trim(),
        board_type: viewMode,
      });
      const created = res.data.data;
      setBoards((prev) => [...prev, created]);
      setSelectedBoardId(created.id);
      setNewBoardName('');
    } finally {
      setCreatingBoard(false);
    }
  }

  async function handleQuickAdd(status: TaskStatus) {
    const title = quickTitles[status].trim();
    if (!title || !selectedBoardId) return;

    const res = await api.post<{ ok: boolean; data: TaskItem }>('/tasks', {
      board_id: selectedBoardId,
      title,
      status,
      priority: 'media',
      position_order: tasksByStatus[status].length,
    });

    setTasks((prev) => [...prev, res.data.data]);
    setQuickTitles((prev) => ({ ...prev, [status]: '' }));
  }

  async function patchTask(taskId: string, payload: Partial<TaskItem>) {
    setTasks((prev) =>
      prev.map((t) => (t.id === taskId ? { ...t, ...payload } : t))
    );
    try {
      const res = await api.patch<{ ok: boolean; data: TaskItem }>(`/tasks/${taskId}`, payload);
      setTasks((prev) => prev.map((t) => (t.id === taskId ? res.data.data : t)));
    } catch {
      // Em caso de erro, recarrega do servidor
      if (selectedBoardId) {
        const res = await api.get<{ ok: boolean; data: TaskItem[] }>(`/boards/${selectedBoardId}/tasks`);
        setTasks(res.data.data || []);
      }
    }
  }

  function cycleStatus(task: TaskItem) {
    const idx = STATUS_ORDER.indexOf(task.status);
    const nextStatus = STATUS_ORDER[(idx + 1) % STATUS_ORDER.length];
    patchTask(task.id, { status: nextStatus });
  }

  function handleDragEnd(event: DragEndEvent) {
    const { active, over } = event;
    if (!over) return;

    const activeId = String(active.id);
    const overId = String(over.id);

    const activeTask = tasks.find((t) => t.id === activeId);
    if (!activeTask) return;

    let targetStatus: TaskStatus = activeTask.status;
    if (overId.startsWith('col-')) {
      targetStatus = overId.replace('col-', '') as TaskStatus;
    } else {
      const overTask = tasks.find((t) => t.id === overId);
      if (overTask) targetStatus = overTask.status;
    }

    const targetList = tasksByStatus[targetStatus].filter((t) => t.id !== activeId);
    const newOrder = targetList.length;

    if (activeTask.status !== targetStatus || activeTask.position_order !== newOrder) {
      patchTask(activeId, { status: targetStatus, position_order: newOrder });
    }
  }

  function openDrawer(task: TaskItem) {
    setDrawerTask(task);
    setDrawerDesc(task.description || '');
    setDrawerCost(String(task.estimated_cost ?? 0));
  }

  async function saveDrawer() {
    if (!drawerTask) return;
    setSavingDrawer(true);
    try {
      await patchTask(drawerTask.id, {
        description: drawerDesc,
        estimated_cost: Number(drawerCost || 0),
      });
      setDrawerTask(null);
    } finally {
      setSavingDrawer(false);
    }
  }

  async function deleteDrawerTask() {
    if (!drawerTask) return;
    const id = drawerTask.id;
    setTasks((prev) => prev.filter((t) => t.id !== id));
    setDrawerTask(null);
    await api.delete(`/tasks/${id}`);
  }

  return (
    <div className="space-y-5">
      {/* Barra superior do módulo */}
      <div className="flex flex-wrap items-center justify-between gap-4 bg-slate-900 border border-slate-800 rounded-xl p-4">
        <div className="flex flex-wrap items-center gap-3">
          <select
            value={selectedBoardId}
            onChange={(e) => setSelectedBoardId(e.target.value)}
            aria-label="Selecionar Quadro"
            className="bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
          >
            {boards.length === 0 && <option value="">Nenhum quadro neste workspace</option>}
            {boards.map((b) => (
              <option key={b.id} value={b.id}>
                {b.name}
              </option>
            ))}
          </select>

          <form onSubmit={handleCreateBoard} className="flex items-center gap-2">
            <input
              type="text"
              value={newBoardName}
              onChange={(e) => setNewBoardName(e.target.value)}
              placeholder="Novo quadro..."
              className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-1.5 text-sm text-slate-100 placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500"
            />
            <button
              type="submit"
              disabled={creatingBoard || !newBoardName.trim()}
              className="inline-flex items-center gap-1.5 bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-white text-xs font-medium px-3 py-2 rounded-lg cursor-pointer"
            >
              <Plus className="w-3.5 h-3.5" />
              Criar Quadro
            </button>
          </form>
        </div>

        <div className="flex items-center bg-slate-950 border border-slate-800 rounded-lg p-1">
          <button
            type="button"
            onClick={() => setViewMode('tabela')}
            className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-medium transition-colors cursor-pointer ${
              viewMode === 'tabela' ? 'bg-indigo-600 text-white' : 'text-slate-400 hover:text-white'
            }`}
          >
            <Table2 className="w-4 h-4" />
            Tabela
          </button>
          <button
            type="button"
            onClick={() => setViewMode('kanban')}
            className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-medium transition-colors cursor-pointer ${
              viewMode === 'kanban' ? 'bg-indigo-600 text-white' : 'text-slate-400 hover:text-white'
            }`}
          >
            <Kanban className="w-4 h-4" />
            Kanban
          </button>
        </div>
      </div>

      {loading && (
        <div className="text-sm text-slate-400 py-4">Carregando tarefas do quadro...</div>
      )}

      {/* Visão Tabela (Estilo Monday) */}
      {!loading && selectedBoardId && viewMode === 'tabela' && (
        <div className="space-y-6">
          {STATUS_ORDER.map((status) => {
            const cfg = TASK_STATUS_CONFIG[status];
            const groupTasks = tasksByStatus[status];

            return (
              <div
                key={status}
                className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden"
              >
                <div className="px-4 py-3 border-b border-slate-800 flex items-center justify-between bg-slate-900/80">
                  <div className="flex items-center gap-2.5">
                    <span className={`text-xs px-2.5 py-1 rounded-md border font-medium ${cfg.badgeClass}`}>
                      {cfg.label}
                    </span>
                    <span className="text-xs text-slate-400">{groupTasks.length} tarefas</span>
                  </div>
                </div>

                <div className="overflow-x-auto">
                  <table className="w-full text-left border-collapse text-sm">
                    <thead>
                      <tr className="border-b border-slate-800 text-xs text-slate-400 bg-slate-950/40">
                        <th className="py-2.5 px-4 font-medium">Título</th>
                        <th className="py-2.5 px-3 font-medium">Responsável</th>
                        <th className="py-2.5 px-3 font-medium">Departamento</th>
                        <th className="py-2.5 px-3 font-medium">Status</th>
                        <th className="py-2.5 px-3 font-medium">Prioridade</th>
                        <th className="py-2.5 px-3 font-medium">Prazo</th>
                        <th className="py-2.5 px-4 font-medium text-right">Orçamento</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-800/70">
                      {groupTasks.map((task) => {
                        const overdue = isOverdue(task.due_date, task.status);
                        const statusCfg = TASK_STATUS_CONFIG[task.status] || TASK_STATUS_CONFIG.pendente;
                        const prioCfg = TASK_PRIORITY_CONFIG[task.priority] || TASK_PRIORITY_CONFIG.media;

                        return (
                          <tr key={task.id} className="hover:bg-slate-800/30 transition-colors">
                            <td className="py-2.5 px-4">
                              <button
                                type="button"
                                onClick={() => openDrawer(task)}
                                className="text-left font-medium text-slate-100 hover:text-indigo-400 cursor-pointer"
                              >
                                {task.title}
                              </button>
                            </td>
                            <td className="py-2.5 px-3">
                              <select
                                value={task.assignee_id || ''}
                                onChange={(e) =>
                                  patchTask(task.id, { assignee_id: e.target.value || null })
                                }
                                className="bg-slate-950 border border-slate-800 rounded px-2 py-1 text-xs text-slate-200"
                              >
                                <option value="">Sem responsável</option>
                                {lookups.employees.map((emp) => (
                                  <option key={emp.id} value={emp.id}>
                                    {emp.full_name}
                                  </option>
                                ))}
                              </select>
                            </td>
                            <td className="py-2.5 px-3">
                              <select
                                value={task.department_id || ''}
                                onChange={(e) =>
                                  patchTask(task.id, { department_id: e.target.value || null })
                                }
                                className="bg-slate-950 border border-slate-800 rounded px-2 py-1 text-xs text-slate-200"
                              >
                                <option value="">Sem depto.</option>
                                {lookups.departments.map((dep) => (
                                  <option key={dep.id} value={dep.id}>
                                    {dep.name}
                                  </option>
                                ))}
                              </select>
                            </td>
                            <td className="py-2.5 px-3">
                              <button
                                type="button"
                                onClick={() => cycleStatus(task)}
                                title="Clique para alterar o status"
                                className={`text-xs px-2.5 py-1 rounded-md border font-medium cursor-pointer ${statusCfg.badgeClass}`}
                              >
                                {statusCfg.label}
                              </button>
                            </td>
                            <td className="py-2.5 px-3">
                              <select
                                value={task.priority}
                                onChange={(e) =>
                                  patchTask(task.id, { priority: e.target.value as TaskPriority })
                                }
                                className={`rounded px-2 py-1 text-xs font-medium border border-slate-800 ${prioCfg.badgeClass}`}
                              >
                                {Object.entries(TASK_PRIORITY_CONFIG).map(([key, val]) => (
                                  <option key={key} value={key} className="bg-slate-900 text-slate-100">
                                    {val.label}
                                  </option>
                                ))}
                              </select>
                            </td>
                            <td className="py-2.5 px-3">
                              <div className="flex items-center gap-1.5">
                                <input
                                  type="date"
                                  value={task.due_date || ''}
                                  onChange={(e) =>
                                    patchTask(task.id, { due_date: e.target.value || null })
                                  }
                                  className={`bg-slate-950 border rounded px-2 py-1 text-xs ${
                                    overdue
                                      ? 'border-rose-500/60 text-rose-400'
                                      : 'border-slate-800 text-slate-200'
                                  }`}
                                />
                                {overdue && (
                                  <span title="Tarefa atrasada">
                                    <AlertTriangle className="w-4 h-4 text-rose-400" />
                                  </span>
                                )}
                              </div>
                            </td>
                            <td className="py-2.5 px-4 text-right text-xs font-medium text-slate-200">
                              {formatBRL(task.estimated_cost)}
                            </td>
                          </tr>
                        );
                      })}

                      {/* Linha rápida "+ Adicionar tarefa" */}
                      <tr className="bg-slate-950/30">
                        <td colSpan={7} className="py-2 px-4">
                          <div className="flex items-center gap-2">
                            <input
                              type="text"
                              value={quickTitles[status]}
                              onChange={(e) =>
                                setQuickTitles((prev) => ({ ...prev, [status]: e.target.value }))
                              }
                              onKeyDown={(e) => {
                                if (e.key === 'Enter') {
                                  e.preventDefault();
                                  handleQuickAdd(status);
                                }
                              }}
                              placeholder="+ Adicionar tarefa neste grupo..."
                              className="flex-1 bg-transparent text-sm text-slate-200 placeholder-slate-500 focus:outline-none"
                            />
                            {quickTitles[status].trim() && (
                              <button
                                type="button"
                                onClick={() => handleQuickAdd(status)}
                                className="text-xs bg-indigo-600 hover:bg-indigo-500 text-white px-3 py-1 rounded-md cursor-pointer"
                              >
                                Adicionar
                              </button>
                            )}
                          </div>
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            );
          })}
        </div>
      )}

      {/* Visão Kanban */}
      {!loading && selectedBoardId && viewMode === 'kanban' && (
        <DndContext sensors={sensors} collisionDetection={closestCorners} onDragEnd={handleDragEnd}>
          <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
            {STATUS_ORDER.map((status) => (
              <KanbanColumn
                key={status}
                status={status}
                tasks={tasksByStatus[status]}
                onSelectTask={openDrawer}
              />
            ))}
          </div>
        </DndContext>
      )}

      {/* Drawer lateral direito */}
      {drawerTask && (
        <div className="fixed inset-0 z-50 flex justify-end bg-black/60">
          <div className="w-full max-w-md bg-slate-900 border-l border-slate-800 h-full p-6 flex flex-col justify-between shadow-2xl">
            <div className="space-y-5 overflow-y-auto">
              <div className="flex items-start justify-between gap-3">
                <div>
                  <span className="text-xs text-indigo-400 font-medium">Detalhes da Tarefa</span>
                  <h3 className="text-lg font-semibold text-slate-100 mt-0.5">
                    {drawerTask.title}
                  </h3>
                </div>
                <button
                  type="button"
                  onClick={() => setDrawerTask(null)}
                  className="p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 cursor-pointer"
                >
                  <X className="w-5 h-5" />
                </button>
              </div>

              <div>
                <label className="block text-xs font-medium text-slate-400 mb-1.5">
                  Descrição detalhada
                </label>
                <textarea
                  rows={5}
                  value={drawerDesc}
                  onChange={(e) => setDrawerDesc(e.target.value)}
                  placeholder="Descreva os detalhes, critérios de aceite ou observações..."
                  className="w-full bg-slate-950 border border-slate-800 rounded-lg p-3 text-sm text-slate-100 placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                />
              </div>

              <div>
                <label className="block text-xs font-medium text-slate-400 mb-1.5">
                  Orçamento / Custo Estimado (R$)
                </label>
                <input
                  type="number"
                  step="0.01"
                  min="0"
                  value={drawerCost}
                  onChange={(e) => setDrawerCost(e.target.value)}
                  className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-sm text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                />
              </div>
            </div>

            <div className="pt-4 border-t border-slate-800 flex items-center justify-between gap-3">
              <button
                type="button"
                onClick={deleteDrawerTask}
                className="inline-flex items-center gap-1.5 text-sm text-rose-400 hover:text-rose-300 px-3 py-2 rounded-lg hover:bg-rose-950/40 cursor-pointer"
              >
                <Trash2 className="w-4 h-4" />
                Excluir
              </button>

              <div className="flex items-center gap-2">
                <button
                  type="button"
                  onClick={() => setDrawerTask(null)}
                  className="px-4 py-2 text-sm text-slate-300 hover:text-white rounded-lg hover:bg-slate-800 cursor-pointer"
                >
                  Cancelar
                </button>
                <button
                  type="button"
                  disabled={savingDrawer}
                  onClick={saveDrawer}
                  className="px-4 py-2 text-sm font-medium bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-white rounded-lg cursor-pointer"
                >
                  {savingDrawer ? 'Salvando...' : 'Salvar'}
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
