<?php

declare(strict_types=1);

namespace Echad\Controllers;

use Echad\Config\Database;
use Echad\Middleware\AuthMiddleware;

final class FinanceiroController extends BaseController
{
    public function listEntries(): void
    {
        AuthMiddleware::authenticate(['financeiro']);
        $pdo = Database::getConnection();
        $stmt = $pdo->query('SELECT * FROM financial_entries ORDER BY due_date ASC');

        $this->json(200, ['lancamentos' => $stmt->fetchAll()]);
    }
}
