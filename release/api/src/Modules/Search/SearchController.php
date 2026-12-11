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
                    'it_assets' => [],
                    'it_contracts' => [],
                    'it_credentials' => [],
                    'it_tickets' => [],
                    'hr_announcements' => [],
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
        if (in_array($role, ['ADMIN', 'MANAGER', 'FINANCE', 'FINANCEIRO'], true)) {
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

        $companyId = !empty($_GET['company_id']) ? (string) $_GET['company_id'] : null;
        $companySql = $companyId ? ' AND company_id = :company_id' : '';

        $assetParams = ['tenant_id' => $tenantId, 'q1' => $like, 'q2' => $like, 'q3' => $like];
        if ($companyId) $assetParams['company_id'] = $companyId;
        $assetStmt = $this->pdo->prepare(
            "SELECT id, asset_tag, manufacturer, model, serial_number
             FROM it_assets
             WHERE tenant_id = :tenant_id {$companySql}
               AND (asset_tag LIKE :q1 OR model LIKE :q2 OR serial_number LIKE :q3)
             ORDER BY created_at DESC
             LIMIT 5"
        );
        $assetStmt->execute($assetParams);

        $contractParams = ['tenant_id' => $tenantId, 'q1' => $like, 'q2' => $like];
        if ($companyId) $contractParams['company_id'] = $companyId;
        $contractStmt = $this->pdo->prepare(
            "SELECT id, system_name, vendor_name, status
             FROM it_contracts
             WHERE tenant_id = :tenant_id {$companySql}
               AND (system_name LIKE :q1 OR vendor_name LIKE :q2)
             ORDER BY renewal_date ASC
             LIMIT 5"
        );
        $contractStmt->execute($contractParams);

        $credParams = ['tenant_id' => $tenantId, 'q' => $like];
        if ($companyId) $credParams['company_id'] = $companyId;
        $credStmt = $this->pdo->prepare(
            "SELECT id, system_name, access_url
             FROM it_credentials
             WHERE tenant_id = :tenant_id {$companySql} AND system_name LIKE :q
             ORDER BY system_name ASC
             LIMIT 5"
        );
        $credStmt->execute($credParams);

        $ticketParams = ['tenant_id' => $tenantId, 'q1' => $like, 'q2' => $like];
        if ($companyId) $ticketParams['company_id'] = $companyId;
        $ticketStmt = $this->pdo->prepare(
            "SELECT id, ticket_code, subject, status, priority
             FROM it_tickets
             WHERE tenant_id = :tenant_id {$companySql}
               AND (ticket_code LIKE :q1 OR subject LIKE :q2)
             ORDER BY created_at DESC
             LIMIT 5"
        );
        $ticketStmt->execute($ticketParams);

        $annStmt = $this->pdo->prepare(
            "SELECT id, title, origin_scope
             FROM hr_announcements
             WHERE tenant_id = :tenant_id AND status = 'publicado' AND title LIKE :q
             ORDER BY published_at DESC
             LIMIT 5"
        );
        $annStmt->execute(['tenant_id' => $tenantId, 'q' => $like]);

        echo json_encode([
            'ok' => true,
            'data' => [
                'tasks' => $taskStmt->fetchAll(),
                'documents' => $docStmt->fetchAll(),
                'employees' => $empStmt->fetchAll(),
                'financial_entries' => $financeEntries,
                'it_assets' => $assetStmt->fetchAll(),
                'it_contracts' => $contractStmt->fetchAll(),
                'it_credentials' => $credStmt->fetchAll(),
                'it_tickets' => $ticketStmt->fetchAll(),
                'hr_announcements' => $annStmt->fetchAll(),
            ],
        ], JSON_UNESCAPED_UNICODE);
    }
}
