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

    public function offboard(array $authUser, string $companyId): void
    {
        $role = strtoupper((string) ($authUser['role'] ?? ''));
        if (!in_array($role, ['ADMIN', 'ADMIN_TI'], true)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Acesso restrito a ADMIN ou ADMIN_TI.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $this->pdo->beginTransaction();
        try {
            // 1. Inativa a empresa preservando histórico
            $this->pdo->prepare('UPDATE companies SET active = 0 WHERE id = :id AND tenant_id = :t')
                ->execute(['id' => $companyId, 't' => $tenantId]);

            // 2. Remove vínculos multiempresa ativos
            $this->pdo->prepare('DELETE FROM employee_companies WHERE company_id = :cid AND tenant_id = :t')
                ->execute(['cid' => $companyId, 't' => $tenantId]);

            // 3. Inativa usuários exclusivos e marca colaboradores como desligados
            $this->pdo->prepare(
                'UPDATE users u
                 INNER JOIN employees e ON e.user_id = u.id AND e.tenant_id = u.tenant_id
                 SET u.active = 0
                 WHERE e.company_id = :cid AND e.tenant_id = :t'
            )->execute(['cid' => $companyId, 't' => $tenantId]);

            $this->pdo->prepare(
                "UPDATE employees SET status = 'desligado' WHERE company_id = :cid AND tenant_id = :t"
            )->execute(['cid' => $companyId, 't' => $tenantId]);

            // 4. Cancela contratos recorrentes e desativa automações de RH da empresa
            $this->pdo->prepare(
                "UPDATE it_contracts SET status = 'cancelado' WHERE company_id = :cid AND tenant_id = :t"
            )->execute(['cid' => $companyId, 't' => $tenantId]);

            $this->pdo->prepare(
                'UPDATE hr_automation_rules SET active = 0 WHERE company_id = :cid AND tenant_id = :t'
            )->execute(['cid' => $companyId, 't' => $tenantId]);

            $this->pdo->commit();
            echo json_encode(['ok' => true, 'message' => 'Empresa desligada com segurança.'], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
