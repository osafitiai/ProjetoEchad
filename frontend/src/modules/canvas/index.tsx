import { Shapes } from 'lucide-react';
import { ModuleSection } from '../../components/ModuleSection';

export function CanvasModule() {
  return (
    <ModuleSection
      title="Quadros Visuais"
      description="Diagramas e fluxos colaborativos salvos em JSON no MySQL."
      endpoint="/api/canvas"
      icon={Shapes}
    />
  );
}
