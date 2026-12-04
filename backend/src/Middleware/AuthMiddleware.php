<?php

declare(strict_types=1);

namespace Echad\Middleware;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Throwable;

final class AuthMiddleware
{
    /**
     * Valida o token JWT e retorna o payload do usuário autenticado.
     *
     * @param string[] $allowedRoles Perfis permitidos (vazio = qualquer usuário autenticado)
     * @return array<string, mixed>
     */
    public static function authenticate(array $allowedRoles = []): array
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (!preg_match('/^Bearer\s+(.+)$/i', $header, $matches)) {
            self::deny(401, 'Token de autenticação não informado.');
        }

        $secret = $_ENV['JWT_SECRET'] ?? '';
        if ($secret === '') {
            self::deny(500, 'Chave JWT não configurada no servidor.');
        }

        try {
            $decoded = (array) JWT::decode($matches[1], new Key($secret, 'HS256'));
        } catch (Throwable) {
            self::deny(401, 'Token inválido ou expirado.');
        }

        $role = (string) ($decoded['access_level'] ?? '');
        if ($allowedRoles !== [] && !in_array($role, $allowedRoles, true) && $role !== 'admin') {
            self::deny(403, 'Acesso negado para o seu perfil ou departamento.');
        }

        return $decoded;
    }

    private static function deny(int $status, string $message): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['erro' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
