<?php

declare(strict_types=1);

namespace Echad\Modules\IT\Contracts;

use Echad\Core\Database;
use PDO;

final class ContractsController
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function summary(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $companyId = !empty($_GET['company_id']) ? (string) $_GET['company_id'] : null;

        [$scopeSql, $params] = $this->buildScopeFilter($authUser, $tenantId, $companyId, 'c');

        $kpiStmt = $this->pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN c.status IN ('ativo', 'em_renovacao') THEN c.monthly_equivalent_value ELSE 0 END), 0) AS mrr,
                COUNT(CASE WHEN c.status IN ('ativo', 'em_renovacao') THEN 1 END) AS active_count,
                COUNT(CASE WHEN c.status IN ('ativo', 'em_renovacao') AND DATEDIFF(c.renewal_date, CURDATE()) <= 45 THEN 1 END) AS renewing_45d
             FROM it_contracts c
             {$scopeSql}"
        );
        $kpiStmt->execute($params);
        $kpi = $kpiStmt->fetch() ?: ['mrr' => 0, 'active_count' => 0, 'renewing_45d' => 0];
        $mrr = (float) $kpi['mrr'];

        $byCompanyStmt = $this->pdo->prepare(
            "SELECT comp.id, comp.trade_name,
                    COALESCE(SUM(CASE WHEN c.status IN ('ativo', 'em_renovacao') THEN c.monthly_equivalent_value ELSE 0 END), 0) AS mrr
             FROM it_contracts c
             INNER JOIN companies comp ON comp.id = c.company_id AND comp.tenant_id = c.tenant_id
             {$scopeSql}
             GROUP BY comp.id, comp.trade_name
             ORDER BY mrr DESC"
        );
        $byCompanyStmt->execute($params);

        $byDeptStmt = $this->pdo->prepare(
            "SELECT d.id, d.name, d.cost_center_code,
                    COALESCE(SUM(CASE WHEN c.status IN ('ativo', 'em_renovacao') THEN c.monthly_equivalent_value ELSE 0 END), 0) AS mrr
             FROM it_contracts c
             INNER JOIN departments d ON d.id = c.department_id AND d.tenant_id = c.tenant_id
             {$scopeSql}
             GROUP BY d.id, d.name, d.cost_center_code
             ORDER BY mrr DESC"
        );
        $byDeptStmt->execute($params);

        echo json_encode([
            'ok' => true,
            'data' => [
                'mrr' => $mrr,
                'arr' => round($mrr * 12, 2),
                'active_count' => (int) $kpi['active_count'],
                'renewing_45d' => (int) $kpi['renewing_45d'],
                'by_company' => $byCompanyStmt->fetchAll(),
                'by_department' => $byDeptStmt->fetchAll(),
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    public function list(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $companyId = !empty($_GET['company_id']) ? (string) $_GET['company_id'] : null;

        [$scopeSql, $params] = $this->buildScopeFilter($authUser, $tenantId, $companyId, 'c');

        if (!empty($_GET['status'])) {
            $scopeSql .= ' AND c.status = :status';
            $params['status'] = (string) $_GET['status'];
        }

        $sql = "SELECT c.*,
                       comp.trade_name AS company_name, comp.legal_name AS company_legal_name,
                       d.name AS department_name, d.cost_center_code,
                       e.full_name AS manager_name,
                       DATEDIFF(c.renewal_date, CURDATE()) AS days_to_renewal,
                       (DATEDIFF(c.renewal_date, CURDATE()) <= c.notice_days) AS in_notice_window
                FROM it_contracts c
                INNER JOIN companies comp ON comp.id = c.company_id AND comp.tenant_id = c.tenant_id
                INNER JOIN departments d ON d.id = c.department_id AND d.tenant_id = c.tenant_id
                INNER JOIN employees e ON e.id = c.manager_employee_id AND e.tenant_id = c.tenant_id
                {$scopeSql}
                ORDER BY c.renewal_date ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $rows = array_map(static function (array $r): array {
            $r['days_to_renewal'] = (int) $r['days_to_renewal'];
            $r['in_notice_window'] = (bool) $r['in_notice_window'];
            return $r;
        }, $stmt->fetchAll());

        echo json_encode(['ok' => true, 'data' => $rows], JSON_UNESCAPED_UNICODE);
    }

    public function create(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $cycle = BillingCycle::tryFrom((string) ($body['billing_cycle'] ?? ''));
        $category = ContractCategory::tryFrom((string) ($body['category'] ?? 'saas'));
        $payment = PaymentMethod::tryFrom((string) ($body['payment_method'] ?? 'boleto'));
        $status = ContractStatus::tryFrom((string) ($body['status'] ?? 'ativo'));

        if ($cycle === null || $category === null || $payment === null || $status === null) {
            $this->jsonError(422, 'Categoria, ciclo, forma de pagamento ou status inválido.');
            return;
        }

        $contractValue = (float) ($body['contract_value'] ?? 0);
        $monthlyValue = $cycle->toMonthly($contractValue);

        $stmt = $this->pdo->prepare(
            'INSERT INTO it_contracts (
                tenant_id, company_id, department_id, manager_employee_id,
                vendor_name, vendor_cnpj, system_name, category, billing_cycle,
                contract_value, monthly_equivalent_value, licenses_count,
                payment_method, billing_day, start_date, renewal_date,
                auto_renew, notice_days, status, billing_sender_email, notes
             ) VALUES (
                :tenant_id, :company_id, :department_id, :manager_employee_id,
                :vendor_name, :vendor_cnpj, :system_name, :category, :billing_cycle,
                :contract_value, :monthly_equivalent_value, :licenses_count,
                :payment_method, :billing_day, :start_date, :renewal_date,
                :auto_renew, :notice_days, :status, :billing_sender_email, :notes
             )
             RETURNING id'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'company_id' => trim((string) ($body['company_id'] ?? '')),
            'department_id' => trim((string) ($body['department_id'] ?? '')),
            'manager_employee_id' => trim((string) ($body['manager_employee_id'] ?? '')),
            'vendor_name' => trim((string) ($body['vendor_name'] ?? '')),
            'vendor_cnpj' => $this->nullable($body['vendor_cnpj'] ?? null),
            'system_name' => trim((string) ($body['system_name'] ?? '')),
            'category' => $category->value,
            'billing_cycle' => $cycle->value,
            'contract_value' => $contractValue,
            'monthly_equivalent_value' => $monthlyValue,
            'licenses_count' => isset($body['licenses_count']) && $body['licenses_count'] !== '' ? (int) $body['licenses_count'] : null,
            'payment_method' => $payment->value,
            'billing_day' => (int) ($body['billing_day'] ?? 10),
            'start_date' => trim((string) ($body['start_date'] ?? date('Y-m-d'))),
            'renewal_date' => trim((string) ($body['renewal_date'] ?? date('Y-m-d', strtotime('+1 year')))),
            'auto_renew' => (int) ((bool) ($body['auto_renew'] ?? true)),
            'notice_days' => (int) ($body['notice_days'] ?? 30),
            'status' => $status->value,
            'billing_sender_email' => $this->nullable($body['billing_sender_email'] ?? null),
            'notes' => $this->nullable($body['notes'] ?? null),
        ]);

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => ['id' => (string) $stmt->fetchColumn()]], JSON_UNESCAPED_UNICODE);
    }

    public function update(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $cycle = BillingCycle::tryFrom((string) ($body['billing_cycle'] ?? 'mensal')) ?? BillingCycle::MENSAL;
        $contractValue = (float) ($body['contract_value'] ?? 0);
        $monthlyValue = $cycle->toMonthly($contractValue);

        $stmt = $this->pdo->prepare(
            'UPDATE it_contracts
             SET vendor_name = :vendor_name,
                 system_name = :system_name,
                 billing_cycle = :billing_cycle,
                 contract_value = :contract_value,
                 monthly_equivalent_value = :monthly_equivalent_value,
                 renewal_date = :renewal_date,
                 notice_days = :notice_days,
                 status = :status,
                 billing_sender_email = :billing_sender_email,
                 notes = :notes
             WHERE id = :id AND tenant_id = :tenant_id'
        );
        $stmt->execute([
            'vendor_name' => trim((string) ($body['vendor_name'] ?? '')),
            'system_name' => trim((string) ($body['system_name'] ?? '')),
            'billing_cycle' => $cycle->value,
            'contract_value' => $contractValue,
            'monthly_equivalent_value' => $monthlyValue,
            'renewal_date' => trim((string) ($body['renewal_date'] ?? date('Y-m-d'))),
            'notice_days' => (int) ($body['notice_days'] ?? 30),
            'status' => (string) ($body['status'] ?? 'ativo'),
            'billing_sender_email' => $this->nullable($body['billing_sender_email'] ?? null),
            'notes' => $this->nullable($body['notes'] ?? null),
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function generateFinancialForecast(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();
        $months = max(1, min(12, (int) ($body['months'] ?? 1)));

        $stmt = $this->pdo->prepare('SELECT * FROM it_contracts WHERE id = :id AND tenant_id = :tenant_id LIMIT 1');
        $stmt->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $contract = $stmt->fetch();

        if (!$contract) {
            $this->jsonError(404, 'Contrato não encontrado.');
            return;
        }

        $created = 0;
        $billingDay = max(1, min(28, (int) $contract['billing_day']));

        for ($i = 0; $i < $months; $i++) {
            $dueDate = date('Y-m-' . str_pad((string) $billingDay, 2, '0', STR_PAD_LEFT), strtotime("+{$i} month"));
            $desc = sprintf('[Contrato TI] %s (%s) — %s', $contract['system_name'], $contract['vendor_name'], substr($dueDate, 0, 7));

            $chk = $this->pdo->prepare(
                'SELECT COUNT(*) FROM financial_entries WHERE tenant_id = :t AND description = :d'
            );
            $chk->execute(['t' => $tenantId, 'd' => $desc]);
            if ((int) $chk->fetchColumn() > 0) {
                continue;
            }

            $ins = $this->pdo->prepare(
                "INSERT INTO financial_entries (tenant_id, company_id, department_id, entry_type, description, amount, due_date, status)
                 VALUES (:tenant_id, :company_id, :department_id, 'despesa', :description, :amount, :due_date, 'previsto')"
            );
            $ins->execute([
                'tenant_id' => $tenantId,
                'company_id' => $contract['company_id'],
                'department_id' => $contract['department_id'],
                'description' => $desc,
                'amount' => (float) $contract['monthly_equivalent_value'],
                'due_date' => $dueDate,
            ]);
            $created++;
        }

        echo json_encode(['ok' => true, 'data' => ['created_entries' => $created]], JSON_UNESCAPED_UNICODE);
    }

    public function createRenewalTask(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $stmt = $this->pdo->prepare('SELECT * FROM it_contracts WHERE id = :id AND tenant_id = :tenant_id LIMIT 1');
        $stmt->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $contract = $stmt->fetch();

        if (!$contract) {
            $this->jsonError(404, 'Contrato não encontrado.');
            return;
        }

        $boardStmt = $this->pdo->prepare('SELECT id FROM boards WHERE tenant_id = :t ORDER BY created_at ASC LIMIT 1');
        $boardStmt->execute(['t' => $tenantId]);
        $boardId = (string) $boardStmt->fetchColumn();

        if ($boardId === '') {
            $this->jsonError(422, 'Nenhum quadro de planejamento encontrado para criar a tarefa.');
            return;
        }

        $noticeDays = (int) $contract['notice_days'];
        $dueDate = date('Y-m-d', strtotime($contract['renewal_date'] . " -{$noticeDays} days"));

        $ins = $this->pdo->prepare(
            "INSERT INTO tasks (tenant_id, board_id, department_id, assignee_id, title, description, status, priority, due_date, estimated_cost)
             VALUES (:tenant_id, :board_id, :department_id, :assignee_id, :title, :description, 'pendente', 'alta', :due_date, :estimated_cost)
             RETURNING id"
        );
        $ins->execute([
            'tenant_id' => $tenantId,
            'board_id' => $boardId,
            'department_id' => $contract['department_id'],
            'assignee_id' => $contract['manager_employee_id'],
            'title' => 'Renovação / Renegociação: ' . $contract['system_name'],
            'description' => 'Contrato com ' . $contract['vendor_name'] . ' vence em ' . $contract['renewal_date'],
            'due_date' => $dueDate,
            'estimated_cost' => (float) $contract['contract_value'],
        ]);

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => ['task_id' => (string) $ins->fetchColumn()]], JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array{0: string, 1: array<string, string>}
     */
    private function buildScopeFilter(array $authUser, string $tenantId, ?string $companyId, string $alias): array
    {
        $sql = "WHERE {$alias}.tenant_id = :tenant_id";
        $params = ['tenant_id' => $tenantId];

        if ($companyId !== null && $companyId !== '') {
            $sql .= " AND {$alias}.company_id = :company_id";
            $params['company_id'] = $companyId;
        }

        $role = strtolower((string) ($authUser['role'] ?? ''));
        if ($role === 'gestor_setor') {
            $empStmt = $this->pdo->prepare('SELECT id, department_id FROM employees WHERE user_id = :uid AND tenant_id = :tid LIMIT 1');
            $empStmt->execute(['uid' => (string) ($authUser['sub'] ?? ''), 'tid' => $tenantId]);
            $emp = $empStmt->fetch();
            if ($emp) {
                $sql .= " AND ({$alias}.manager_employee_id = :mgr_id OR {$alias}.department_id = :dept_id)";
                $params['mgr_id'] = (string) $emp['id'];
                $params['dept_id'] = (string) ($emp['department_id'] ?? '');
            }
        }

        return [$sql, $params];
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
