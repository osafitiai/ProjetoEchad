import { KanbanSquare } from 'lucide-react';
import { ModuleSection } from '../../components/ModuleSection';

export function PlanejamentoModule() {
  return (
    <ModuleSection
      title="Planejamento & Tarefas"
      description="Quadros dinâmicos, prazos, prioridades e acompanhamento por Smart Polling."
      endpoint="/api/planejamento/tarefas"
      icon={KanbanSquare}
    />
  );
}
