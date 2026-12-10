<?php

declare(strict_types=1);

namespace Echad\Controllers;

use Echad\Config\Database;
use Firebase\JWT\JWT;

final class AuthController
{
    public function login(): void
    {
        $input = json_decode((string) file_get_contents('php://input'), true) ?? [];
        $email = trim((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');

        if ($email === '' || $password === '') {
            $this->json(422, ['erro' => 'E-mail e senha são obrigatórios.']);
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT id, department_id, full_name, role_title, email, password_hash, access_level, status
             FROM employees
             WHERE email = :email
             LIMIT 1'
        );
        $stmt->execute(['email' => $email]);
        $employee = $stmt->fetch();

        if (!$employee || !password_verify($password, (string) $employee['password_hash'])) {
            $this->json(401, ['erro' => 'Credenciais inválidas.']);
        }

        if ($employee['status'] !== 'ativo') {
            $this->json(403, ['erro' => 'Colaborador sem permissão de acesso ativo.']);
        }

        $secret = $_ENV['JWT_SECRET'] ?? '';
        if ($secret === '') {
            $this->json(500, ['erro' => 'Chave JWT não configurada no servidor.']);
        }

        $ttl = (int) ($_ENV['JWT_TTL_SECONDS'] ?? 28800);
        $now = time();
        $payload = [
            'sub' => $employee['id'],
            'email' => $employee['email'],
            'full_name' => $employee['full_name'],
            'department_id' => $employee['department_id'],
            'access_level' => $employee['access_level'],
            'iat' => $now,
            'exp' => $now + $ttl,
        ];

        $token = JWT::encode($payload, $secret, 'HS256');
        unset($employee['password_hash']);

        $this->json(200, [
            'token' => $token,
            'usuario' => $employee,
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function json(int $status, array $data): never
    {
        http_response_code($status);
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
