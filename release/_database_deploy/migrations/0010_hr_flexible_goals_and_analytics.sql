-- Projeto Echad — Migração 0010: Módulo RH Metas & OKRs com Ciclos Flexíveis (Etapa 3)
-- Alvo: MariaDB 11.8 | Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS hr_goal_cycles (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    company_id UUID NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT NULL,
    start_date DATE NULL,
    end_date DATE NULL,
    status ENUM('rascunho', 'ativo', 'encerrado') NOT NULL DEFAULT 'ativo',
    created_by_user_id UUID NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_hr_cycles_tenant (tenant_id),
    CONSTRAINT fk_hr_cycles_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_hr_cycles_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE,
    CONSTRAINT fk_hr_cycles_user FOREIGN KEY (created_by_user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hr_goals (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    cycle_id UUID NULL,
    parent_goal_id UUID NULL,
    scope_level ENUM('holding', 'empresa', 'setor', 'individual') NOT NULL,
    company_id UUID NULL,
    department_id UUID NULL,
    owner_employee_id UUID NOT NULL,
    evaluator_employee_id UUID NULL,
    title VARCHAR(200) NOT NULL,
    description TEXT NULL,
    weight DECIMAL(5,2) NOT NULL DEFAULT 100.00,
    progress_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    health_status ENUM('no_prazo', 'em_atencao', 'critico', 'concluido') NOT NULL DEFAULT 'no_prazo',
    due_date DATE NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_goals_company_scope (company_id, scope_level),
    KEY idx_goals_owner (owner_employee_id),
    KEY idx_goals_cycle (cycle_id),
    CONSTRAINT fk_goals_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_goals_cycle FOREIGN KEY (cycle_id) REFERENCES hr_goal_cycles (id) ON DELETE SET NULL,
    CONSTRAINT fk_goals_parent FOREIGN KEY (parent_goal_id) REFERENCES hr_goals (id) ON DELETE SET NULL,
    CONSTRAINT fk_goals_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE,
    CONSTRAINT fk_goals_dept FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL,
    CONSTRAINT fk_goals_owner FOREIGN KEY (owner_employee_id) REFERENCES employees (id) ON DELETE RESTRICT,
    CONSTRAINT fk_goals_eval FOREIGN KEY (evaluator_employee_id) REFERENCES employees (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hr_goal_key_results (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    goal_id UUID NOT NULL,
    title VARCHAR(200) NOT NULL,
    metric_type ENUM('percentual', 'numerico', 'financeiro', 'binario', 'tarefas_planejamento') NOT NULL,
    start_value DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    target_value DECIMAL(14,2) NOT NULL,
    current_value DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    unit_label VARCHAR(30) NULL,
    linked_board_id UUID NULL,
    linked_task_id UUID NULL,
    progress_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_kr_goal (goal_id),
    CONSTRAINT fk_kr_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_kr_goal FOREIGN KEY (goal_id) REFERENCES hr_goals (id) ON DELETE CASCADE,
    CONSTRAINT fk_kr_board FOREIGN KEY (linked_board_id) REFERENCES boards (id) ON DELETE SET NULL,
    CONSTRAINT fk_kr_task FOREIGN KEY (linked_task_id) REFERENCES tasks (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hr_goal_checkins (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    key_result_id UUID NOT NULL,
    author_employee_id UUID NOT NULL,
    previous_value DECIMAL(14,2) NOT NULL,
    new_value DECIMAL(14,2) NOT NULL,
    health_status ENUM('no_prazo', 'em_atencao', 'critico', 'concluido') NOT NULL,
    comment TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_chk_kr (key_result_id),
    CONSTRAINT fk_chk_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_chk_kr FOREIGN KEY (key_result_id) REFERENCES hr_goal_key_results (id) ON DELETE CASCADE,
    CONSTRAINT fk_chk_author FOREIGN KEY (author_employee_id) REFERENCES employees (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
