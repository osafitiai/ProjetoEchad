-- Projeto Echad — Migração 0005: Pilar de TI (Contratos e Recorrências de Software)
-- Alvo: MariaDB 11.8 | Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS it_contracts (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    company_id UUID NOT NULL,
    department_id UUID NOT NULL,
    manager_employee_id UUID NOT NULL,
    vendor_name VARCHAR(150) NOT NULL,
    vendor_cnpj CHAR(14) NULL,
    system_name VARCHAR(150) NOT NULL,
    category ENUM('erp', 'saas', 'cloud_infra', 'seguranca', 'telecom', 'licenciamento', 'outros') NOT NULL DEFAULT 'saas',
    billing_cycle ENUM('mensal', 'trimestral', 'semestral', 'anual', 'sob_demanda') NOT NULL,
    contract_value DECIMAL(12,2) NOT NULL,
    monthly_equivalent_value DECIMAL(12,2) NOT NULL,
    licenses_count INT NULL,
    payment_method ENUM('boleto', 'cartao_corporativo', 'pix', 'transferencia', 'debito_automatico') NOT NULL,
    billing_day TINYINT UNSIGNED NOT NULL DEFAULT 10,
    start_date DATE NOT NULL,
    renewal_date DATE NOT NULL,
    auto_renew TINYINT(1) NOT NULL DEFAULT 1,
    notice_days INT NOT NULL DEFAULT 30,
    status ENUM('ativo', 'em_renovacao', 'suspenso', 'cancelado') NOT NULL DEFAULT 'ativo',
    billing_sender_email VARCHAR(180) NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_contracts_company_status (company_id, status),
    KEY idx_contracts_manager (manager_employee_id),
    KEY idx_contracts_renewal (tenant_id, renewal_date, status),
    CONSTRAINT fk_it_contracts_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_it_contracts_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE,
    CONSTRAINT fk_it_contracts_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE RESTRICT,
    CONSTRAINT fk_it_contracts_manager FOREIGN KEY (manager_employee_id) REFERENCES employees (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
