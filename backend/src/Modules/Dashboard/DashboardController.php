<?php

declare(strict_types=1);

namespace Echad\Modules\Dashboard;

use Echad\Core\Database;
use PDO;

final class DashboardController
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function summary(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');

        // 1. Tarefas por status + atrasadas
        $taskStmt = $this->pdo->prepare(
            "SELECT
                COUNT(CASE WHEN status = 'pendente' THEN 1 END) AS pendente,
                COUNT(CASE WHEN status = 'em_andamento' THEN 1 END) AS em_andamento,
                COUNT(CASE WHEN status = 'revisao' THEN 1 END) AS revisao,
                COUNT(CASE WHEN status = 'concluido' THEN 1 END) AS concluido,
                COUNT(CASE WHEN status != 'concluido' AND due_date IS NOT NULL AND due_date < CURDATE() THEN 1 END) AS atrasadas
             FROM tasks
             WHERE tenant_id = :tenant_id"
        );
        $taskStmt->execute(['tenant_id' => $tenantId]);
        $tasksSummary = $taskStmt->fetch() ?: [];

        // 2. Documentos e Quadros Visuais
        $docStmt = $this->pdo->prepare(
            "SELECT
                COUNT(CASE WHEN doc_type = 'documento' THEN 1 END) AS documentos,
                COUNT(CASE WHEN doc_type = 'quadro_visual' THEN 1 END) AS quadros_visuais
             FROM documents
             WHERE tenant_id = :tenant_id"
        );
        $docStmt->execute(['tenant_id' => $tenantId]);
        $docsSummary = $docStmt->fetch() ?: [];

        // 3. Headcount ativo e pessoas em férias hoje
        $hrStmt = $this->pdo->prepare(
            "SELECT
                (SELECT COUNT(*) FROM employees WHERE tenant_id = :t1 AND status = 'ativo') AS headcount_ativo,
                (SELECT COUNT(DISTINCT employee_id) FROM employee_leaves
                 WHERE tenant_id = :t2 AND status = 'aprovado' AND CURDATE() BETWEEN start_date AND end_date) AS em_ferias_hoje"
        );
        $hrStmt->execute(['t1' => $tenantId, 't2' => $tenantId]);
        $hrSummary = $hrStmt->fetch() ?: [];

        // 4. Resumo financeiro do mês atual
        $finStmt = $this->pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN entry_type = 'receita' AND status != 'cancelado' THEN amount ELSE 0 END), 0) AS receitas,
                COALESCE(SUM(CASE WHEN entry_type = 'despesa' AND status != 'cancelado' THEN amount ELSE 0 END), 0) AS despesas
             FROM financial_entries
             WHERE tenant_id = :tenant_id
               AND (due_date IS NULL OR (MONTH(due_date) = MONTH(CURDATE()) AND YEAR(due_date) = YEAR(CURDATE())))"
        );
        $finStmt->execute(['tenant_id' => $tenantId]);
        $finRow = $finStmt->fetch() ?: ['receitas' => 0, 'despesas' => 0];
        $receitas = (float) $finRow['receitas'];
        $despesas = (float) $finRow['despesas'];

        // 5. Consumo orçamentário por departamento
        $deptStmt = $this->pdo->prepare(
            "SELECT d.id, d.name, d.budget_limit,
                    COALESCE(SUM(CASE WHEN f.entry_type = 'despesa' AND f.status != 'cancelado' THEN f.amount ELSE 0 END), 0) AS expenses
             FROM departments d
             LEFT JOIN financial_entries f ON f.department_id = d.id AND f.tenant_id = d.tenant_id
             WHERE d.tenant_id = :tenant_id
             GROUP BY d.id, d.name, d.budget_limit
             ORDER BY d.name ASC"
        );
        $deptStmt->execute(['tenant_id' => $tenantId]);
        $deptBudgets = $deptStmt->fetchAll();

        // 6. Próximas 5 entregas críticas
        $upcomingStmt = $this->pdo->prepare(
            "SELECT t.id, t.title, t.status, t.priority, t.due_date, e.full_name AS assignee_name
             FROM tasks t
             LEFT JOIN employees e ON e.id = t.assignee_id AND e.tenant_id = t.tenant_id
             WHERE t.tenant_id = :tenant_id AND t.status != 'concluido' AND t.due_date IS NOT NULL
             ORDER BY t.due_date ASC
             LIMIT 5"
        );
        $upcomingStmt->execute(['tenant_id' => $tenantId]);
        $upcomingTasks = $upcomingStmt->fetchAll();

        echo json_encode([
            'ok' => true,
            'data' => [
                'tasks' => $tasksSummary,
                'docs' => $docsSummary,
                'hr' => $hrSummary,
                'finance' => [
                    'receitas' => $receitas,
                    'despesas' => $despesas,
                    'saldo' => $receitas - $despesas,
                    'by_department' => $deptBudgets,
                ],
                'upcoming_deliveries' => $upcomingTasks,
            ],
        ], JSON_UNESCAPED_UNICODE);
    }
}
