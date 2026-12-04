import { FileText } from 'lucide-react';
import { ModuleSection } from '../../components/ModuleSection';

export function DocsModule() {
  return (
    <ModuleSection
      title="Documentação Corporativa"
      description="Documentos estruturados em blocos JSON com versionamento."
      endpoint="/api/docs"
      icon={FileText}
    />
  );
}
