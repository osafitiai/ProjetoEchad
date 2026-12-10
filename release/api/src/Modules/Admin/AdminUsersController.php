<?php

declare(strict_types=1);

namespace Echad\Modules\Admin;

use Echad\Core\Database;
use PDO;
use RuntimeException;

final class AdminUsersController
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function listUsers(array $authUser): void
    {
        $this->requireAdmin($authUser);
        $tenantId = (string) ($authUser['tenant_id'] ?? '');

        $stmt = $this->pdo->prepare(
            'SELECT id, tenant_id, name, email, role_code, active, created_at
             FROM users
             WHERE tenant_id = :tenant_id
             ORDER BY created_at DESC'
        );
        $stmt->execute(['tenant_id' => $tenantId]);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function createUser(array $authUser): void
    {
        $this->requireAdmin($authUser);
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $name = trim((string) ($body['name'] ?? ''));
        $email = trim((string) ($body['email'] ?? ''));
        $password = (string) ($body['password'] ?? '');
        $roleCode = strtoupper(trim((string) ($body['role_code'] ?? 'USER')));

        if ($name === '' || $email === '' || $password === '') {
            $this->jsonError(422, 'Nome, e-mail e senha são obrigatórios.');
            return;
        }

        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

        $stmt = $this->pdo->prepare(
            'INSERT INTO users (tenant_id, name, email, password_hash, role_code, active)
             VALUES (:tenant_id, :name, :email, :password_hash, :role_code, 1)
             RETURNING id, tenant_id, name, email, role_code, active, created_at'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'name' => $name,
            'email' => $email,
            'password_hash' => $hash,
            'role_code' => $roleCode,
        ]);

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => $stmt->fetch()], JSON_UNESCAPED_UNICODE);
    }

    public function updateUser(array $authUser, string $id): void
    {
        $this->requireAdmin($authUser);
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $sets = [];
        $params = ['id' => $id, 'tenant_id' => $tenantId];

        if (array_key_exists('role_code', $body)) {
            $sets[] = 'role_code = :role_code';
            $params['role_code'] = strtoupper(trim((string) $body['role_code']));
        }
        if (array_key_exists('active', $body)) {
            $sets[] = 'active = :active';
            $params['active'] = (int) ((bool) $body['active']);
        }

        if ($sets === []) {
            $this->jsonError(422, 'Nenhum campo para atualizar.');
            return;
        }

        $sql = 'UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = :id AND tenant_id = :tenant_id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    private function requireAdmin(array $authUser): void
    {
        if (strtoupper((string) ($authUser['role'] ?? '')) !== 'ADMIN') {
            throw new RuntimeException('Acesso restrito a administradores.', 403);
        }
    }

    private function readJsonBody(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function jsonError(int $status, string $message): void
    {
        http_response_code($status);
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    }
}
