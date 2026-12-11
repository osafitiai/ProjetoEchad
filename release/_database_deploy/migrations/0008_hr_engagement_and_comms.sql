-- Projeto Echad — Migração 0008: Módulo RH Engajamento & Comunicação Interna (Etapa 1)
-- Alvo: MariaDB 11.8 | Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci

SET NAMES utf8mb4;

ALTER TABLE employees
    ADD COLUMN IF NOT EXISTS manager_employee_id UUID NULL AFTER department_id,
    ADD COLUMN IF NOT EXISTS allow_birthday_public TINYINT(1) NOT NULL DEFAULT 1 AFTER status,
    ADD CONSTRAINT fk_employees_manager FOREIGN KEY (manager_employee_id) REFERENCES employees (id) ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS hr_smtp_configs (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    company_id UUID NULL,
    sender_name VARCHAR(120) NOT NULL,
    sender_email VARCHAR(180) NOT NULL,
    smtp_host VARCHAR(180) NOT NULL,
    smtp_port INT NOT NULL DEFAULT 587,
    smtp_encryption ENUM('tls', 'ssl', 'none') NOT NULL DEFAULT 'tls',
    smtp_username VARCHAR(180) NOT NULL,
    smtp_password_encrypted VARBINARY(512) NOT NULL,
    encryption_iv VARBINARY(32) NOT NULL,
    auth_tag VARBINARY(32) NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_hr_smtp_tenant (tenant_id),
    CONSTRAINT fk_hr_smtp_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_hr_smtp_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hr_email_templates (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    company_id UUID NULL,
    name VARCHAR(120) NOT NULL,
    template_category ENUM('aniversario', 'tempo_casa', 'comunicado', 'boas_vindas', 'data_comemorativa') NOT NULL,
    season_month TINYINT UNSIGNED NULL,
    active_from DATE NULL,
    active_until DATE NULL,
    header_banner_url VARCHAR(255) NULL,
    primary_color CHAR(7) NOT NULL DEFAULT '#1E3A8A',
    subject_template VARCHAR(200) NOT NULL,
    html_body TEXT NOT NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_hr_tpl_tenant (tenant_id),
    CONSTRAINT fk_hr_tpl_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_hr_tpl_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hr_announcements (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    origin_scope ENUM('holding', 'empresa', 'setor') NOT NULL,
    target_company_id UUID NULL,
    target_department_id UUID NULL,
    author_user_id UUID NOT NULL,
    title VARCHAR(200) NOT NULL,
    content_html TEXT NOT NULL,
    require_acknowledgment TINYINT(1) NOT NULL DEFAULT 0,
    send_email TINYINT(1) NOT NULL DEFAULT 1,
    email_template_id UUID NULL,
    status ENUM('rascunho', 'aguardando_aprovacao_rh', 'aprovado_agendado', 'publicado', 'rejeitado') NOT NULL DEFAULT 'rascunho',
    reviewed_by_rh_user_id UUID NULL,
    review_notes TEXT NULL,
    reviewed_at DATETIME NULL,
    scheduled_for DATETIME NULL,
    published_at DATETIME NULL,
    expires_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_hr_ann_tenant_status (tenant_id, status),
    CONSTRAINT fk_hr_ann_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_hr_ann_company FOREIGN KEY (target_company_id) REFERENCES companies (id) ON DELETE SET NULL,
    CONSTRAINT fk_hr_ann_dept FOREIGN KEY (target_department_id) REFERENCES departments (id) ON DELETE SET NULL,
    CONSTRAINT fk_hr_ann_author FOREIGN KEY (author_user_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT fk_hr_ann_tpl FOREIGN KEY (email_template_id) REFERENCES hr_email_templates (id) ON DELETE SET NULL,
    CONSTRAINT fk_hr_ann_reviewer FOREIGN KEY (reviewed_by_rh_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hr_announcement_reads (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    announcement_id UUID NOT NULL,
    employee_id UUID NOT NULL,
    acknowledged TINYINT(1) NOT NULL DEFAULT 0,
    read_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_hr_ann_read (announcement_id, employee_id),
    KEY idx_hr_ann_read_tenant (tenant_id),
    CONSTRAINT fk_hr_read_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_hr_read_ann FOREIGN KEY (announcement_id) REFERENCES hr_announcements (id) ON DELETE CASCADE,
    CONSTRAINT fk_hr_read_emp FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hr_automation_rules (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    company_id UUID NULL,
    rule_type ENUM('aniversario_dia', 'aniversarios_mes', 'tempo_casa', 'boas_vindas', 'data_comemorativa') NOT NULL,
    title VARCHAR(150) NOT NULL,
    email_template_id UUID NULL,
    trigger_time TIME NOT NULL DEFAULT '08:00:00',
    trigger_day_of_month TINYINT UNSIGNED NULL,
    specific_date DATE NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    last_run_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_hr_auto_tenant (tenant_id),
    CONSTRAINT fk_hr_auto_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_hr_auto_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE,
    CONSTRAINT fk_hr_auto_tpl FOREIGN KEY (email_template_id) REFERENCES hr_email_templates (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hr_notification_queue (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    company_id UUID NULL,
    recipient_email VARCHAR(180) NOT NULL,
    recipient_name VARCHAR(150) NOT NULL,
    subject VARCHAR(200) NOT NULL,
    html_body TEXT NOT NULL,
    status ENUM('pendente', 'enviado', 'erro') NOT NULL DEFAULT 'pendente',
    error_message VARCHAR(255) NULL,
    scheduled_at DATETIME NOT NULL,
    sent_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_hr_queue_status (tenant_id, status, scheduled_at),
    CONSTRAINT fk_hr_queue_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_hr_queue_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
