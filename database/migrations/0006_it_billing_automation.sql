-- Projeto Echad — Migração 0006: Pilar de TI (Automação de Captura de Cobranças: Boletos, XML e NFSe)
-- Alvo: MariaDB 11.8 | Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS it_billing_invoices (
    id UUID NOT NULL DEFAULT UUID(),
    tenant_id UUID NOT NULL,
    company_id UUID NULL,
    contract_id UUID NULL,
    financial_entry_id UUID NULL,
    source_channel ENUM('email_imap', 'upload_manual', 'portal_import') NOT NULL,
    doc_kind ENUM('boleto', 'nfe_xml', 'nfse_xml', 'nfse_pdf', 'fatura') NOT NULL,
    raw_sender VARCHAR(180) NULL,
    raw_subject VARCHAR(255) NULL,
    vendor_cnpj CHAR(14) NULL,
    vendor_name_extracted VARCHAR(180) NULL,
    invoice_number VARCHAR(80) NULL,
    competence_month CHAR(7) NULL,
    amount DECIMAL(12,2) NULL,
    due_date DATE NULL,
    barcode_or_key VARCHAR(120) NULL,
    file_storage_path VARCHAR(255) NOT NULL,
    file_hash_sha256 CHAR(64) NOT NULL,
    parsed_payload_json LONGTEXT NULL,
    match_status ENUM('vinculado_auto', 'fila_conferencia', 'aprovado_manual', 'rejeitado') NOT NULL DEFAULT 'fila_conferencia',
    divergence_reason VARCHAR(255) NULL,
    reviewed_by_user_id UUID NULL,
    reviewed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_tenant_file_hash (tenant_id, file_hash_sha256),
    KEY idx_billing_company_status (company_id, match_status),
    KEY idx_billing_due_date (tenant_id, due_date),
    CONSTRAINT chk_it_billing_payload_json CHECK (parsed_payload_json IS NULL OR JSON_VALID(parsed_payload_json)),
    CONSTRAINT fk_it_billing_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_it_billing_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE SET NULL,
    CONSTRAINT fk_it_billing_contract FOREIGN KEY (contract_id) REFERENCES it_contracts (id) ON DELETE SET NULL,
    CONSTRAINT fk_it_billing_fin_entry FOREIGN KEY (financial_entry_id) REFERENCES financial_entries (id) ON DELETE SET NULL,
    CONSTRAINT fk_it_billing_reviewer FOREIGN KEY (reviewed_by_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
