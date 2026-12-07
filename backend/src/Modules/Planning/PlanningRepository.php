<?php

declare(strict_types=1);

namespace Echad\Modules\Planning;

use Echad\Core\Database;
use PDO;

final class PlanningRepository
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function listWorkspaces(string $tenantId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, tenant_id, name, description, module_scope, created_at
             FROM workspaces
             WHERE tenant_id = :tenant_id
             ORDER BY created_at ASC'
        );
        $stmt->execute(['tenant_id' => $tenantId]);

        return $stmt->fetchAll();
    }

    public function createWorkspace(string $tenantId, string $name, ?string $description, string $moduleScope): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO workspaces (tenant_id, name, description, module_scope)
             VALUES (:tenant_id, :name, :description, :module_scope)
             RETURNING id, tenant_id, name, description, module_scope, created_at'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'name' => $name,
            'description' => $description,
            'module_scope' => $moduleScope,
        ]);

        return $stmt->fetch() ?: [];
    }

    public function listBoardsByWorkspace(string $tenantId, string $workspaceId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, tenant_id, workspace_id, name, board_type, created_at
             FROM boards
             WHERE tenant_id = :tenant_id AND workspace_id = :workspace_id
             ORDER BY created_at ASC'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
        ]);

        return $stmt->fetchAll();
    }

    public function createBoard(string $tenantId, string $workspaceId, string $name, string $boardType): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO boards (tenant_id, workspace_id, name, board_type)
             VALUES (:tenant_id, :workspace_id, :name, :board_type)
             RETURNING id, tenant_id, workspace_id, name, board_type, created_at'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'name' => $name,
            'board_type' => $boardType,
        ]);

        return $stmt->fetch() ?: [];
    }

    public function listTasksByBoard(string $tenantId, string $boardId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT t.id, t.tenant_id, t.board_id, t.department_id, t.assignee_id,
                    t.title, t.description, t.status, t.priority, t.due_date,
                    t.estimated_cost, t.position_order, t.created_at, t.updated_at,
                    e.full_name AS assignee_name,
                    d.name AS department_name,
                    d.cost_center_code AS department_cost_center
             FROM tasks t
             LEFT JOIN employees e ON e.id = t.assignee_id AND e.tenant_id = t.tenant_id
             LEFT JOIN departments d ON d.id = t.department_id AND d.tenant_id = t.tenant_id
             WHERE t.tenant_id = :tenant_id AND t.board_id = :board_id
             ORDER BY t.position_order ASC, t.created_at ASC'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'board_id' => $boardId,
        ]);

        return $stmt->fetchAll();
    }

    public function createTask(string $tenantId, array $data): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO tasks (
                tenant_id, board_id, department_id, assignee_id,
                title, description, status, priority, due_date, estimated_cost, position_order
             ) VALUES (
                :tenant_id, :board_id, :department_id, :assignee_id,
                :title, :description, :status, :priority, :due_date, :estimated_cost, :position_order
             )
             RETURNING id'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'board_id' => $data['board_id'],
            'department_id' => $data['department_id'],
            'assignee_id' => $data['assignee_id'],
            'title' => $data['title'],
            'description' => $data['description'],
            'status' => $data['status'],
            'priority' => $data['priority'],
            'due_date' => $data['due_date'],
            'estimated_cost' => $data['estimated_cost'],
            'position_order' => $data['position_order'],
        ]);

        $id = (string) $stmt->fetchColumn();
        return $this->findTaskById($tenantId, $id) ?? [];
    }

    public function updateTaskPartial(string $tenantId, string $taskId, array $fields): ?array
    {
        if ($fields === []) {
            return $this->findTaskById($tenantId, $taskId);
        }

        $sets = [];
        $params = [
            'id' => $taskId,
            'tenant_id' => $tenantId,
        ];

        foreach ($fields as $column => $value) {
            $sets[] = "{$column} = :{$column}";
            $params[$column] = $value;
        }

        $sql = 'UPDATE tasks SET ' . implode(', ', $sets) . ' WHERE id = :id AND tenant_id = :tenant_id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $this->findTaskById($tenantId, $taskId);
    }

    public function deleteTask(string $tenantId, string $taskId): bool
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM tasks WHERE id = :id AND tenant_id = :tenant_id'
        );
        $stmt->execute([
            'id' => $taskId,
            'tenant_id' => $tenantId,
        ]);

        return $stmt->rowCount() > 0;
    }

    public function getLookups(string $tenantId): array
    {
        $deptStmt = $this->pdo->prepare(
            'SELECT id, name, cost_center_code
             FROM departments
             WHERE tenant_id = :tenant_id
             ORDER BY name ASC'
        );
        $deptStmt->execute(['tenant_id' => $tenantId]);

        $empStmt = $this->pdo->prepare(
            "SELECT id, full_name, role_title, department_id
             FROM employees
             WHERE tenant_id = :tenant_id AND status = 'ativo'
             ORDER BY full_name ASC"
        );
        $empStmt->execute(['tenant_id' => $tenantId]);

        return [
            'departments' => $deptStmt->fetchAll(),
            'employees' => $empStmt->fetchAll(),
        ];
    }

    private function findTaskById(string $tenantId, string $taskId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT t.id, t.tenant_id, t.board_id, t.department_id, t.assignee_id,
                    t.title, t.description, t.status, t.priority, t.due_date,
                    t.estimated_cost, t.position_order, t.created_at, t.updated_at,
                    e.full_name AS assignee_name,
                    d.name AS department_name,
                    d.cost_center_code AS department_cost_center
             FROM tasks t
             LEFT JOIN employees e ON e.id = t.assignee_id AND e.tenant_id = t.tenant_id
             LEFT JOIN departments d ON d.id = t.department_id AND d.tenant_id = t.tenant_id
             WHERE t.id = :id AND t.tenant_id = :tenant_id
             LIMIT 1'
        );
        $stmt->execute([
            'id' => $taskId,
            'tenant_id' => $tenantId,
        ]);

        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }
}
