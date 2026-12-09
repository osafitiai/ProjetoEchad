-- Projeto Echad — Migração 0003: Pilar de TI (Fundação Multiempresa + Cofre de Credenciais)
-- Alvo: MariaDB 11.8 | Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS companies (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    legal_name VARCHAR(180) NOT NULL,
    trade_name VARCHAR(150) NOT NULL,
    cnpj VARCHAR(18) NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_companies_tenant_cnpj (tenant_id, cnpj),
    KEY idx_companies_tenant (tenant_id),
    CONSTRAINT fk_companies_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Adiciona company_id em departments, employees e financial_entries
ALTER TABLE departments
    ADD COLUMN IF NOT EXISTS company_id UUID NULL AFTER tenant_id,
    ADD CONSTRAINT fk_departments_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE SET NULL;

ALTER TABLE employees
    ADD COLUMN IF NOT EXISTS company_id UUID NULL AFTER tenant_id,
    ADD CONSTRAINT fk_employees_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE SET NULL;

ALTER TABLE financial_entries
    ADD COLUMN IF NOT EXISTS company_id UUID NULL AFTER tenant_id,
    ADD CONSTRAINT fk_financial_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE SET NULL;

-- Cofre Interno de Credenciais (AES-256-GCM)
CREATE TABLE IF NOT EXISTS it_credentials (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    company_id UUID NULL,
    department_id UUID NULL,
    system_name VARCHAR(150) NOT NULL,
    access_url VARCHAR(500) NULL,
    username_encrypted VARBINARY(512) NOT NULL,
    password_encrypted VARBINARY(1024) NOT NULL,
    notes_encrypted BLOB NULL,
    encryption_iv VARBINARY(32) NOT NULL,
    auth_tag VARBINARY(32) NOT NULL,
    key_version INT NOT NULL DEFAULT 1,
    expires_at DATE NULL,
    min_role_level ENUM('admin_ti', 'gestor_setor', 'analista_ti', 'operacional') NOT NULL DEFAULT 'analista_ti',
    created_by_user_id UUID NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_it_cred_tenant (tenant_id),
    KEY idx_it_cred_company (company_id),
    KEY idx_it_cred_department (department_id),
    CONSTRAINT fk_it_cred_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_it_cred_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE SET NULL,
    CONSTRAINT fk_it_cred_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL,
    CONSTRAINT fk_it_cred_creator FOREIGN KEY (created_by_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Logs de Auditoria do Cofre
CREATE TABLE IF NOT EXISTS it_credential_audit_logs (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    credential_id UUID NULL,
    user_id UUID NULL,
    action ENUM('view_password', 'copy_password', 'create', 'update', 'delete', 'share_created', 'share_accessed') NOT NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_it_audit_tenant (tenant_id),
    KEY idx_it_audit_cred (credential_id),
    KEY idx_it_audit_user (user_id),
    CONSTRAINT fk_it_audit_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_it_audit_cred FOREIGN KEY (credential_id) REFERENCES it_credentials (id) ON DELETE SET NULL,
    CONSTRAINT fk_it_audit_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Compartilhamento temporário (One-Time / Expiração)
CREATE TABLE IF NOT EXISTS it_credential_shares (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    credential_id UUID NOT NULL,
    share_token_hash CHAR(64) NOT NULL,
    created_by_user_id UUID NULL,
    expires_at DATETIME NOT NULL,
    max_views INT NOT NULL DEFAULT 1,
    views_count INT NOT NULL DEFAULT 0,
    revoked TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_it_shares_token_hash (share_token_hash),
    KEY idx_it_shares_tenant (tenant_id),
    KEY idx_it_shares_cred (credential_id),
    CONSTRAINT fk_it_shares_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_it_shares_cred FOREIGN KEY (credential_id) REFERENCES it_credentials (id) ON DELETE CASCADE,
    CONSTRAINT fk_it_shares_creator FOREIGN KEY (created_by_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
