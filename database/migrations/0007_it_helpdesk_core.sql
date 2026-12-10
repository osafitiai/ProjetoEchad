-- Projeto Echad — Migração 0007: Módulo de Chamados (Help Desk / ITSM)
-- Alvo: MariaDB 11.8 | Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS employee_companies (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    employee_id UUID NOT NULL,
    company_id UUID NOT NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_emp_company (employee_id, company_id),
    KEY idx_emp_comp_tenant (tenant_id),
    CONSTRAINT fk_emp_comp_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_emp_comp_emp FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE,
    CONSTRAINT fk_emp_comp_comp FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS company_holidays (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    company_id UUID NULL,
    holiday_date DATE NOT NULL,
    description VARCHAR(120) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_holidays_tenant_date (tenant_id, holiday_date),
    CONSTRAINT fk_holidays_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_holidays_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS it_tickets (
    id UUID NOT NULL DEFAULT UUID(),
    ticket_code VARCHAR(20) NOT NULL,
    tenant_id UUID NOT NULL,
    company_id UUID NOT NULL,
    department_id UUID NULL,
    requester_employee_id UUID NOT NULL,
    assigned_user_id UUID NULL,
    assigned_queue ENUM('ti_interno', 'resolve') NOT NULL,
    asset_id UUID NULL,
    parent_ticket_id UUID NULL,
    planned_task_id UUID NULL,
    category ENUM('erp_sistemas', 'email_workspace', 'acessos_permissoes', 'hardware_posto', 'rede_internet', 'telefonia_impressao', 'seguranca', 'outros') NOT NULL,
    system_scope ENUM('exclusivo_empresa', 'compartilhado_holding') NOT NULL DEFAULT 'exclusivo_empresa',
    affected_scope ENUM('individual', 'setor', 'toda_empresa', 'multiplas_empresas') NOT NULL,
    work_impact ENUM('parado_total', 'parcial_com_contorno', 'duvida_solicitacao') NOT NULL,
    priority ENUM('P1', 'P2', 'P3', 'P4') NOT NULL,
    status ENUM('aberto', 'em_andamento', 'aguardando_solicitante', 'aguardando_terceiro', 'resolvido', 'concluido') NOT NULL DEFAULT 'aberto',
    subject VARCHAR(200) NOT NULL,
    description TEXT NOT NULL,
    first_response_due_at DATETIME NOT NULL,
    first_responded_at DATETIME NULL,
    resolution_due_at DATETIME NOT NULL,
    sla_paused_at DATETIME NULL,
    sla_paused_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    resolved_at DATETIME NULL,
    closed_at DATETIME NULL,
    csat_score TINYINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_tenant_ticket_code (tenant_id, ticket_code),
    KEY idx_tickets_company_status (company_id, status),
    KEY idx_tickets_queue_priority (tenant_id, assigned_queue, priority, status),
    CONSTRAINT fk_tickets_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_tickets_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE,
    CONSTRAINT fk_tickets_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL,
    CONSTRAINT fk_tickets_requester FOREIGN KEY (requester_employee_id) REFERENCES employees (id) ON DELETE RESTRICT,
    CONSTRAINT fk_tickets_assignee FOREIGN KEY (assigned_user_id) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_tickets_asset FOREIGN KEY (asset_id) REFERENCES it_assets (id) ON DELETE SET NULL,
    CONSTRAINT fk_tickets_parent FOREIGN KEY (parent_ticket_id) REFERENCES it_tickets (id) ON DELETE SET NULL,
    CONSTRAINT fk_tickets_task FOREIGN KEY (planned_task_id) REFERENCES tasks (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS it_ticket_comments (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    ticket_id UUID NOT NULL,
    author_user_id UUID NOT NULL,
    comment_type ENUM('publico', 'nota_interna', 'mudanca_status') NOT NULL DEFAULT 'publico',
    body TEXT NOT NULL,
    attachments_json LONGTEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_ticket_comments_ticket (ticket_id),
    CONSTRAINT chk_ticket_comments_att CHECK (attachments_json IS NULL OR JSON_VALID(attachments_json)),
    CONSTRAINT fk_tcomm_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_tcomm_ticket FOREIGN KEY (ticket_id) REFERENCES it_tickets (id) ON DELETE CASCADE,
    CONSTRAINT fk_tcomm_author FOREIGN KEY (author_user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS it_ticket_watchers (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    ticket_id UUID NOT NULL,
    user_id UUID NOT NULL,
    added_via ENUM('abertura', 'mencao', 'atribuicao') NOT NULL DEFAULT 'mencao',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ticket_watcher (ticket_id, user_id),
    KEY idx_twatch_tenant (tenant_id),
    CONSTRAINT fk_twatch_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_twatch_ticket FOREIGN KEY (ticket_id) REFERENCES it_tickets (id) ON DELETE CASCADE,
    CONSTRAINT fk_twatch_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
