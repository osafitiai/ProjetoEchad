<?php

declare(strict_types=1);

namespace Echad\Modules\IT\Billing;

use Echad\Core\Database;
use PDO;

final class BillingController
{
    private PDO $pdo;
    private BillingReconciliationService $reconciler;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
        $this->reconciler = new BillingReconciliationService();
    }

    public function list(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $sql = 'SELECT b.*, comp.trade_name AS company_name,
                       c.system_name AS contract_system_name, c.vendor_name AS contract_vendor_name
                FROM it_billing_invoices b
                LEFT JOIN companies comp ON comp.id = b.company_id AND comp.tenant_id = b.tenant_id
                LEFT JOIN it_contracts c ON c.id = b.contract_id AND c.tenant_id = b.tenant_id
                WHERE b.tenant_id = :tenant_id';

        $params = ['tenant_id' => $tenantId];

        if (!empty($_GET['company_id'])) {
            $sql .= ' AND b.company_id = :company_id';
            $params['company_id'] = (string) $_GET['company_id'];
        }
        if (!empty($_GET['match_status'])) {
            $sql .= ' AND b.match_status = :match_status';
            $params['match_status'] = (string) $_GET['match_status'];
        }
        if (!empty($_GET['doc_kind'])) {
            $sql .= ' AND b.doc_kind = :doc_kind';
            $params['doc_kind'] = (string) $_GET['doc_kind'];
        }
        if (!empty($_GET['competence_month'])) {
            $sql .= ' AND b.competence_month = :competence_month';
            $params['competence_month'] = (string) $_GET['competence_month'];
        }

        $sql .= ' ORDER BY b.created_at DESC LIMIT 200';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function upload(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        if (empty($_FILES['files'])) {
            $this->jsonError(422, 'Nenhum arquivo enviado.');
            return;
        }

        $files = $_FILES['files'];
        $names = is_array($files['name']) ? $files['name'] : [$files['name']];
        $tmps = is_array($files['tmp_name']) ? $files['tmp_name'] : [$files['tmp_name']];
        $errors = is_array($files['error']) ? $files['error'] : [$files['error']];

        $results = [];
        foreach ($names as $idx => $name) {
            if (($errors[$idx] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                continue;
            }
            $results[] = $this->reconciler->ingestFile(
                $tenantId,
                (string) $tmps[$idx],
                (string) $name,
                'upload_manual'
            );
        }

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => $results], JSON_UNESCAPED_UNICODE);
    }

    public function approve(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');
        $body = $this->readJsonBody();

        $invStmt = $this->pdo->prepare('SELECT * FROM it_billing_invoices WHERE id = :id AND tenant_id = :t LIMIT 1');
        $invStmt->execute(['id' => $id, 't' => $tenantId]);
        $inv = $invStmt->fetch();
        if (!$inv) {
            $this->jsonError(404, 'Cobrança não encontrada.');
            return;
        }

        $companyId = trim((string) ($body['company_id'] ?? $inv['company_id'] ?? ''));
        $contractId = $this->nullable($body['contract_id'] ?? $inv['contract_id']);
        $amount = (float) ($body['amount'] ?? $inv['amount'] ?? 0);
        $dueDate = trim((string) ($body['due_date'] ?? $inv['due_date'] ?? date('Y-m-d')));

        if ($companyId === '' || $amount <= 0) {
            $this->jsonError(422, 'Empresa e valor positivo são obrigatórios para aprovação.');
            return;
        }

        $departmentId = null;
        if ($contractId !== null) {
            $cStmt = $this->pdo->prepare('SELECT department_id FROM it_contracts WHERE id = :id AND tenant_id = :t LIMIT 1');
            $cStmt->execute(['id' => $contractId, 't' => $tenantId]);
            $departmentId = $cStmt->fetchColumn() ?: null;
        }

        $finStmt = $this->pdo->prepare(
            "INSERT INTO financial_entries (tenant_id, company_id, department_id, entry_type, description, amount, due_date, status)
             VALUES (:t, :c, :d, 'despesa', :desc, :amt, :due, 'previsto')
             RETURNING id"
        );
        $finStmt->execute([
            't' => $tenantId,
            'c' => $companyId,
            'd' => $departmentId,
            'desc' => '[Conferência TI] ' . ($inv['vendor_name_extracted'] ?? $inv['invoice_number'] ?? 'Fatura TI'),
            'amt' => $amount,
            'due' => $dueDate,
        ]);
        $finId = (string) $finStmt->fetchColumn();

        $upd = $this->pdo->prepare(
            "UPDATE it_billing_invoices
             SET company_id = :c, contract_id = :ct, financial_entry_id = :fe,
                 amount = :amt, due_date = :due, match_status = 'aprovado_manual',
                 divergence_reason = NULL, reviewed_by_user_id = :uid, reviewed_at = NOW()
             WHERE id = :id AND tenant_id = :t"
        );
        $upd->execute([
            'c' => $companyId,
            'ct' => $contractId,
            'fe' => $finId,
            'amt' => $amount,
            'due' => $dueDate,
            'uid' => $userId,
            'id' => $id,
            't' => $tenantId,
        ]);

        echo json_encode(['ok' => true, 'data' => ['financial_entry_id' => $finId]], JSON_UNESCAPED_UNICODE);
    }

    public function reject(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');
        $body = $this->readJsonBody();

        $reason = trim((string) ($body['reason'] ?? 'Rejeitado na conferência manual.'));
        $stmt = $this->pdo->prepare(
            "UPDATE it_billing_invoices
             SET match_status = 'rejeitado', divergence_reason = :r,
                 reviewed_by_user_id = :uid, reviewed_at = NOW()
             WHERE id = :id AND tenant_id = :t"
        );
        $stmt->execute(['r' => $reason, 'uid' => $userId, 'id' => $id, 't' => $tenantId]);

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function download(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $stmt = $this->pdo->prepare(
            'SELECT file_storage_path, doc_kind FROM it_billing_invoices WHERE id = :id AND tenant_id = :t LIMIT 1'
        );
        $stmt->execute(['id' => $id, 't' => $tenantId]);
        $row = $stmt->fetch();

        if (!$row) {
            $this->jsonError(404, 'Arquivo não encontrado.');
            return;
        }

        $absPath = $this->reconciler->getPrivateBaseDir() . '/' . $row['file_storage_path'];
        if (!is_file($absPath)) {
            $this->jsonError(404, 'Arquivo físico não encontrado.');
            return;
        }

        $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION) ?: 'pdf');
        $mime = $ext === 'xml' ? 'application/xml' : 'application/pdf';

        header("Content-Type: {$mime}");
        header('Content-Disposition: inline; filename="' . basename($absPath) . '"');
        header('Content-Length: ' . (string) filesize($absPath));
        readfile($absPath);
    }

    public function overview(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $companyId = !empty($_GET['company_id']) ? (string) $_GET['company_id'] : null;
        $companyFilter = $companyId ? ' AND company_id = :company_id' : '';
        $params = ['tenant_id' => $tenantId];
        if ($companyId) $params['company_id'] = $companyId;

        $assetsStmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS total, COUNT(CASE WHEN status = 'em_uso' THEN 1 END) AS in_use
             FROM it_assets WHERE tenant_id = :tenant_id {$companyFilter}"
        );
        $assetsStmt->execute($params);
        $assets = $assetsStmt->fetch() ?: ['total' => 0, 'in_use' => 0];

        $mrrStmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(monthly_equivalent_value), 0)
             FROM it_contracts WHERE tenant_id = :tenant_id AND status IN ('ativo', 'em_renovacao') {$companyFilter}"
        );
        $mrrStmt->execute($params);
        $mrr = (float) $mrrStmt->fetchColumn();

        $billStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM it_billing_invoices WHERE tenant_id = :tenant_id AND match_status = 'fila_conferencia' {$companyFilter}"
        );
        $billStmt->execute($params);
        $pendingBilling = (int) $billStmt->fetchColumn();

        $credStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM it_credentials
             WHERE tenant_id = :tenant_id AND expires_at IS NOT NULL AND expires_at <= DATE_ADD(CURDATE(), INTERVAL 15 DAY) {$companyFilter}"
        );
        $credStmt->execute($params);
        $expiringCreds = (int) $credStmt->fetchColumn();

        $totalAssets = (int) $assets['total'];
        $inUse = (int) $assets['in_use'];

        echo json_encode([
            'ok' => true,
            'data' => [
                'assets_total' => $totalAssets,
                'assets_in_use_pct' => $totalAssets > 0 ? round(($inUse / $totalAssets) * 100, 1) : 0.0,
                'contracts_mrr' => $mrr,
                'billing_pending_review' => $pendingBilling,
                'credentials_expiring_15d' => $expiringCreds,
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    private function readJsonBody(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function nullable(mixed $value): ?string
    {
        if ($value === null) return null;
        $str = trim((string) $value);
        return $str === '' ? null : $str;
    }

    private function jsonError(int $status, string $message): void
    {
        http_response_code($status);
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    }
}
