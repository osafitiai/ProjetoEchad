<?php

declare(strict_types=1);

namespace Echad\Modules\HR\Goals;

use Echad\Core\Database;
use PDO;

final class GoalProgressService
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function recalculateKeyResult(string $tenantId, string $krId): void
    {
        $stmt = $this->pdo->prepare('SELECT * FROM hr_goal_key_results WHERE id = :id AND tenant_id = :t LIMIT 1');
        $stmt->execute(['id' => $krId, 't' => $tenantId]);
        $kr = $stmt->fetch();
        if (!$kr) {
            return;
        }

        $current = (float) $kr['current_value'];
        $start = (float) $kr['start_value'];
        $target = (float) $kr['target_value'];

        if ($kr['metric_type'] === KeyResultMetricType::TAREFAS_PLANEJAMENTO->value && !empty($kr['linked_board_id'])) {
            $tStmt = $this->pdo->prepare(
                "SELECT COUNT(*) AS total, COUNT(CASE WHEN status = 'concluido' THEN 1 END) AS done
                 FROM tasks WHERE board_id = :bid AND tenant_id = :t"
            );
            $tStmt->execute(['bid' => $kr['linked_board_id'], 't' => $tenantId]);
            $row = $tStmt->fetch();
            $total = (int) ($row['total'] ?? 0);
            $done = (int) ($row['done'] ?? 0);
            $current = (float) $done;
            $progress = $total > 0 ? round(($done / $total) * 100, 2) : 0.0;
        } elseif ($kr['metric_type'] === KeyResultMetricType::BINARIO->value) {
            $progress = $current >= $target ? 100.0 : 0.0;
        } else {
            $den = $target - $start;
            $progress = $den != 0.0 ? round((($current - $start) / $den) * 100, 2) : 0.0;
        }

        $progress = max(0.0, min(100.0, $progress));

        $this->pdo->prepare(
            'UPDATE hr_goal_key_results SET current_value = :cv, progress_percent = :pp WHERE id = :id AND tenant_id = :t'
        )->execute(['cv' => $current, 'pp' => $progress, 'id' => $krId, 't' => $tenantId]);

        $this->recalculateGoal($tenantId, (string) $kr['goal_id']);
    }

    public function recalculateGoal(string $tenantId, string $goalId): void
    {
        $stmt = $this->pdo->prepare(
            'SELECT AVG(progress_percent) FROM hr_goal_key_results WHERE goal_id = :gid AND tenant_id = :t'
        );
        $stmt->execute(['gid' => $goalId, 't' => $tenantId]);
        $avg = round((float) ($stmt->fetchColumn() ?? 0), 2);

        $this->pdo->prepare(
            'UPDATE hr_goals SET progress_percent = :pp WHERE id = :id AND tenant_id = :t'
        )->execute(['pp' => $avg, 'id' => $goalId, 't' => $tenantId]);

        $pStmt = $this->pdo->prepare('SELECT parent_goal_id FROM hr_goals WHERE id = :id AND tenant_id = :t LIMIT 1');
        $pStmt->execute(['id' => $goalId, 't' => $tenantId]);
        $parentId = $pStmt->fetchColumn();
        if ($parentId) {
            $cStmt = $this->pdo->prepare(
                'SELECT AVG(progress_percent) FROM hr_goals WHERE parent_goal_id = :pid AND tenant_id = :t'
            );
            $cStmt->execute(['pid' => $parentId, 't' => $tenantId]);
            $parentAvg = round((float) ($cStmt->fetchColumn() ?? 0), 2);
            $this->pdo->prepare(
                'UPDATE hr_goals SET progress_percent = :pp WHERE id = :id AND tenant_id = :t'
            )->execute(['pp' => $parentAvg, 'id' => $parentId, 't' => $tenantId]);
        }
    }
}
