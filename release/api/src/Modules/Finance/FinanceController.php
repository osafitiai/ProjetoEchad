<?php

declare(strict_types=1);

namespace Echad\Modules\Finance;

use Echad\Core\Database;
use PDO;

final class FinanceController
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function listEntries(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $sql = 'SELECT f.id, f.tenant_id, f.department_id, f.task_id, f.entry_type,
                       f.description, f.amount, f.due_date, f.status, f.created_at,
                       d.name AS department_name, d.cost_center_code
                FROM financial_entries f
                LEFT JOIN departments d ON d.id = f.department_id AND d.tenant_id = f.tenant_id
                WHERE f.tenant_id = :tenant_id';

        $params = ['tenant_id' => $tenantId];

        if (!empty($_GET['start_date'])) {
            $sql .= ' AND f.due_date >= :start_date';
            $params['start_date'] = (string) $_GET['start_date'];
        }
        if (!empty($_GET['end_date'])) {
            $sql .= ' AND f.due_date <= :end_date';
            $params['end_date'] = (string) $_GET['end_date'];
        }
        if (!empty($_GET['department_id'])) {
            $sql .= ' AND f.department_id = :department_id';
            $params['department_id'] = (string) $_GET['department_id'];
        }
        if (!empty($_GET['entry_type'])) {
            $sql .= ' AND f.entry_type = :entry_type';
            $params['entry_type'] = (string) $_GET['entry_type'];
        }
        if (!empty($_GET['status'])) {
            $sql .= ' AND f.status = :status';
            $params['status'] = (string) $_GET['status'];
        }

        $sql .= ' ORDER BY f.due_date DESC, f.created_at DESC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function createEntry(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $entryType = (string) ($body['entry_type'] ?? 'despesa');
        $description = trim((string) ($body['description'] ?? ''));
        $amount = (float) ($body['amount'] ?? 0);

        if ($description === '' || !in_array($entryType, ['receita', 'despesa', 'orcamento'], true)) {
            $this->jsonError(422, 'Tipo e descrição válidos são obrigatórios.');
            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO financial_entries (tenant_id, department_id, task_id, entry_type, description, amount, due_date, status)
             VALUES (:tenant_id, :department_id, :task_id, :entry_type, :description, :amount, :due_date, :status)
             RETURNING id'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'department_id' => $this->nullable($body['department_id'] ?? null),
            'task_id' => $this->nullable($body['task_id'] ?? null),
            'entry_type' => $entryType,
            'description' => $description,
            'amount' => $amount,
            'due_date' => $this->nullable($body['due_date'] ?? null),
            'status' => (string) ($body['status'] ?? 'previsto'),
        ]);

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => ['id' => (string) $stmt->fetchColumn()]], JSON_UNESCAPED_UNICODE);
    }

    public function updateEntry(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $stmt = $this->pdo->prepare(
            'UPDATE financial_entries
             SET department_id = :department_id,
                 entry_type = :entry_type,
                 description = :description,
                 amount = :amount,
                 due_date = :due_date,
                 status = :status
             WHERE id = :id AND tenant_id = :tenant_id'
        );
        $stmt->execute([
            'department_id' => $this->nullable($body['department_id'] ?? null),
            'entry_type' => (string) ($body['entry_type'] ?? 'despesa'),
            'description' => trim((string) ($body['description'] ?? '')),
            'amount' => (float) ($body['amount'] ?? 0),
            'due_date' => $this->nullable($body['due_date'] ?? null),
            'status' => (string) ($body['status'] ?? 'previsto'),
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function deleteEntry(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $stmt = $this->pdo->prepare('DELETE FROM financial_entries WHERE id = :id AND tenant_id = :tenant_id');
        $stmt->execute(['id' => $id, 'tenant_id' => $tenantId]);

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function budgetVsActual(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $stmt = $this->pdo->prepare(
            "SELECT d.id AS department_id, d.name AS department_name, d.cost_center_code,
                    d.budget_limit,
                    COALESCE(SUM(CASE WHEN f.entry_type = 'orcamento' AND f.status != 'cancelado' THEN f.amount ELSE 0 END), 0) AS extra_budget,
                    COALESCE(SUM(CASE WHEN f.entry_type = 'despesa' AND f.status != 'cancelado' THEN f.amount ELSE 0 END), 0) AS actual_expenses,
                    COALESCE((SELECT SUM(t.estimated_cost) FROM tasks t WHERE t.department_id = d.id AND t.tenant_id = d.tenant_id AND t.status != 'concluido'), 0) AS committed_tasks
             FROM departments d
             LEFT JOIN financial_entries f ON f.department_id = d.id AND f.tenant_id = d.tenant_id
             WHERE d.tenant_id = :tenant_id
             GROUP BY d.id, d.name, d.cost_center_code, d.budget_limit
             ORDER BY d.name ASC"
        );
        $stmt->execute(['tenant_id' => $tenantId]);
        $rows = $stmt->fetchAll();

        $result = array_map(static function (array $row): array {
            $approved = (float) $row['budget_limit'] + (float) $row['extra_budget'];
            $actual = (float) $row['actual_expenses'];
            $committed = (float) $row['committed_tasks'];
            $consumed = $actual + $committed;
            $available = $approved - $consumed;
            $pct = $approved > 0 ? round(($consumed / $approved) * 100, 1) : 0.0;

            return [
                'department_id' => $row['department_id'],
                'department_name' => $row['department_name'],
                'cost_center_code' => $row['cost_center_code'],
                'approved_budget' => $approved,
                'actual_expenses' => $actual,
                'committed_tasks' => $committed,
                'available_balance' => $available,
                'consumption_pct' => $pct,
            ];
        }, $rows);

        echo json_encode(['ok' => true, 'data' => $result], JSON_UNESCAPED_UNICODE);
    }

    public function createFromTask(array $authUser, string $taskId): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $taskStmt = $this->pdo->prepare(
            'SELECT id, department_id, title, estimated_cost, due_date
             FROM tasks
             WHERE id = :id AND tenant_id = :tenant_id
             LIMIT 1'
        );
        $taskStmt->execute(['id' => $taskId, 'tenant_id' => $tenantId]);
        $task = $taskStmt->fetch();

        if (!$task) {
            $this->jsonError(404, 'Tarefa não encontrada.');
            return;
        }

        $stmt = $this->pdo->prepare(
            "INSERT INTO financial_entries (tenant_id, department_id, task_id, entry_type, description, amount, due_date, status)
             VALUES (:tenant_id, :department_id, :task_id, 'despesa', :description, :amount, :due_date, 'previsto')
             RETURNING id"
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'department_id' => $task['department_id'],
            'task_id' => $task['id'],
            'description' => 'Previsão (Tarefa): ' . $task['title'],
            'amount' => (float) $task['estimated_cost'],
            'due_date' => $task['due_date'],
        ]);

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => ['id' => (string) $stmt->fetchColumn()]], JSON_UNESCAPED_UNICODE);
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
