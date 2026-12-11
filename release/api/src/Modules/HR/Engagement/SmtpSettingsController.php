<?php

declare(strict_types=1);

namespace Echad\Modules\HR\Engagement;

use Echad\Core\Database;
use Echad\Core\VaultCryptoService;
use PDO;

final class SmtpSettingsController
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function listSmtp(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $stmt = $this->pdo->prepare(
            'SELECT s.id, s.tenant_id, s.company_id, s.sender_name, s.sender_email,
                    s.smtp_host, s.smtp_port, s.smtp_encryption, s.smtp_username, s.active, s.created_at,
                    c.trade_name AS company_name
             FROM hr_smtp_configs s
             LEFT JOIN companies c ON c.id = s.company_id AND c.tenant_id = s.tenant_id
             WHERE s.tenant_id = :t
             ORDER BY s.company_id IS NULL DESC, s.created_at DESC'
        );
        $stmt->execute(['t' => $tenantId]);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function createSmtp(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $senderName = trim((string) ($body['sender_name'] ?? ''));
        $senderEmail = trim((string) ($body['sender_email'] ?? ''));
        $host = trim((string) ($body['smtp_host'] ?? ''));
        $user = trim((string) ($body['smtp_username'] ?? ''));
        $pass = (string) ($body['smtp_password'] ?? '');

        if ($senderName === '' || $senderEmail === '' || $host === '' || $user === '' || $pass === '') {
            $this->jsonError(422, 'Todos os campos SMTP e senha são obrigatórios.');
            return;
        }

        $nonce = VaultCryptoService::generateNonce();
        $passEnc = VaultCryptoService::encrypt($pass, $nonce);

        $stmt = $this->pdo->prepare(
            'INSERT INTO hr_smtp_configs (
                tenant_id, company_id, sender_name, sender_email, smtp_host,
                smtp_port, smtp_encryption, smtp_username, smtp_password_encrypted, encryption_iv, auth_tag, active
             ) VALUES (
                :t, :c, :sn, :se, :host, :port, :enc, :user, :pass, :iv, \'\', 1
             )
             RETURNING id'
        );
        $stmt->execute([
            't' => $tenantId,
            'c' => $this->nullable($body['company_id'] ?? null),
            'sn' => $senderName,
            'se' => $senderEmail,
            'host' => $host,
            'port' => (int) ($body['smtp_port'] ?? 587),
            'enc' => (string) ($body['smtp_encryption'] ?? 'tls'),
            'user' => $user,
            'pass' => $passEnc,
            'iv' => $nonce,
        ]);

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => ['id' => (string) $stmt->fetchColumn()]], JSON_UNESCAPED_UNICODE);
    }

    public function updateSmtp(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $sets = [
            'sender_name = :sn',
            'sender_email = :se',
            'smtp_host = :host',
            'smtp_port = :port',
            'smtp_encryption = :enc',
            'smtp_username = :user',
            'active = :active',
        ];
        $params = [
            'sn' => trim((string) ($body['sender_name'] ?? '')),
            'se' => trim((string) ($body['sender_email'] ?? '')),
            'host' => trim((string) ($body['smtp_host'] ?? '')),
            'port' => (int) ($body['smtp_port'] ?? 587),
            'enc' => (string) ($body['smtp_encryption'] ?? 'tls'),
            'user' => trim((string) ($body['smtp_username'] ?? '')),
            'active' => (int) ((bool) ($body['active'] ?? true)),
            'id' => $id,
            't' => $tenantId,
        ];

        if (!empty($body['smtp_password'])) {
            $nonce = VaultCryptoService::generateNonce();
            $sets[] = 'smtp_password_encrypted = :pass';
            $sets[] = 'encryption_iv = :iv';
            $params['pass'] = VaultCryptoService::encrypt((string) $body['smtp_password'], $nonce);
            $params['iv'] = $nonce;
        }

        $sql = 'UPDATE hr_smtp_configs SET ' . implode(', ', $sets) . ' WHERE id = :id AND tenant_id = :t';
        $this->pdo->prepare($sql)->execute($params);

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function testSmtp(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $stmt = $this->pdo->prepare('SELECT * FROM hr_smtp_configs WHERE id = :id AND tenant_id = :t LIMIT 1');
        $stmt->execute(['id' => $id, 't' => $tenantId]);
        $cfg = $stmt->fetch();

        if (!$cfg) {
            $this->jsonError(404, 'Configuração SMTP não encontrada.');
            return;
        }

        // Valida descriptografia da senha e conectividade TCP na porta SMTP
        VaultCryptoService::decrypt((string) $cfg['smtp_password_encrypted'], (string) $cfg['encryption_iv']);
        $errno = 0;
        $errstr = '';
        $sock = @fsockopen((string) $cfg['smtp_host'], (int) $cfg['smtp_port'], $errno, $errstr, 5);
        if (!$sock) {
            $this->jsonError(502, "Falha ao conectar ao servidor SMTP: {$errstr}");
            return;
        }
        fclose($sock);

        echo json_encode([
            'ok' => true,
            'message' => 'Conexão SMTP validada com sucesso para ' . $cfg['sender_email'],
        ], JSON_UNESCAPED_UNICODE);
    }

    public function listTemplates(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $stmt = $this->pdo->prepare(
            'SELECT t.*, c.trade_name AS company_name
             FROM hr_email_templates t
             LEFT JOIN companies c ON c.id = t.company_id AND c.tenant_id = t.tenant_id
             WHERE t.tenant_id = :t
             ORDER BY t.template_category ASC, t.season_month ASC, t.created_at DESC'
        );
        $stmt->execute(['t' => $tenantId]);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function createTemplate(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $name = trim((string) ($body['name'] ?? ''));
        $cat = (string) ($body['template_category'] ?? 'comunicado');
        $subj = trim((string) ($body['subject_template'] ?? ''));
        $html = (string) ($body['html_body'] ?? '');

        if ($name === '' || $subj === '' || $html === '') {
            $this->jsonError(422, 'Nome, assunto e corpo HTML são obrigatórios.');
            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO hr_email_templates (
                tenant_id, company_id, name, template_category, season_month,
                active_from, active_until, header_banner_url, primary_color,
                subject_template, html_body, is_default
             ) VALUES (
                :t, :c, :name, :cat, :sm, :af, :au, :banner, :color, :subj, :html, :def
             )
             RETURNING id'
        );
        $stmt->execute([
            't' => $tenantId,
            'c' => $this->nullable($body['company_id'] ?? null),
            'name' => $name,
            'cat' => $cat,
            'sm' => isset($body['season_month']) && $body['season_month'] !== '' ? (int) $body['season_month'] : null,
            'af' => $this->nullable($body['active_from'] ?? null),
            'au' => $this->nullable($body['active_until'] ?? null),
            'banner' => $this->nullable($body['header_banner_url'] ?? null),
            'color' => (string) ($body['primary_color'] ?? '#1E3A8A'),
            'subj' => $subj,
            'html' => $html,
            'def' => (int) ((bool) ($body['is_default'] ?? false)),
        ]);

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => ['id' => (string) $stmt->fetchColumn()]], JSON_UNESCAPED_UNICODE);
    }

    public function updateTemplate(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $this->pdo->prepare(
            'UPDATE hr_email_templates
             SET name = :name, template_category = :cat, season_month = :sm,
                 primary_color = :color, subject_template = :subj, html_body = :html, is_default = :def
             WHERE id = :id AND tenant_id = :t'
        )->execute([
            'name' => trim((string) ($body['name'] ?? '')),
            'cat' => (string) ($body['template_category'] ?? 'comunicado'),
            'sm' => isset($body['season_month']) && $body['season_month'] !== '' ? (int) $body['season_month'] : null,
            'color' => (string) ($body['primary_color'] ?? '#1E3A8A'),
            'subj' => trim((string) ($body['subject_template'] ?? '')),
            'html' => (string) ($body['html_body'] ?? ''),
            'def' => (int) ((bool) ($body['is_default'] ?? false)),
            'id' => $id,
            't' => $tenantId,
        ]);

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function deleteTemplate(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $this->pdo->prepare('DELETE FROM hr_email_templates WHERE id = :id AND tenant_id = :t')
            ->execute(['id' => $id, 't' => $tenantId]);

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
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
