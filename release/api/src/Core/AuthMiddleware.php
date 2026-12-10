<?php

declare(strict_types=1);

namespace Echad\Core;

use RuntimeException;

final class AuthMiddleware
{
    public static function requireAuth(): array
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';

        if (!preg_match('/^Bearer\s+(.+)$/i', $header, $matches)) {
            throw new RuntimeException('Token de autenticação ausente.', 401);
        }

        return JwtService::decode(trim($matches[1]));
    }
}
