<?php

declare(strict_types=1);

namespace Echad\Modules\IT;

use Echad\Core\Database;
use PDO;

final class CompaniesController
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function list(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $stmt = $this->pdo->prepare(
            'SELECT id, tenant_id, legal_name, trade_name, cnpj, active, created_at
             FROM companies
             WHERE tenant_id = :tenant_id
             ORDER BY trade_name ASC'
        );
        $stmt->execute(['tenant_id' => $tenantId]);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function create(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $raw = file_get_contents('php://input') ?: '';
        $body = json_decode($raw, true);
        if (!is_array($body)) {
            $body = [];
        }

        $legalName = trim((string) ($body['legal_name'] ?? ''));
        $tradeName = trim((string) ($body['trade_name'] ?? ''));
        $cnpj = trim((string) ($body['cnpj'] ?? ''));

        if ($legalName === '' || $tradeName === '' || $cnpj === '') {
            http_response_code(422);
            echo json_encode([
                'ok' => false,
                'error' => 'Razão social, nome fantasia e CNPJ são obrigatórios.',
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO companies (tenant_id, legal_name, trade_name, cnpj, active)
             VALUES (:tenant_id, :legal_name, :trade_name, :cnpj, 1)
             RETURNING id, tenant_id, legal_name, trade_name, cnpj, active, created_at'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'legal_name' => $legalName,
            'trade_name' => $tradeName,
            'cnpj' => $cnpj,
        ]);

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => $stmt->fetch()], JSON_UNESCAPED_UNICODE);
    }
}
