-- Projeto Echad — Migração 0004: Pilar de TI (Inventário de Ativos & Termos de Responsabilidade)
-- Alvo: MariaDB 11.8 | Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS it_assets (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    company_id UUID NOT NULL,
    department_id UUID NULL,
    assigned_employee_id UUID NULL,
    asset_tag VARCHAR(50) NOT NULL,
    category ENUM('notebook', 'desktop', 'monitor', 'periferico', 'mobile', 'rede', 'servidor') NOT NULL,
    manufacturer VARCHAR(100) NOT NULL,
    model VARCHAR(120) NOT NULL,
    serial_number VARCHAR(120) NOT NULL,
    acquisition_date DATE NULL,
    acquisition_value DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    warranty_until DATE NULL,
    status ENUM('disponivel', 'em_uso', 'manutencao', 'baixado', 'extraviado') NOT NULL DEFAULT 'disponivel',
    location VARCHAR(150) NULL,
    specs_json LONGTEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_company_asset_tag (company_id, asset_tag),
    KEY idx_assets_tenant (tenant_id),
    KEY idx_assets_company_status (company_id, status),
    KEY idx_assets_employee (assigned_employee_id),
    CONSTRAINT chk_it_assets_specs_json CHECK (specs_json IS NULL OR JSON_VALID(specs_json)),
    CONSTRAINT fk_it_assets_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_it_assets_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE,
    CONSTRAINT fk_it_assets_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL,
    CONSTRAINT fk_it_assets_employee FOREIGN KEY (assigned_employee_id) REFERENCES employees (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS it_asset_movements (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    asset_id UUID NOT NULL,
    from_employee_id UUID NULL,
    to_employee_id UUID NULL,
    from_location VARCHAR(150) NULL,
    to_location VARCHAR(150) NULL,
    movement_type ENUM('entrega', 'devolucao', 'transferencia', 'manutencao', 'baixa') NOT NULL,
    term_document_id UUID NULL,
    term_signed TINYINT(1) NOT NULL DEFAULT 0,
    term_signed_at DATETIME NULL,
    notes TEXT NULL,
    performed_by_user_id UUID NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_it_mov_tenant (tenant_id),
    KEY idx_it_mov_asset (asset_id),
    CONSTRAINT fk_it_mov_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_it_mov_asset FOREIGN KEY (asset_id) REFERENCES it_assets (id) ON DELETE CASCADE,
    CONSTRAINT fk_it_mov_from_emp FOREIGN KEY (from_employee_id) REFERENCES employees (id) ON DELETE SET NULL,
    CONSTRAINT fk_it_mov_to_emp FOREIGN KEY (to_employee_id) REFERENCES employees (id) ON DELETE SET NULL,
    CONSTRAINT fk_it_mov_term_doc FOREIGN KEY (term_document_id) REFERENCES documents (id) ON DELETE SET NULL,
    CONSTRAINT fk_it_mov_user FOREIGN KEY (performed_by_user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
