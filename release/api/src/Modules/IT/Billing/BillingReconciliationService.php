<?php

declare(strict_types=1);

namespace Echad\Modules\IT\Billing;

use Echad\Core\Database;
use PDO;

final class BillingReconciliationService
{
    private PDO $pdo;
    private InvoiceParserService $parser;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
        $this->parser = new InvoiceParserService();
    }

    public function ingestFile(
        string $tenantId,
        string $tmpPath,
        string $originalName,
        string $sourceChannel,
        ?string $rawSender = null,
        ?string $rawSubject = null
    ): array {
        $hash = hash_file('sha256', $tmpPath) ?: '';
        if ($hash === '') {
            throw new \RuntimeException('Não foi possível calcular o hash do arquivo.');
        }

        // Evita ingestão duplicada
        $dupStmt = $this->pdo->prepare(
            'SELECT id FROM it_billing_invoices WHERE tenant_id = :t AND file_hash_sha256 = :h LIMIT 1'
        );
        $dupStmt->execute(['t' => $tenantId, 'h' => $hash]);
        if ($dupStmt->fetch()) {
            return ['duplicate' => true, 'id' => null];
        }

        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION) ?: 'pdf');
        $monthDir = date('Y-m');
        $relDir = "it_billing/{$tenantId}/{$monthDir}";
        $absDir = $this->getPrivateBaseDir() . '/' . $relDir;

        if (!is_dir($absDir) && !mkdir($absDir, 0755, true) && !is_dir($absDir)) {
            throw new \RuntimeException('Falha ao criar diretório privado de cobranças.');
        }

        $fileName = bin2hex(random_bytes(16)) . '.' . $ext;
        $relPath = "{$relDir}/{$fileName}";
        $absPath = "{$absDir}/{$fileName}";

        if (!@rename($tmpPath, $absPath)) {
            if (!copy($tmpPath, $absPath)) {
                throw new \RuntimeException('Falha ao salvar arquivo de cobrança.');
            }
            @unlink($tmpPath);
        }

        $parsed = $this->parser->parseFile($absPath, $ext);

        // Identifica empresa tomadora pelo CNPJ extraído
        $companyId = null;
        if ($parsed['taker_cnpj']) {
            $cStmt = $this->pdo->prepare(
                "SELECT id FROM companies WHERE tenant_id = :t AND REPLACE(REPLACE(REPLACE(cnpj, '.', ''), '/', ''), '-', '') = :cnpj LIMIT 1"
            );
            $cStmt->execute(['t' => $tenantId, 'cnpj' => $parsed['taker_cnpj']]);
            $companyId = $cStmt->fetchColumn() ?: null;
        }

        // Tenta encontrar contrato ativo
        $contract = null;
        if ($companyId && $parsed['vendor_cnpj']) {
            $ctStmt = $this->pdo->prepare(
                "SELECT * FROM it_contracts
                 WHERE tenant_id = :t AND company_id = :c AND vendor_cnpj = :vc AND status IN ('ativo', 'em_renovacao')"
            );
            $ctStmt->execute(['t' => $tenantId, 'c' => $companyId, 'vc' => $parsed['vendor_cnpj']]);
            $matches = $ctStmt->fetchAll();
            if (count($matches) === 1) {
                $contract = $matches[0];
            }
        } elseif ($rawSender) {
            $ctStmt = $this->pdo->prepare(
                "SELECT * FROM it_contracts
                 WHERE tenant_id = :t AND billing_sender_email = :email AND status IN ('ativo', 'em_renovacao')"
            );
            $ctStmt->execute(['t' => $tenantId, 'email' => $rawSender]);
            $matches = $ctStmt->fetchAll();
            if (count($matches) === 1) {
                $contract = $matches[0];
                $companyId = $companyId ?: (string) $contract['company_id'];
            }
        }

        $matchStatus = 'fila_conferencia';
        $divergenceReason = null;
        $financialEntryId = null;

        if (!$companyId) {
            $divergenceReason = 'Empresa tomadora não identificada automaticamente.';
        } elseif (!$contract) {
            $divergenceReason = 'Nenhum contrato ativo único encontrado para o fornecedor.';
        } elseif ($parsed['amount'] === null || $parsed['due_date'] === null) {
            $divergenceReason = 'Valor ou data de vencimento não extraídos do documento.';
        } else {
            $contractVal = (float) $contract['contract_value'];
            $diffRatio = $contractVal > 0 ? abs($parsed['amount'] - $contractVal) / $contractVal : 1.0;

            if ($diffRatio <= 0.02) {
                $matchStatus = 'vinculado_auto';
                $finStmt = $this->pdo->prepare(
                    "INSERT INTO financial_entries (tenant_id, company_id, department_id, entry_type, description, amount, due_date, status)
                     VALUES (:t, :c, :d, 'despesa', :desc, :amt, :due, 'previsto')
                     RETURNING id"
                );
                $finStmt->execute([
                    't' => $tenantId,
                    'c' => $companyId,
                    'd' => $contract['department_id'],
                    'desc' => sprintf('[Auto TI] %s (%s)', $contract['system_name'], $parsed['invoice_number'] ?? $originalName),
                    'amt' => $parsed['amount'],
                    'due' => $parsed['due_date'],
                ]);
                $financialEntryId = (string) $finStmt->fetchColumn();
            } else {
                $divergenceReason = sprintf(
                    'Divergência de valor acima de 2%% (Extraído: R$ %.2f | Contrato: R$ %.2f).',
                    $parsed['amount'],
                    $contractVal
                );
            }
        }

        $ins = $this->pdo->prepare(
            'INSERT INTO it_billing_invoices (
                tenant_id, company_id, contract_id, financial_entry_id,
                source_channel, doc_kind, raw_sender, raw_subject,
                vendor_cnpj, vendor_name_extracted, invoice_number, competence_month,
                amount, due_date, barcode_or_key, file_storage_path, file_hash_sha256,
                parsed_payload_json, match_status, divergence_reason
             ) VALUES (
                :tenant_id, :company_id, :contract_id, :financial_entry_id,
                :source_channel, :doc_kind, :raw_sender, :raw_subject,
                :vendor_cnpj, :vendor_name_extracted, :invoice_number, :competence_month,
                :amount, :due_date, :barcode_or_key, :file_storage_path, :file_hash_sha256,
                :parsed_payload_json, :match_status, :divergence_reason
             )
             RETURNING id'
        );
        $ins->execute([
            'tenant_id' => $tenantId,
            'company_id' => $companyId,
            'contract_id' => $contract['id'] ?? null,
            'financial_entry_id' => $financialEntryId,
            'source_channel' => $sourceChannel,
            'doc_kind' => $parsed['doc_kind'],
            'raw_sender' => $rawSender,
            'raw_subject' => $rawSubject,
            'vendor_cnpj' => $parsed['vendor_cnpj'],
            'vendor_name_extracted' => $parsed['vendor_name'],
            'invoice_number' => $parsed['invoice_number'],
            'competence_month' => $parsed['competence_month'],
            'amount' => $parsed['amount'],
            'due_date' => $parsed['due_date'],
            'barcode_or_key' => $parsed['barcode_or_key'],
            'file_storage_path' => $relPath,
            'file_hash_sha256' => $hash,
            'parsed_payload_json' => json_encode($parsed['raw_payload'], JSON_UNESCAPED_UNICODE),
            'match_status' => $matchStatus,
            'divergence_reason' => $divergenceReason,
        ]);

        return [
            'duplicate' => false,
            'id' => (string) $ins->fetchColumn(),
            'match_status' => $matchStatus,
        ];
    }

    public function getPrivateBaseDir(): string
    {
        $base = $_ENV['STORAGE_PATH'] ?? getenv('STORAGE_PATH') ?: (__DIR__ . '/../../../../storage');
        if (!str_starts_with($base, '/') && !preg_match('/^[A-Za-z]:\\\\/', $base)) {
            $base = __DIR__ . '/../../../../public/' . $base;
        }
        return rtrim($base, '/\\') . '/private';
    }
}
