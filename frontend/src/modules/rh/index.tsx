import { Users } from 'lucide-react';
import { ModuleSection } from '../../components/ModuleSection';

export function RhModule() {
  return (
    <ModuleSection
      title="Recursos Humanos"
      description="Gestão de colaboradores, departamentos, cargos e controle de acesso."
      endpoint="/api/rh/colaboradores"
      icon={Users}
    />
  );
}
