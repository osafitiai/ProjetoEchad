<?php

declare(strict_types=1);

namespace Echad\Modules\HR;

use Echad\Core\Database;
use PDO;

final class HrController
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    // --- DEPARTAMENTOS ---
    public function listDepartments(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $stmt = $this->pdo->prepare(
            'SELECT id, tenant_id, name, cost_center_code, budget_limit, created_at
             FROM departments
             WHERE tenant_id = :tenant_id
             ORDER BY name ASC'
        );
        $stmt->execute(['tenant_id' => $tenantId]);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function createDepartment(array $authUser): void
    {
        $this->requireAdminOrManager($authUser);
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $name = trim((string) ($body['name'] ?? ''));
        $code = trim((string) ($body['cost_center_code'] ?? ''));
        $budget = (float) ($body['budget_limit'] ?? 0);

        if ($name === '' || $code === '') {
            $this->jsonError(422, 'Nome e código do centro de custo são obrigatórios.');
            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO departments (tenant_id, name, cost_center_code, budget_limit)
             VALUES (:tenant_id, :name, :code, :budget)
             RETURNING id, tenant_id, name, cost_center_code, budget_limit, created_at'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'name' => $name,
            'code' => $code,
            'budget' => $budget,
        ]);

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => $stmt->fetch()], JSON_UNESCAPED_UNICODE);
    }

    public function updateDepartment(array $authUser, string $id): void
    {
        $this->requireAdminOrManager($authUser);
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $name = trim((string) ($body['name'] ?? ''));
        $code = trim((string) ($body['cost_center_code'] ?? ''));
        $budget = (float) ($body['budget_limit'] ?? 0);

        if ($name === '' || $code === '') {
            $this->jsonError(422, 'Nome e código do centro de custo são obrigatórios.');
            return;
        }

        $stmt = $this->pdo->prepare(
            'UPDATE departments
             SET name = :name, cost_center_code = :code, budget_limit = :budget
             WHERE id = :id AND tenant_id = :tenant_id'
        );
        $stmt->execute([
            'name' => $name,
            'code' => $code,
            'budget' => $budget,
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function deleteDepartment(array $authUser, string $id): void
    {
        $this->requireAdminOrManager($authUser);
        $tenantId = (string) ($authUser['tenant_id'] ?? '');

        $stmt = $this->pdo->prepare('DELETE FROM departments WHERE id = :id AND tenant_id = :tenant_id');
        $stmt->execute(['id' => $id, 'tenant_id' => $tenantId]);

        if ($stmt->rowCount() === 0) {
            $this->jsonError(404, 'Departamento não encontrado.');
            return;
        }

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    // --- COLABORADORES ---
    public function listEmployees(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $stmt = $this->pdo->prepare(
            'SELECT e.id, e.tenant_id, e.user_id, e.department_id, e.full_name,
                    e.role_title, e.email, e.hire_date, e.status, e.created_at,
                    d.name AS department_name
             FROM employees e
             LEFT JOIN departments d ON d.id = e.department_id AND d.tenant_id = e.tenant_id
             WHERE e.tenant_id = :tenant_id
             ORDER BY e.full_name ASC'
        );
        $stmt->execute(['tenant_id' => $tenantId]);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function createEmployee(array $authUser): void
    {
        $this->requireAdminOrManager($authUser);
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $fullName = trim((string) ($body['full_name'] ?? ''));
        $roleTitle = trim((string) ($body['role_title'] ?? ''));
        $email = trim((string) ($body['email'] ?? ''));

        if ($fullName === '' || $roleTitle === '' || $email === '') {
            $this->jsonError(422, 'Nome completo, cargo e e-mail são obrigatórios.');
            return;
        }

        $status = (string) ($body['status'] ?? 'ativo');
        if (!in_array($status, ['ativo', 'ferias', 'afastado', 'desligado'], true)) {
            $this->jsonError(422, 'Status de colaborador inválido.');
            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO employees (tenant_id, user_id, department_id, full_name, role_title, email, hire_date, status)
             VALUES (:tenant_id, :user_id, :department_id, :full_name, :role_title, :email, :hire_date, :status)
             RETURNING id'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'user_id' => $this->nullable($body['user_id'] ?? null),
            'department_id' => $this->nullable($body['department_id'] ?? null),
            'full_name' => $fullName,
            'role_title' => $roleTitle,
            'email' => $email,
            'hire_date' => $this->nullable($body['hire_date'] ?? null),
            'status' => $status,
        ]);

        $empId = (string) $stmt->fetchColumn();

        if ($status === 'ativo' && $this->nullable($body['company_id'] ?? null) !== null) {
            $this->createHrLifecycleTickets($tenantId, (string) $body['company_id'], $empId, $fullName, 'onboarding');
        }

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => ['id' => $empId]], JSON_UNESCAPED_UNICODE);
    }

    public function updateEmployee(array $authUser, string $id): void
    {
        $this->requireAdminOrManager($authUser);
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $stmt = $this->pdo->prepare(
            'UPDATE employees
             SET user_id = :user_id,
                 department_id = :department_id,
                 full_name = :full_name,
                 role_title = :role_title,
                 email = :email,
                 hire_date = :hire_date,
                 status = :status
             WHERE id = :id AND tenant_id = :tenant_id'
        );
        $status = (string) ($body['status'] ?? 'ativo');
        $stmt->execute([
            'user_id' => $this->nullable($body['user_id'] ?? null),
            'department_id' => $this->nullable($body['department_id'] ?? null),
            'full_name' => trim((string) ($body['full_name'] ?? '')),
            'role_title' => trim((string) ($body['role_title'] ?? '')),
            'email' => trim((string) ($body['email'] ?? '')),
            'hire_date' => $this->nullable($body['hire_date'] ?? null),
            'status' => $status,
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        if ($status === 'desligado') {
            $cStmt = $this->pdo->prepare('SELECT company_id, full_name FROM employees WHERE id = :id AND tenant_id = :t LIMIT 1');
            $cStmt->execute(['id' => $id, 't' => $tenantId]);
            $empRow = $cStmt->fetch();
            if ($empRow && !empty($empRow['company_id'])) {
                $this->createHrLifecycleTickets($tenantId, (string) $empRow['company_id'], $id, (string) $empRow['full_name'], 'offboarding');
            }
        }

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    private function createHrLifecycleTickets(string $tenantId, string $companyId, string $empId, string $empName, string $type): void
    {
        $defs = $type === 'onboarding'
            ? [
                ['queue' => 'ti_interno', 'cat' => 'acessos_permissoes', 'prio' => 'P3', 'subj' => "Provisionamento de Contas, E-mail e Acessos ERP — {$empName}"],
                ['queue' => 'resolve', 'cat' => 'hardware_posto', 'prio' => 'P3', 'subj' => "Preparação e Entrega de Estação de Trabalho — {$empName}"],
            ]
            : [
                ['queue' => 'ti_interno', 'cat' => 'seguranca', 'prio' => 'P1', 'subj' => "Revogação Imediata de Acessos, Senhas e Licenças — {$empName}"],
                ['queue' => 'resolve', 'cat' => 'hardware_posto', 'prio' => 'P2', 'subj' => "Recolha de Equipamentos e Ativos Vinculados — {$empName}"],
            ];

        foreach ($defs as $d) {
            $seq = (int) $this->pdo->query("SELECT COUNT(*) FROM it_tickets WHERE tenant_id = '{$tenantId}'")->fetchColumn() + 1;
            $code = sprintf('OSA-%s-%04d', date('Y'), $seq);
            $this->pdo->prepare(
                "INSERT INTO it_tickets (
                    ticket_code, tenant_id, company_id, requester_employee_id, assigned_queue,
                    category, affected_scope, work_impact, priority, status, subject, description,
                    first_response_due_at, resolution_due_at
                 ) VALUES (
                    :code, :t, :c, :emp, :q, :cat, 'individual', 'duvida_solicitacao', :prio, 'aberto', :subj, :subj,
                    DATE_ADD(NOW(), INTERVAL 1 HOUR), DATE_ADD(NOW(), INTERVAL 8 HOUR)
                 )"
            )->execute([
                'code' => $code,
                't' => $tenantId,
                'c' => $companyId,
                'emp' => $empId,
                'q' => $d['queue'],
                'cat' => $d['cat'],
                'prio' => $d['prio'],
                'subj' => $d['subj'],
            ]);
        }
    }

    public function deleteEmployee(array $authUser, string $id): void
    {
        $this->requireAdminOrManager($authUser);
        $tenantId = (string) ($authUser['tenant_id'] ?? '');

        $stmt = $this->pdo->prepare('DELETE FROM employees WHERE id = :id AND tenant_id = :tenant_id');
        $stmt->execute(['id' => $id, 'tenant_id' => $tenantId]);

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    // --- CARGA DE TRABALHO ---
    public function workload(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $stmt = $this->pdo->prepare(
            "SELECT e.id AS employee_id, e.full_name, e.role_title, d.name AS department_name,
                    COUNT(CASE WHEN t.id IS NOT NULL AND t.status != 'concluido' THEN 1 END) AS open_tasks,
                    COUNT(CASE WHEN t.id IS NOT NULL AND t.status != 'concluido' AND t.due_date IS NOT NULL AND t.due_date < CURDATE() THEN 1 END) AS overdue_tasks
             FROM employees e
             LEFT JOIN departments d ON d.id = e.department_id AND d.tenant_id = e.tenant_id
             LEFT JOIN tasks t ON t.assignee_id = e.id AND t.tenant_id = e.tenant_id
             WHERE e.tenant_id = :tenant_id AND e.status = 'ativo'
             GROUP BY e.id, e.full_name, e.role_title, d.name
             ORDER BY open_tasks DESC, e.full_name ASC"
        );
        $stmt->execute(['tenant_id' => $tenantId]);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    // --- AUSÊNCIAS / FÉRIAS ---
    public function listLeaves(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $stmt = $this->pdo->prepare(
            'SELECT l.id, l.tenant_id, l.employee_id, l.leave_type, l.start_date, l.end_date,
                    l.status, l.notes, l.created_at, e.full_name AS employee_name
             FROM employee_leaves l
             INNER JOIN employees e ON e.id = l.employee_id AND e.tenant_id = l.tenant_id
             WHERE l.tenant_id = :tenant_id
             ORDER BY l.start_date DESC'
        );
        $stmt->execute(['tenant_id' => $tenantId]);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function createLeave(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $employeeId = trim((string) ($body['employee_id'] ?? ''));
        $leaveType = (string) ($body['leave_type'] ?? 'ferias');
        $startDate = trim((string) ($body['start_date'] ?? ''));
        $endDate = trim((string) ($body['end_date'] ?? ''));

        if ($employeeId === '' || $startDate === '' || $endDate === '') {
            $this->jsonError(422, 'Colaborador, data inicial e data final são obrigatórios.');
            return;
        }

        $stmt = $this->pdo->prepare(
            "INSERT INTO employee_leaves (tenant_id, employee_id, leave_type, start_date, end_date, status, notes)
             VALUES (:tenant_id, :employee_id, :leave_type, :start_date, :end_date, 'solicitado', :notes)
             RETURNING id"
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'employee_id' => $employeeId,
            'leave_type' => $leaveType,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'notes' => $this->nullable($body['notes'] ?? null),
        ]);

        $empId = (string) $stmt->fetchColumn();

        if ($status === 'ativo' && $this->nullable($body['company_id'] ?? null) !== null) {
            $this->createHrLifecycleTickets($tenantId, (string) $body['company_id'], $empId, $fullName, 'onboarding');
        }

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => ['id' => $empId]], JSON_UNESCAPED_UNICODE);
    }

    public function updateLeaveStatus(array $authUser, string $id): void
    {
        $this->requireAdminOrManager($authUser);
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();
        $status = (string) ($body['status'] ?? '');

        if (!in_array($status, ['solicitado', 'aprovado', 'recusado'], true)) {
            $this->jsonError(422, 'Status de ausência inválido.');
            return;
        }

        $stmt = $this->pdo->prepare(
            'UPDATE employee_leaves SET status = :status WHERE id = :id AND tenant_id = :tenant_id'
        );
        $stmt->execute(['status' => $status, 'id' => $id, 'tenant_id' => $tenantId]);

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    private function requireAdminOrManager(array $authUser): void
    {
        $role = strtoupper((string) ($authUser['role'] ?? 'USER'));
        if (!in_array($role, ['ADMIN', 'MANAGER', 'RH'], true)) {
            throw new \RuntimeException('Permissão insuficiente para esta operação.', 403);
        }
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
