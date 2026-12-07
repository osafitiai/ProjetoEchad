<?php

declare(strict_types=1);

namespace Echad\Modules\Search;

use Echad\Core\Database;
use PDO;

final class SearchController
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function search(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $role = strtoupper((string) ($authUser['role'] ?? 'USER'));
        $term = trim((string) ($_GET['q'] ?? ''));

        if ($term === '') {
            echo json_encode([
                'ok' => true,
                'data' => [
                    'tasks' => [],
                    'documents' => [],
                    'employees' => [],
                    'financial_entries' => [],
                ],
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        $like = '%' . $term . '%';

        $taskStmt = $this->pdo->prepare(
            'SELECT id, title, status, priority
             FROM tasks
             WHERE tenant_id = :tenant_id AND title LIKE :q
             ORDER BY updated_at DESC
             LIMIT 5'
        );
        $taskStmt->execute(['tenant_id' => $tenantId, 'q' => $like]);

        $docStmt = $this->pdo->prepare(
            'SELECT id, title, doc_type
             FROM documents
             WHERE tenant_id = :tenant_id AND title LIKE :q
             ORDER BY updated_at DESC
             LIMIT 5'
        );
        $docStmt->execute(['tenant_id' => $tenantId, 'q' => $like]);

        $empStmt = $this->pdo->prepare(
            'SELECT id, full_name, role_title, email
             FROM employees
             WHERE tenant_id = :tenant_id AND (full_name LIKE :q1 OR email LIKE :q2)
             ORDER BY full_name ASC
             LIMIT 5'
        );
        $empStmt->execute(['tenant_id' => $tenantId, 'q1' => $like, 'q2' => $like]);

        $financeEntries = [];
        if (in_array($role, ['ADMIN', 'MANAGER', 'FINANCE'], true)) {
            $finStmt = $this->pdo->prepare(
                'SELECT id, description, entry_type, amount, status
                 FROM financial_entries
                 WHERE tenant_id = :tenant_id AND description LIKE :q
                 ORDER BY created_at DESC
                 LIMIT 5'
            );
            $finStmt->execute(['tenant_id' => $tenantId, 'q' => $like]);
            $financeEntries = $finStmt->fetchAll();
        }

        echo json_encode([
            'ok' => true,
            'data' => [
                'tasks' => $taskStmt->fetchAll(),
                'documents' => $docStmt->fetchAll(),
                'employees' => $empStmt->fetchAll(),
                'financial_entries' => $financeEntries,
            ],
        ], JSON_UNESCAPED_UNICODE);
    }
}
