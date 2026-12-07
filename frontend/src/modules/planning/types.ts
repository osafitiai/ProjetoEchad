export type TaskStatus = 'pendente' | 'em_andamento' | 'revisao' | 'concluido';
export type TaskPriority = 'baixa' | 'media' | 'alta' | 'urgente';

export interface Workspace {
  id: string;
  tenant_id: string;
  name: string;
  description: string | null;
  module_scope: string;
  created_at: string;
}

export interface Board {
  id: string;
  tenant_id: string;
  workspace_id: string;
  name: string;
  board_type: 'kanban' | 'tabela' | 'cronograma';
  created_at: string;
}

export interface TaskItem {
  id: string;
  tenant_id: string;
  board_id: string;
  department_id: string | null;
  assignee_id: string | null;
  title: string;
  description: string | null;
  status: TaskStatus;
  priority: TaskPriority;
  due_date: string | null;
  estimated_cost: string | number;
  position_order: number;
  created_at: string;
  updated_at: string;
  assignee_name?: string | null;
  department_name?: string | null;
  department_cost_center?: string | null;
}

export interface DepartmentLookup {
  id: string;
  name: string;
  cost_center_code: string;
}

export interface EmployeeLookup {
  id: string;
  full_name: string;
  role_title: string;
  department_id: string | null;
}

export interface PlanningLookups {
  departments: DepartmentLookup[];
  employees: EmployeeLookup[];
}

export const TASK_STATUS_CONFIG: Record<
  TaskStatus,
  { label: string; badgeClass: string; borderClass: string }
> = {
  pendente: {
    label: 'Pendente',
    badgeClass: 'bg-slate-700/80 text-slate-200 border-slate-600',
    borderClass: 'border-t-slate-500',
  },
  em_andamento: {
    label: 'Em Andamento',
    badgeClass: 'bg-amber-500/20 text-amber-300 border-amber-500/40',
    borderClass: 'border-t-amber-500',
  },
  revisao: {
    label: 'Revisão',
    badgeClass: 'bg-indigo-500/20 text-indigo-300 border-indigo-500/40',
    borderClass: 'border-t-indigo-500',
  },
  concluido: {
    label: 'Concluído',
    badgeClass: 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40',
    borderClass: 'border-t-emerald-500',
  },
};

export const TASK_PRIORITY_CONFIG: Record<
  TaskPriority,
  { label: string; badgeClass: string }
> = {
  baixa: { label: 'Baixa', badgeClass: 'bg-slate-800 text-slate-300' },
  media: { label: 'Média', badgeClass: 'bg-sky-500/20 text-sky-300' },
  alta: { label: 'Alta', badgeClass: 'bg-orange-500/20 text-orange-300' },
  urgente: { label: 'Urgente', badgeClass: 'bg-rose-500/20 text-rose-300' },
};

export const STATUS_ORDER: TaskStatus[] = ['pendente', 'em_andamento', 'revisao', 'concluido'];
