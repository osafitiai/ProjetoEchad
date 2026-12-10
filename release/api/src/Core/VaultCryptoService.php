<?php

declare(strict_types=1);

namespace Echad\Core;

use RuntimeException;

final class VaultCryptoService
{
    private const int KEY_BYTES = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES; // 32
    private const int NONCE_BYTES = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES; // 24

    public static function generateNonce(): string
    {
        return random_bytes(self::NONCE_BYTES);
    }

    public static function encrypt(string $plaintext, string $nonce, string $aad = ''): string
    {
        if ($plaintext === '') {
            return '';
        }

        $key = self::getMasterKey();
        return sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plaintext, $aad, $nonce, $key);
    }

    public static function decrypt(string $ciphertext, string $nonce, string $aad = ''): string
    {
        if ($ciphertext === '') {
            return '';
        }

        $key = self::getMasterKey();
        $decrypted = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($ciphertext, $aad, $nonce, $key);

        if ($decrypted === false) {
            throw new RuntimeException('Falha ao descriptografar segredo do cofre.', 500);
        }

        return $decrypted;
    }

    private static function getMasterKey(): string
    {
        $raw = $_ENV['VAULT_MASTER_KEY'] ?? getenv('VAULT_MASTER_KEY') ?: '';
        if ($raw === '') {
            throw new RuntimeException('VAULT_MASTER_KEY não configurada.', 500);
        }

        // Aceita chave hex de 64 chars ou deriva exatamente 32 bytes via SHA-256
        if (strlen($raw) === 64 && ctype_xdigit($raw)) {
            $bin = hex2bin($raw);
            if ($bin !== false && strlen($bin) === self::KEY_BYTES) {
                return $bin;
            }
        }

        return hash('sha256', $raw, true);
    }
}
