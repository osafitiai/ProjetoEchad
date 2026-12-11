<?php

declare(strict_types=1);

namespace Echad\Modules\HR\Goals;

use Echad\Core\Database;
use PDO;
use Throwable;

final class GoalsController
{
    private PDO $pdo;
    private GoalProgressService $progressService;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
        $this->progressService = new GoalProgressService();
    }

    public function listCycles(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $stmt = $this->pdo->prepare(
            'SELECT c.*, comp.trade_name AS company_name
             FROM hr_goal_cycles c
             LEFT JOIN companies comp ON comp.id = c.company_id AND comp.tenant_id = c.tenant_id
             WHERE c.tenant_id = :t
             ORDER BY c.created_at DESC'
        );
        $stmt->execute(['t' => $tenantId]);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function createCycle(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');
        $body = $this->readJsonBody();

        $title = trim((string) ($body['title'] ?? ''));
        if ($title === '') {
            $this->jsonError(422, 'Título do ciclo é obrigatório.');
            return;
        }

        $stmt = $this->pdo->prepare(
            "INSERT INTO hr_goal_cycles (tenant_id, company_id, title, description, start_date, end_date, status, created_by_user_id)
             VALUES (:t, :c, :title, :desc, :sd, :ed, :st, :uid)
             RETURNING id"
        );
        $stmt->execute([
            't' => $tenantId,
            'c' => $this->nullable($body['company_id'] ?? null),
            'title' => $title,
            'desc' => $this->nullable($body['description'] ?? null),
            'sd' => $this->nullable($body['start_date'] ?? null),
            'ed' => $this->nullable($body['end_date'] ?? null),
            'st' => (string) ($body['status'] ?? 'ativo'),
            'uid' => $userId,
        ]);

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => ['id' => (string) $stmt->fetchColumn()]], JSON_UNESCAPED_UNICODE);
    }

    public function updateCycle(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $this->pdo->prepare(
            'UPDATE hr_goal_cycles SET title = :title, status = :st WHERE id = :id AND tenant_id = :t'
        )->execute([
            'title' => trim((string) ($body['title'] ?? '')),
            'st' => (string) ($body['status'] ?? 'ativo'),
            'id' => $id,
            't' => $tenantId,
        ]);

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function listGoals(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $sql = 'SELECT g.*, e.full_name AS owner_name, c.trade_name AS company_name, d.name AS department_name
                FROM hr_goals g
                INNER JOIN employees e ON e.id = g.owner_employee_id AND e.tenant_id = g.tenant_id
                LEFT JOIN companies c ON c.id = g.company_id AND c.tenant_id = g.tenant_id
                LEFT JOIN departments d ON d.id = g.department_id AND d.tenant_id = g.tenant_id
                WHERE g.tenant_id = :t';

        $params = ['t' => $tenantId];
        if (!empty($_GET['company_id'])) {
            $sql .= ' AND (g.company_id = :cid OR g.scope_level = \'holding\')';
            $params['cid'] = (string) $_GET['company_id'];
        }
        if (!empty($_GET['cycle_id'])) {
            $sql .= ' AND g.cycle_id = :cycle_id';
            $params['cycle_id'] = (string) $_GET['cycle_id'];
        }

        $sql .= ' ORDER BY g.created_at DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $goals = $stmt->fetchAll();

        foreach ($goals as &$g) {
            $krStmt = $this->pdo->prepare('SELECT * FROM hr_goal_key_results WHERE goal_id = :gid AND tenant_id = :t');
            $krStmt->execute(['gid' => $g['id'], 't' => $tenantId]);
            $g['key_results'] = $krStmt->fetchAll();
        }

        echo json_encode(['ok' => true, 'data' => $goals], JSON_UNESCAPED_UNICODE);
    }

    public function createGoal(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $title = trim((string) ($body['title'] ?? ''));
        $scope = GoalScopeLevel::tryFrom((string) ($body['scope_level'] ?? 'individual'));
        $ownerId = trim((string) ($body['owner_employee_id'] ?? ''));

        if ($title === '' || $scope === null || $ownerId === '') {
            $this->jsonError(422, 'Título, escopo e responsável são obrigatórios.');
            return;
        }

        $this->pdo->beginTransaction();
        try {
            $gStmt = $this->pdo->prepare(
                "INSERT INTO hr_goals (
                    tenant_id, cycle_id, parent_goal_id, scope_level, company_id,
                    department_id, owner_employee_id, title, description, weight, due_date
                 ) VALUES (
                    :t, :cycle, :parent, :scope, :cid, :did, :owner, :title, :desc, :weight, :due
                 )
                 RETURNING id"
            );
            $gStmt->execute([
                't' => $tenantId,
                'cycle' => $this->nullable($body['cycle_id'] ?? null),
                'parent' => $this->nullable($body['parent_goal_id'] ?? null),
                'scope' => $scope->value,
                'cid' => $this->nullable($body['company_id'] ?? null),
                'did' => $this->nullable($body['department_id'] ?? null),
                'owner' => $ownerId,
                'title' => $title,
                'desc' => $this->nullable($body['description'] ?? null),
                'weight' => (float) ($body['weight'] ?? 100),
                'due' => $this->nullable($body['due_date'] ?? null),
            ]);
            $goalId = (string) $gStmt->fetchColumn();

            $krs = is_array($body['key_results'] ?? null) ? $body['key_results'] : [];
            foreach ($krs as $kr) {
                $krTitle = trim((string) ($kr['title'] ?? ''));
                if ($krTitle === '') continue;
                $mType = KeyResultMetricType::tryFrom((string) ($kr['metric_type'] ?? 'percentual')) ?? KeyResultMetricType::PERCENTUAL;

                $krStmt = $this->pdo->prepare(
                    'INSERT INTO hr_goal_key_results (
                        tenant_id, goal_id, title, metric_type, start_value, target_value, unit_label, linked_board_id
                     ) VALUES (
                        :t, :gid, :title, :mt, :sv, :tv, :unit, :bid
                     )
                     RETURNING id'
                );
                $krStmt->execute([
                    't' => $tenantId,
                    'gid' => $goalId,
                    'title' => $krTitle,
                    'mt' => $mType->value,
                    'sv' => (float) ($kr['start_value'] ?? 0),
                    'tv' => (float) ($kr['target_value'] ?? 100),
                    'unit' => $this->nullable($kr['unit_label'] ?? '%'),
                    'bid' => $this->nullable($kr['linked_board_id'] ?? null),
                ]);
                $this->progressService->recalculateKeyResult($tenantId, (string) $krStmt->fetchColumn());
            }

            $this->pdo->commit();
            http_response_code(201);
            echo json_encode(['ok' => true, 'data' => ['id' => $goalId]], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function checkin(array $authUser, string $krId): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');
        $body = $this->readJsonBody();

        $empStmt = $this->pdo->prepare('SELECT id FROM employees WHERE user_id = :u AND tenant_id = :t LIMIT 1');
        $empStmt->execute(['u' => $userId, 't' => $tenantId]);
        $empId = (string) $empStmt->fetchColumn();

        $krStmt = $this->pdo->prepare('SELECT * FROM hr_goal_key_results WHERE id = :id AND tenant_id = :t LIMIT 1');
        $krStmt->execute(['id' => $krId, 't' => $tenantId]);
        $kr = $krStmt->fetch();
        if (!$kr) {
            $this->jsonError(404, 'Resultado-Chave não encontrado.');
            return;
        }

        $newVal = (float) ($body['new_value'] ?? $kr['current_value']);
        $health = GoalHealthStatus::tryFrom((string) ($body['health_status'] ?? 'no_prazo')) ?? GoalHealthStatus::NO_PRAZO;
        $comment = trim((string) ($body['comment'] ?? 'Atualização de progresso'));

        if ($empId !== '') {
            $this->pdo->prepare(
                'INSERT INTO hr_goal_checkins (tenant_id, key_result_id, author_employee_id, previous_value, new_value, health_status, comment)
                 VALUES (:t, :krid, :eid, :pv, :nv, :hs, :c)'
            )->execute([
                't' => $tenantId,
                'krid' => $krId,
                'eid' => $empId,
                'pv' => (float) $kr['current_value'],
                'nv' => $newVal,
                'hs' => $health->value,
                'c' => $comment,
            ]);
        }

        $this->pdo->prepare('UPDATE hr_goal_key_results SET current_value = :nv WHERE id = :id AND tenant_id = :t')
            ->execute(['nv' => $newVal, 'id' => $krId, 't' => $tenantId]);

        $this->pdo->prepare('UPDATE hr_goals SET health_status = :hs WHERE id = :gid AND tenant_id = :t')
            ->execute(['hs' => $health->value, 'gid' => $kr['goal_id'], 't' => $tenantId]);

        $this->progressService->recalculateKeyResult($tenantId, $krId);
        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function engagementAnalytics(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');

        $fbTotal = (int) $this->pdo->query("SELECT COUNT(*) FROM hr_feedbacks WHERE tenant_id = '{$tenantId}'")->fetchColumn();
        $annReads = (int) $this->pdo->query("SELECT COUNT(*) FROM hr_announcement_reads WHERE tenant_id = '{$tenantId}' AND acknowledged = 1")->fetchColumn();

        $goalsStmt = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total_goals,
                ROUND(AVG(progress_percent), 1) AS avg_progress,
                COUNT(CASE WHEN health_status = 'no_prazo' THEN 1 END) AS no_prazo,
                COUNT(CASE WHEN health_status = 'em_atencao' THEN 1 END) AS em_atencao,
                COUNT(CASE WHEN health_status = 'critico' THEN 1 END) AS critico,
                COUNT(CASE WHEN health_status = 'concluido' THEN 1 END) AS concluido
             FROM hr_goals WHERE tenant_id = :t"
        );
        $goalsStmt->execute(['t' => $tenantId]);

        $cvStmt = $this->pdo->prepare(
            'SELECT cv.title, cv.badge_color, COUNT(f.id) AS total
             FROM hr_cultural_values cv
             LEFT JOIN hr_feedbacks f ON f.cultural_value_id = cv.id AND f.tenant_id = cv.tenant_id
             WHERE cv.tenant_id = :t
             GROUP BY cv.id, cv.title, cv.badge_color
             ORDER BY total DESC'
        );
        $cvStmt->execute(['t' => $tenantId]);

        echo json_encode([
            'ok' => true,
            'data' => [
                'feedbacks_total' => $fbTotal,
                'announcements_acknowledged' => $annReads,
                'goals' => $goalsStmt->fetch() ?: [],
                'cultural_values_ranking' => $cvStmt->fetchAll(),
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
