-- Projeto Echad — Migração 0011: Módulo Facilities (Hard Facilities, Conformidade Legal & Fila Predial)
-- Alvo: MariaDB 11.8 | Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS facility_locations (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    company_id UUID NULL,
    name VARCHAR(150) NOT NULL,
    address VARCHAR(255) NULL,
    city VARCHAR(100) NULL,
    state CHAR(2) NULL,
    total_area_sqm DECIMAL(10,2) NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_fac_loc_tenant (tenant_id),
    CONSTRAINT fk_fac_loc_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_fac_loc_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS facility_hard_assets (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    location_id UUID NOT NULL,
    company_id UUID NULL,
    asset_code VARCHAR(50) NOT NULL,
    discipline ENUM('climatizacao_hvac', 'eletrica_iluminacao', 'hidraulica', 'seguranca_incendio', 'civil_mobiliario') NOT NULL,
    equipment_type VARCHAR(120) NOT NULL,
    brand_model VARCHAR(150) NULL,
    serial_number VARCHAR(120) NULL,
    floor_zone VARCHAR(120) NULL,
    maintenance_frequency ENUM('mensal', 'trimestral', 'semestral', 'anual', 'sob_demanda') NOT NULL DEFAULT 'trimestral',
    last_maintenance_date DATE NULL,
    next_maintenance_date DATE NULL,
    expiration_date DATE NULL,
    status ENUM('operacional', 'manutencao_preventiva', 'defeito_corretiva', 'interditado', 'baixado') NOT NULL DEFAULT 'operacional',
    specs_json LONGTEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_fac_assets_loc_disc (location_id, discipline),
    KEY idx_fac_assets_next_maint (tenant_id, next_maintenance_date, expiration_date),
    CONSTRAINT chk_fac_assets_specs CHECK (specs_json IS NULL OR JSON_VALID(specs_json)),
    CONSTRAINT fk_fac_assets_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_fac_assets_loc FOREIGN KEY (location_id) REFERENCES facility_locations (id) ON DELETE CASCADE,
    CONSTRAINT fk_fac_assets_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS facility_maintenance_logs (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    hard_asset_id UUID NOT NULL,
    maintenance_type ENUM('preventiva', 'corretiva', 'inspecao_pmoc', 'recarga_teste') NOT NULL,
    performed_date DATE NOT NULL,
    next_due_date DATE NULL,
    vendor_name VARCHAR(150) NULL,
    technician_name VARCHAR(150) NULL,
    cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    checklist_json LONGTEXT NULL,
    report_file_path VARCHAR(255) NULL,
    notes TEXT NULL,
    recorded_by_user_id UUID NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_fac_maint_asset (hard_asset_id),
    CONSTRAINT chk_fac_maint_chk CHECK (checklist_json IS NULL OR JSON_VALID(checklist_json)),
    CONSTRAINT fk_fac_maint_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_fac_maint_asset FOREIGN KEY (hard_asset_id) REFERENCES facility_hard_assets (id) ON DELETE CASCADE,
    CONSTRAINT fk_fac_maint_user FOREIGN KEY (recorded_by_user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS facility_compliance_docs (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    location_id UUID NOT NULL,
    doc_category ENUM('pmoc_climatizacao', 'avcb_bombeiros', 'controle_pragas_sanitaria', 'limpeza_caixa_agua', 'laudo_eletrico_spda', 'outros') NOT NULL,
    title VARCHAR(180) NOT NULL,
    protocol_or_number VARCHAR(100) NULL,
    issued_date DATE NOT NULL,
    valid_until DATE NOT NULL,
    alert_days_before INT NOT NULL DEFAULT 30,
    file_storage_path VARCHAR(255) NOT NULL,
    status ENUM('vigente', 'vencendo', 'vencido', 'em_renovacao') NOT NULL DEFAULT 'vigente',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_fac_comp_loc (location_id, status),
    CONSTRAINT fk_fac_comp_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_fac_comp_loc FOREIGN KEY (location_id) REFERENCES facility_locations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Atualiza it_tickets para suportar fila 'facilities' e categorias prediais
ALTER TABLE it_tickets
    MODIFY COLUMN assigned_queue ENUM('ti_interno', 'resolve', 'facilities') NOT NULL,
    MODIFY COLUMN category ENUM(
        'erp_sistemas', 'email_workspace', 'acessos_permissoes',
        'hardware_posto', 'rede_internet', 'telefonia_impressao',
        'seguranca', 'outros',
        'climatizacao', 'eletrica_hidraulica', 'manutencao_civil_mobiliario',
        'limpeza_copa', 'seguranca_acesso', 'estacionamento_espacos'
    ) NOT NULL,
    ADD COLUMN IF NOT EXISTS facility_location_id UUID NULL AFTER asset_id,
    ADD COLUMN IF NOT EXISTS facility_asset_id UUID NULL AFTER facility_location_id,
    ADD CONSTRAINT fk_tickets_fac_loc FOREIGN KEY (facility_location_id) REFERENCES facility_locations (id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_tickets_fac_asset FOREIGN KEY (facility_asset_id) REFERENCES facility_hard_assets (id) ON DELETE SET NULL;
