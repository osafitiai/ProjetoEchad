<?php

declare(strict_types=1);

namespace Echad\Controllers;

use Echad\Config\Database;
use Echad\Middleware\AuthMiddleware;

final class RhController extends BaseController
{
    public function listEmployees(): void
    {
        $user = AuthMiddleware::authenticate(['rh', 'gestor']);
        $pdo = Database::getConnection();

        if ($user['access_level'] === 'gestor' && !empty($user['department_id'])) {
            $stmt = $pdo->prepare(
                'SELECT id, department_id, full_name, role_title, email, access_level, hire_date, status
                 FROM employees WHERE department_id = :department_id ORDER BY full_name'
            );
            $stmt->execute(['department_id' => $user['department_id']]);
        } else {
            $stmt = $pdo->query(
                'SELECT id, department_id, full_name, role_title, email, access_level, hire_date, status
                 FROM employees ORDER BY full_name'
            );
        }

        $this->json(200, ['colaboradores' => $stmt->fetchAll()]);
    }
}
