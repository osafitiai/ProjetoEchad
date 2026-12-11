-- Projeto Echad — Migração 0009: Módulo RH Feedback Hierárquico (Etapa 2)
-- Alvo: MariaDB 11.8 | Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS hr_cultural_values (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    company_id UUID NULL,
    title VARCHAR(100) NOT NULL,
    description VARCHAR(255) NULL,
    badge_color CHAR(7) NOT NULL DEFAULT '#2563EB',
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_hr_cv_tenant (tenant_id),
    CONSTRAINT fk_hr_cv_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_hr_cv_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hr_feedbacks (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    company_id UUID NOT NULL,
    department_id UUID NOT NULL,
    sender_employee_id UUID NOT NULL,
    recipient_employee_id UUID NOT NULL,
    direction ENUM('gestor_para_subordinado', 'subordinado_para_gestor') NOT NULL,
    feedback_type ENUM('elogio', 'ponto_melhoria', 'alinhamento_1on1') NOT NULL,
    cultural_value_id UUID NULL,
    related_task_id UUID NULL,
    content TEXT NOT NULL,
    recipient_reply TEXT NULL,
    replied_at DATETIME NULL,
    read_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_fb_company_dept (company_id, department_id),
    KEY idx_fb_sender (sender_employee_id, created_at),
    KEY idx_fb_recipient (recipient_employee_id, created_at),
    CONSTRAINT fk_fb_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_fb_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE,
    CONSTRAINT fk_fb_dept FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE RESTRICT,
    CONSTRAINT fk_fb_sender FOREIGN KEY (sender_employee_id) REFERENCES employees (id) ON DELETE RESTRICT,
    CONSTRAINT fk_fb_recipient FOREIGN KEY (recipient_employee_id) REFERENCES employees (id) ON DELETE RESTRICT,
    CONSTRAINT fk_fb_cv FOREIGN KEY (cultural_value_id) REFERENCES hr_cultural_values (id) ON DELETE SET NULL,
    CONSTRAINT fk_fb_task FOREIGN KEY (related_task_id) REFERENCES tasks (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hr_feedback_requests (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    company_id UUID NOT NULL,
    department_id UUID NOT NULL,
    requester_employee_id UUID NOT NULL,
    target_employee_id UUID NOT NULL,
    context_topic VARCHAR(200) NOT NULL,
    related_task_id UUID NULL,
    status ENUM('pendente', 'respondido', 'cancelado') NOT NULL DEFAULT 'pendente',
    fulfilled_feedback_id UUID NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_fbr_tenant (tenant_id),
    CONSTRAINT fk_fbr_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_fbr_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE,
    CONSTRAINT fk_fbr_dept FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE RESTRICT,
    CONSTRAINT fk_fbr_req FOREIGN KEY (requester_employee_id) REFERENCES employees (id) ON DELETE RESTRICT,
    CONSTRAINT fk_fbr_tgt FOREIGN KEY (target_employee_id) REFERENCES employees (id) ON DELETE RESTRICT,
    CONSTRAINT fk_fbr_task FOREIGN KEY (related_task_id) REFERENCES tasks (id) ON DELETE SET NULL,
    CONSTRAINT fk_fbr_fb FOREIGN KEY (fulfilled_feedback_id) REFERENCES hr_feedbacks (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4 valores culturais iniciais para o tenant padrão
INSERT INTO hr_cultural_values (tenant_id, title, description, badge_color)
SELECT id, 'Dono do Negócio', 'Assume responsabilidade pelos resultados e age com protagonismo.', '#2563EB'
FROM tenants WHERE active = 1 LIMIT 1;

INSERT INTO hr_cultural_values (tenant_id, title, description, badge_color)
SELECT id, 'Segurança e Integridade', 'Atua com ética, transparência e proteção das informações.', '#059669'
FROM tenants WHERE active = 1 LIMIT 1;

INSERT INTO hr_cultural_values (tenant_id, title, description, badge_color)
SELECT id, 'Foco em Resultado', 'Entrega com qualidade, prazo e eficiência.', '#D97706'
FROM tenants WHERE active = 1 LIMIT 1;

INSERT INTO hr_cultural_values (tenant_id, title, description, badge_color)
SELECT id, 'Evolução Contínua', 'Busca aprendizado constante e melhoria dos processos.', '#7C3AED'
FROM tenants WHERE active = 1 LIMIT 1;
