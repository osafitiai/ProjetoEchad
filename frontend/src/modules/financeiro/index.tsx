import { Wallet } from 'lucide-react';
import { ModuleSection } from '../../components/ModuleSection';

export function FinanceiroModule() {
  return (
    <ModuleSection
      title="Financeiro Integrado"
      description="Centros de custo, receitas, despesas, orçamentos por tarefa e alertas."
      endpoint="/api/financeiro/lancamentos"
      icon={Wallet}
    />
  );
}
