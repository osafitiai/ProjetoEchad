-- Projeto Echad — Migração 0002: Melhorias de RH e Financeiro (MariaDB 11.8)
-- Charset: utf8mb4 / Collation: utf8mb4_unicode_ci / Engine: InnoDB

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS employee_leaves (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    employee_id UUID NOT NULL,
    leave_type ENUM('ferias', 'licenca_medica', 'folga', 'treinamento') NOT NULL DEFAULT 'ferias',
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    status ENUM('solicitado', 'aprovado', 'recusado') NOT NULL DEFAULT 'solicitado',
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_leaves_tenant (tenant_id),
    KEY idx_leaves_employee (employee_id),
    KEY idx_leaves_tenant_status (tenant_id, status),
    CONSTRAINT fk_leaves_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_leaves_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Índices compostos para relatórios rápidos de Planejamento e Financeiro
CREATE INDEX IF NOT EXISTS idx_tasks_tenant_department ON tasks (tenant_id, department_id);
CREATE INDEX IF NOT EXISTS idx_tasks_tenant_due_date ON tasks (tenant_id, due_date);

CREATE INDEX IF NOT EXISTS idx_financial_tenant_department ON financial_entries (tenant_id, department_id);
CREATE INDEX IF NOT EXISTS idx_financial_tenant_due_date ON financial_entries (tenant_id, due_date);
