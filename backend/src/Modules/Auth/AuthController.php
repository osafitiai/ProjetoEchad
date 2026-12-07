<?php

declare(strict_types=1);

namespace Echad\Modules\Auth;

use Echad\Core\Database;
use Echad\Core\JwtService;

final class AuthController
{
    public function login(): void
    {
        $rawBody = file_get_contents('php://input') ?: '';
        $body = json_decode($rawBody, true);

        if (!is_array($body)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'JSON inválido.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $email = trim((string) ($body['email'] ?? ''));
        $password = (string) ($body['password'] ?? '');

        if ($email === '' || $password === '') {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'E-mail e senha são obrigatórios.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT u.id, u.tenant_id, u.name, u.email, u.password_hash, u.role_code, u.active,
                    t.name AS tenant_name, t.slug AS tenant_slug
             FROM users u
             INNER JOIN tenants t ON t.id = u.tenant_id
             WHERE u.email = :email AND u.active = 1 AND t.active = 1
             LIMIT 1'
        );
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'Credenciais inválidas.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $token = JwtService::encode([
            'sub' => $user['id'],
            'tenant_id' => $user['tenant_id'],
            'role' => $user['role_code'],
            'email' => $user['email'],
        ]);

        echo json_encode([
            'ok' => true,
            'token' => $token,
            'user' => [
                'id' => $user['id'],
                'tenant_id' => $user['tenant_id'],
                'tenant_name' => $user['tenant_name'],
                'tenant_slug' => $user['tenant_slug'],
                'name' => $user['name'],
                'email' => $user['email'],
                'role_code' => $user['role_code'],
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    public function me(array $authUser): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT u.id, u.tenant_id, u.name, u.email, u.role_code, u.active, u.created_at,
                    t.name AS tenant_name, t.slug AS tenant_slug
             FROM users u
             INNER JOIN tenants t ON t.id = u.tenant_id
             WHERE u.id = :id AND u.tenant_id = :tenant_id AND u.active = 1
             LIMIT 1'
        );
        $stmt->execute([
            'id' => $authUser['sub'] ?? '',
            'tenant_id' => $authUser['tenant_id'] ?? '',
        ]);
        $user = $stmt->fetch();

        if (!$user) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Usuário não encontrado.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        echo json_encode([
            'ok' => true,
            'user' => $user,
        ], JSON_UNESCAPED_UNICODE);
    }
}
