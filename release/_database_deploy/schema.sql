-- Projeto Echad — Schema MariaDB 11.8
-- Charset: utf8mb4 / Collation: utf8mb4_unicode_ci / Engine: InnoDB

SET NAMES utf8mb4;
SET time_zone = '-03:00';

CREATE TABLE IF NOT EXISTS tenants (
    id UUID NOT NULL DEFAULT UUID(),
    name VARCHAR(150) NOT NULL,
    slug VARCHAR(100) NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tenants_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role_code VARCHAR(50) NOT NULL DEFAULT 'USER',
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_tenant_email (tenant_id, email),
    KEY idx_users_tenant (tenant_id),
    CONSTRAINT fk_users_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS departments (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    name VARCHAR(120) NOT NULL,
    cost_center_code VARCHAR(50) NOT NULL,
    budget_limit DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_departments_tenant_code (tenant_id, cost_center_code),
    KEY idx_departments_tenant (tenant_id),
    CONSTRAINT fk_departments_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS employees (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    user_id UUID NULL,
    department_id UUID NULL,
    full_name VARCHAR(150) NOT NULL,
    role_title VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL,
    hire_date DATE NULL,
    status ENUM('ativo', 'afastado', 'desligado') NOT NULL DEFAULT 'ativo',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_employees_tenant_email (tenant_id, email),
    KEY idx_employees_tenant (tenant_id),
    KEY idx_employees_user (user_id),
    KEY idx_employees_department (department_id),
    CONSTRAINT fk_employees_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_employees_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_employees_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS workspaces (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    name VARCHAR(150) NOT NULL,
    description TEXT NULL,
    module_scope ENUM('geral', 'rh', 'planejamento', 'financeiro', 'docs', 'canvas') NOT NULL DEFAULT 'geral',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_workspaces_tenant (tenant_id),
    CONSTRAINT fk_workspaces_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS boards (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    workspace_id UUID NOT NULL,
    name VARCHAR(150) NOT NULL,
    board_type ENUM('kanban', 'tabela', 'cronograma') NOT NULL DEFAULT 'kanban',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_boards_tenant (tenant_id),
    KEY idx_boards_workspace (workspace_id),
    CONSTRAINT fk_boards_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_boards_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tasks (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    board_id UUID NOT NULL,
    department_id UUID NULL,
    assignee_id UUID NULL,
    title VARCHAR(200) NOT NULL,
    description TEXT NULL,
    status ENUM('backlog', 'a_fazer', 'em_andamento', 'revisao', 'concluido') NOT NULL DEFAULT 'a_fazer',
    priority ENUM('baixa', 'media', 'alta', 'urgente') NOT NULL DEFAULT 'media',
    due_date DATE NULL,
    estimated_cost DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    position_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_tasks_tenant (tenant_id),
    KEY idx_tasks_board (board_id),
    KEY idx_tasks_department (department_id),
    KEY idx_tasks_assignee (assignee_id),
    CONSTRAINT fk_tasks_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_tasks_board FOREIGN KEY (board_id) REFERENCES boards (id) ON DELETE CASCADE,
    CONSTRAINT fk_tasks_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL,
    CONSTRAINT fk_tasks_assignee FOREIGN KEY (assignee_id) REFERENCES employees (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS documents (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    workspace_id UUID NOT NULL,
    author_id UUID NULL,
    title VARCHAR(200) NOT NULL,
    doc_type ENUM('documento', 'quadro_visual') NOT NULL DEFAULT 'documento',
    content_json LONGTEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_documents_tenant (tenant_id),
    KEY idx_documents_workspace (workspace_id),
    KEY idx_documents_author (author_id),
    CONSTRAINT chk_documents_content_json CHECK (JSON_VALID(content_json)),
    CONSTRAINT fk_documents_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_documents_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces (id) ON DELETE CASCADE,
    CONSTRAINT fk_documents_author FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS financial_entries (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    department_id UUID NULL,
    task_id UUID NULL,
    entry_type ENUM('receita', 'despesa', 'orcamento') NOT NULL,
    description VARCHAR(255) NOT NULL,
    amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    due_date DATE NULL,
    status ENUM('previsto', 'pendente', 'pago', 'cancelado') NOT NULL DEFAULT 'pendente',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_financial_tenant (tenant_id),
    KEY idx_financial_department (department_id),
    KEY idx_financial_task (task_id),
    CONSTRAINT fk_financial_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_financial_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL,
    CONSTRAINT fk_financial_task FOREIGN KEY (task_id) REFERENCES tasks (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
