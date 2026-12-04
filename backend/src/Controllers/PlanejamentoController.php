<?php

declare(strict_types=1);

namespace Echad\Controllers;

use Echad\Config\Database;
use Echad\Middleware\AuthMiddleware;

final class PlanejamentoController extends BaseController
{
    public function listTasks(): void
    {
        $user = AuthMiddleware::authenticate();
        $pdo = Database::getConnection();

        if ($user['access_level'] === 'admin') {
            $stmt = $pdo->query('SELECT * FROM tasks ORDER BY created_at DESC');
        } else {
            $stmt = $pdo->prepare(
                'SELECT * FROM tasks WHERE department_id = :department_id OR assignee_id = :user_id ORDER BY created_at DESC'
            );
            $stmt->execute([
                'department_id' => $user['department_id'] ?? null,
                'user_id' => $user['sub'],
            ]);
        }

        $this->json(200, ['tarefas' => $stmt->fetchAll()]);
    }
}
