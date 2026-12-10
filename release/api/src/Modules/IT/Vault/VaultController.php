<?php

declare(strict_types=1);

namespace Echad\Modules\IT\Vault;

use Echad\Core\Database;
use Echad\Core\VaultCryptoService;
use PDO;

final class VaultController
{
    private const array ALLOWED_MIN_ROLES = ['admin_ti', 'gestor_setor', 'analista_ti', 'operacional'];

    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function list(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $sql = 'SELECT c.id, c.tenant_id, c.company_id, c.department_id, c.system_name,
                       c.access_url, c.key_version, c.expires_at, c.min_role_level,
                       c.created_at, c.updated_at,
                       comp.trade_name AS company_name,
                       d.name AS department_name
                FROM it_credentials c
                LEFT JOIN companies comp ON comp.id = c.company_id AND comp.tenant_id = c.tenant_id
                LEFT JOIN departments d ON d.id = c.department_id AND d.tenant_id = c.tenant_id
                WHERE c.tenant_id = :tenant_id';

        $params = ['tenant_id' => $tenantId];

        if (!empty($_GET['company_id'])) {
            $sql .= ' AND c.company_id = :company_id';
            $params['company_id'] = (string) $_GET['company_id'];
        }
        if (!empty($_GET['department_id'])) {
            $sql .= ' AND c.department_id = :department_id';
            $params['department_id'] = (string) $_GET['department_id'];
        }

        $sql .= ' ORDER BY c.system_name ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function create(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');
        $body = $this->readJsonBody();

        $systemName = trim((string) ($body['system_name'] ?? ''));
        $username = (string) ($body['username'] ?? '');
        $password = (string) ($body['password'] ?? '');
        $notes = (string) ($body['notes'] ?? '');
        $minRole = (string) ($body['min_role_level'] ?? 'analista_ti');

        if ($systemName === '' || $username === '' || $password === '') {
            $this->jsonError(422, 'Sistema, usuário e senha são obrigatórios.');
            return;
        }
        if (!in_array($minRole, self::ALLOWED_MIN_ROLES, true)) {
            $this->jsonError(422, 'Nível mínimo de acesso inválido.');
            return;
        }

        $nonce = VaultCryptoService::generateNonce();
        $userEnc = VaultCryptoService::encrypt($username, $nonce);
        $passEnc = VaultCryptoService::encrypt($password, $nonce);
        $notesEnc = $notes !== '' ? VaultCryptoService::encrypt($notes, $nonce) : null;

        $stmt = $this->pdo->prepare(
            'INSERT INTO it_credentials (
                tenant_id, company_id, department_id, system_name, access_url,
                username_encrypted, password_encrypted, notes_encrypted,
                encryption_iv, auth_tag, key_version, expires_at, min_role_level, created_by_user_id
             ) VALUES (
                :tenant_id, :company_id, :department_id, :system_name, :access_url,
                :username_encrypted, :password_encrypted, :notes_encrypted,
                :encryption_iv, :auth_tag, 1, :expires_at, :min_role_level, :created_by_user_id
             )
             RETURNING id'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'company_id' => $this->nullable($body['company_id'] ?? null),
            'department_id' => $this->nullable($body['department_id'] ?? null),
            'system_name' => $systemName,
            'access_url' => $this->nullable($body['access_url'] ?? null),
            'username_encrypted' => $userEnc,
            'password_encrypted' => $passEnc,
            'notes_encrypted' => $notesEnc,
            'encryption_iv' => $nonce,
            'auth_tag' => '',
            'expires_at' => $this->nullable($body['expires_at'] ?? null),
            'min_role_level' => $minRole,
            'created_by_user_id' => $userId,
        ]);

        $credId = (string) $stmt->fetchColumn();
        $this->logAudit($tenantId, $credId, $userId, 'create');

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => ['id' => $credId]], JSON_UNESCAPED_UNICODE);
    }

    public function update(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');
        $body = $this->readJsonBody();

        $existing = $this->findCredential($tenantId, $id);
        if ($existing === null) {
            $this->jsonError(404, 'Credencial não encontrada.');
            return;
        }

        $nonce = VaultCryptoService::generateNonce();
        $username = array_key_exists('username', $body)
            ? (string) $body['username']
            : VaultCryptoService::decrypt((string) $existing['username_encrypted'], (string) $existing['encryption_iv']);
        $password = array_key_exists('password', $body) && (string) $body['password'] !== ''
            ? (string) $body['password']
            : VaultCryptoService::decrypt((string) $existing['password_encrypted'], (string) $existing['encryption_iv']);
        $notes = array_key_exists('notes', $body)
            ? (string) $body['notes']
            : ($existing['notes_encrypted'] !== null
                ? VaultCryptoService::decrypt((string) $existing['notes_encrypted'], (string) $existing['encryption_iv'])
                : '');

        $stmt = $this->pdo->prepare(
            'UPDATE it_credentials
             SET company_id = :company_id,
                 department_id = :department_id,
                 system_name = :system_name,
                 access_url = :access_url,
                 username_encrypted = :username_encrypted,
                 password_encrypted = :password_encrypted,
                 notes_encrypted = :notes_encrypted,
                 encryption_iv = :encryption_iv,
                 expires_at = :expires_at,
                 min_role_level = :min_role_level
             WHERE id = :id AND tenant_id = :tenant_id'
        );
        $stmt->execute([
            'company_id' => $this->nullable($body['company_id'] ?? $existing['company_id']),
            'department_id' => $this->nullable($body['department_id'] ?? $existing['department_id']),
            'system_name' => trim((string) ($body['system_name'] ?? $existing['system_name'])),
            'access_url' => $this->nullable($body['access_url'] ?? $existing['access_url']),
            'username_encrypted' => VaultCryptoService::encrypt($username, $nonce),
            'password_encrypted' => VaultCryptoService::encrypt($password, $nonce),
            'notes_encrypted' => $notes !== '' ? VaultCryptoService::encrypt($notes, $nonce) : null,
            'encryption_iv' => $nonce,
            'expires_at' => $this->nullable($body['expires_at'] ?? $existing['expires_at']),
            'min_role_level' => (string) ($body['min_role_level'] ?? $existing['min_role_level']),
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        $this->logAudit($tenantId, $id, $userId, 'update');
        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function reveal(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');
        $body = $this->readJsonBody();
        $action = (string) ($body['action'] ?? 'view_password');

        if (!in_array($action, ['view_password', 'copy_password'], true)) {
            $action = 'view_password';
        }

        $cred = $this->findCredential($tenantId, $id);
        if ($cred === null) {
            $this->jsonError(404, 'Credencial não encontrada.');
            return;
        }

        if (!$this->canAccessLevel((string) ($authUser['role'] ?? 'USER'), (string) $cred['min_role_level'])) {
            $this->jsonError(403, 'Seu perfil não tem permissão para revelar esta credencial.');
            return;
        }

        $nonce = (string) $cred['encryption_iv'];
        $username = VaultCryptoService::decrypt((string) $cred['username_encrypted'], $nonce);
        $password = VaultCryptoService::decrypt((string) $cred['password_encrypted'], $nonce);
        $notes = $cred['notes_encrypted'] !== null
            ? VaultCryptoService::decrypt((string) $cred['notes_encrypted'], $nonce)
            : '';

        $this->logAudit($tenantId, $id, $userId, $action);

        echo json_encode([
            'ok' => true,
            'data' => [
                'username' => $username,
                'password' => $password,
                'notes' => $notes,
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    public function audit(array $authUser, string $id): void
    {
        if (strtoupper((string) ($authUser['role'] ?? '')) !== 'ADMIN') {
            $this->jsonError(403, 'Histórico de auditoria restrito a administradores.');
            return;
        }

        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $stmt = $this->pdo->prepare(
            'SELECT a.id, a.action, a.ip_address, a.user_agent, a.created_at,
                    u.name AS user_name, u.email AS user_email
             FROM it_credential_audit_logs a
             LEFT JOIN users u ON u.id = a.user_id AND u.tenant_id = a.tenant_id
             WHERE a.tenant_id = :tenant_id AND a.credential_id = :credential_id
             ORDER BY a.created_at DESC
             LIMIT 100'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'credential_id' => $id,
        ]);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function share(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');
        $body = $this->readJsonBody();

        $cred = $this->findCredential($tenantId, $id);
        if ($cred === null) {
            $this->jsonError(404, 'Credencial não encontrada.');
            return;
        }

        $minutes = max(5, min(10080, (int) ($body['expires_minutes'] ?? 60)));
        $maxViews = max(1, min(20, (int) ($body['max_views'] ?? 1)));
        $rawToken = bin2hex(random_bytes(24));
        $tokenHash = hash('sha256', $rawToken);
        $expiresAt = date('Y-m-d H:i:s', time() + ($minutes * 60));

        $stmt = $this->pdo->prepare(
            'INSERT INTO it_credential_shares (tenant_id, credential_id, share_token_hash, created_by_user_id, expires_at, max_views)
             VALUES (:tenant_id, :credential_id, :share_token_hash, :created_by_user_id, :expires_at, :max_views)'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'credential_id' => $id,
            'share_token_hash' => $tokenHash,
            'created_by_user_id' => $userId,
            'expires_at' => $expiresAt,
            'max_views' => $maxViews,
        ]);

        $this->logAudit($tenantId, $id, $userId, 'share_created');

        http_response_code(201);
        echo json_encode([
            'ok' => true,
            'data' => [
                'token' => $rawToken,
                'expires_at' => $expiresAt,
                'max_views' => $maxViews,
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    public function consumeSharedSecret(string $token): void
    {
        $tokenHash = hash('sha256', $token);
        $stmt = $this->pdo->prepare(
            'SELECT s.id AS share_id, s.tenant_id, s.credential_id, s.expires_at, s.max_views, s.views_count, s.revoked,
                    c.system_name, c.access_url, c.username_encrypted, c.password_encrypted, c.notes_encrypted, c.encryption_iv
             FROM it_credential_shares s
             INNER JOIN it_credentials c ON c.id = s.credential_id AND c.tenant_id = s.tenant_id
             WHERE s.share_token_hash = :hash
             LIMIT 1'
        );
        $stmt->execute(['hash' => $tokenHash]);
        $row = $stmt->fetch();

        if (!$row || (int) $row['revoked'] === 1 || strtotime((string) $row['expires_at']) < time() || (int) $row['views_count'] >= (int) $row['max_views']) {
            $this->jsonError(404, 'Link expirado, revogado ou limite de visualizações atingido.');
            return;
        }

        $upd = $this->pdo->prepare('UPDATE it_credential_shares SET views_count = views_count + 1 WHERE id = :id');
        $upd->execute(['id' => $row['share_id']]);

        $nonce = (string) $row['encryption_iv'];
        $this->logAudit((string) $row['tenant_id'], (string) $row['credential_id'], null, 'share_accessed');

        echo json_encode([
            'ok' => true,
            'data' => [
                'system_name' => $row['system_name'],
                'access_url' => $row['access_url'],
                'username' => VaultCryptoService::decrypt((string) $row['username_encrypted'], $nonce),
                'password' => VaultCryptoService::decrypt((string) $row['password_encrypted'], $nonce),
                'notes' => $row['notes_encrypted'] !== null
                    ? VaultCryptoService::decrypt((string) $row['notes_encrypted'], $nonce)
                    : '',
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    private function findCredential(string $tenantId, string $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM it_credentials WHERE id = :id AND tenant_id = :tenant_id LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    private function canAccessLevel(string $userRole, string $minLevel): bool
    {
        $upper = strtoupper($userRole);
        if ($upper === 'ADMIN') return true;
        if ($minLevel === 'admin_ti') return false;
        if ($minLevel === 'gestor_setor') return in_array($upper, ['MANAGER', 'RH', 'FINANCE'], true);
        return true;
    }

    private function logAudit(string $tenantId, ?string $credId, ?string $userId, string $action): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO it_credential_audit_logs (tenant_id, credential_id, user_id, action, ip_address, user_agent)
             VALUES (:tenant_id, :credential_id, :user_id, :action, :ip_address, :user_agent)'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'credential_id' => $credId,
            'user_id' => $userId,
            'action' => $action,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        ]);
    }

    private function readJsonBody(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function nullable(mixed $value): ?string
    {
        if ($value === null) return null;
        $str = trim((string) $value);
        return $str === '' ? null : $str;
    }

    private function jsonError(int $status, string $message): void
    {
        http_response_code($status);
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    }
}
