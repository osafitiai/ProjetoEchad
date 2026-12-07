<?php

declare(strict_types=1);

namespace Echad\Core;

use RuntimeException;

final class JwtService
{
    public static function encode(array $payload): string
    {
        $secret = self::getSecret();
        $ttl = (int) ($_ENV['JWT_TTL_SECONDS'] ?? getenv('JWT_TTL_SECONDS') ?: 28800);
        $now = time();

        $claims = array_merge($payload, [
            'iat' => $now,
            'exp' => $now + $ttl,
        ]);

        $headerB64 = self::base64UrlEncode((string) json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payloadB64 = self::base64UrlEncode((string) json_encode($claims, JSON_UNESCAPED_UNICODE));

        $signature = hash_hmac('sha256', "{$headerB64}.{$payloadB64}", $secret, true);
        $signatureB64 = self::base64UrlEncode($signature);

        return "{$headerB64}.{$payloadB64}.{$signatureB64}";
    }

    public static function decode(string $token): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new RuntimeException('Token JWT inválido.', 401);
        }

        [$headerB64, $payloadB64, $signatureB64] = $parts;
        $secret = self::getSecret();

        $expectedSig = hash_hmac('sha256', "{$headerB64}.{$payloadB64}", $secret, true);
        $providedSig = self::base64UrlDecode($signatureB64);

        if (!hash_equals($expectedSig, $providedSig)) {
            throw new RuntimeException('Assinatura do token inválida.', 401);
        }

        $payload = json_decode(self::base64UrlDecode($payloadB64), true);
        if (!is_array($payload)) {
            throw new RuntimeException('Payload do token inválido.', 401);
        }

        if (isset($payload['exp']) && (int) $payload['exp'] < time()) {
            throw new RuntimeException('Token expirado.', 401);
        }

        return $payload;
    }

    private static function getSecret(): string
    {
        $secret = $_ENV['JWT_SECRET'] ?? getenv('JWT_SECRET') ?: '';
        if ($secret === '') {
            throw new RuntimeException('JWT_SECRET não configurado.', 500);
        }

        return $secret;
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $data): string
    {
        $remainder = strlen($data) % 4;
        if ($remainder > 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        if ($decoded === false) {
            throw new RuntimeException('Codificação Base64Url inválida.', 401);
        }

        return $decoded;
    }
}
