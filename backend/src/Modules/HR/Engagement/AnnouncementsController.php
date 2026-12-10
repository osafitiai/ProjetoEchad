<?php

declare(strict_types=1);

namespace Echad\Modules\HR\Engagement;

use Echad\Core\Database;
use PDO;

final class AnnouncementsController
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function create(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');
        $role = strtoupper((string) ($authUser['role'] ?? 'COLABORADOR'));
        $body = $this->readJsonBody();

        $title = trim((string) ($body['title'] ?? ''));
        $contentHtml = (string) ($body['content_html'] ?? '');
        $originScope = (string) ($body['origin_scope'] ?? 'holding');

        if ($title === '' || $contentHtml === '' || !in_array($originScope, ['holding', 'empresa', 'setor'], true)) {
            $this->jsonError(422, 'Título, conteúdo e escopo são obrigatórios.');
            return;
        }

        $isRhOrAdmin = in_array($role, ['ADMIN', 'RH', 'RH_HOLDING'], true);
        $scheduledFor = $this->nullable($body['scheduled_for'] ?? null);
        $status = $isRhOrAdmin
            ? ($scheduledFor ? 'aprovado_agendado' : 'publicado')
            : 'aguardando_aprovacao_rh';
        $publishedAt = ($status === 'publicado') ? date('Y-m-d H:i:s') : null;

        $stmt = $this->pdo->prepare(
            'INSERT INTO hr_announcements (
                tenant_id, origin_scope, target_company_id, target_department_id,
                author_user_id, title, content_html, require_acknowledgment,
                send_email, email_template_id, status, scheduled_for, published_at
             ) VALUES (
                :t, :scope, :cid, :did, :uid, :title, :html, :req, :send, :tpl, :st, :sched, :pub
             )
             RETURNING id'
        );
        $stmt->execute([
            't' => $tenantId,
            'scope' => $originScope,
            'cid' => $this->nullable($body['target_company_id'] ?? null),
            'did' => $this->nullable($body['target_department_id'] ?? null),
            'uid' => $userId,
            'title' => $title,
            'html' => $contentHtml,
            'req' => (int) ((bool) ($body['require_acknowledgment'] ?? false)),
            'send' => (int) ((bool) ($body['send_email'] ?? true)),
            'tpl' => $this->nullable($body['email_template_id'] ?? null),
            'st' => $status,
            'sched' => $scheduledFor,
            'pub' => $publishedAt,
        ]);
        $annId = (string) $stmt->fetchColumn();

        if ($status === 'publicado' && (bool) ($body['send_email'] ?? true)) {
            $this->enqueueRecipients($tenantId, $annId);
        }

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => ['id' => $annId, 'status' => $status]], JSON_UNESCAPED_UNICODE);
    }

    public function pendingApproval(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $stmt = $this->pdo->prepare(
            "SELECT a.*, u.name AS author_name, c.trade_name AS company_name, d.name AS department_name
             FROM hr_announcements a
             INNER JOIN users u ON u.id = a.author_user_id AND u.tenant_id = a.tenant_id
             LEFT JOIN companies c ON c.id = a.target_company_id AND c.tenant_id = a.tenant_id
             LEFT JOIN departments d ON d.id = a.target_department_id AND d.tenant_id = a.tenant_id
             WHERE a.tenant_id = :t AND a.status = 'aguardando_aprovacao_rh'
             ORDER BY a.created_at ASC"
        );
        $stmt->execute(['t' => $tenantId]);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function approve(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');

        $this->pdo->prepare(
            "UPDATE hr_announcements
             SET status = 'publicado', reviewed_by_rh_user_id = :uid, reviewed_at = NOW(), published_at = NOW()
             WHERE id = :id AND tenant_id = :t"
        )->execute(['uid' => $userId, 'id' => $id, 't' => $tenantId]);

        $this->enqueueRecipients($tenantId, $id);
        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function reject(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');
        $body = $this->readJsonBody();

        $this->pdo->prepare(
            "UPDATE hr_announcements
             SET status = 'rejeitado', reviewed_by_rh_user_id = :uid, review_notes = :notes, reviewed_at = NOW()
             WHERE id = :id AND tenant_id = :t"
        )->execute([
            'uid' => $userId,
            'notes' => trim((string) ($body['review_notes'] ?? 'Rejeitado pelo RH.')),
            'id' => $id,
            't' => $tenantId,
        ]);

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function feed(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $stmt = $this->pdo->prepare(
            "SELECT a.*, u.name AS author_name, c.trade_name AS company_name
             FROM hr_announcements a
             INNER JOIN users u ON u.id = a.author_user_id AND u.tenant_id = a.tenant_id
             LEFT JOIN companies c ON c.id = a.target_company_id AND c.tenant_id = a.tenant_id
             WHERE a.tenant_id = :t AND a.status = 'publicado'
             ORDER BY a.published_at DESC
             LIMIT 50"
        );
        $stmt->execute(['t' => $tenantId]);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function acknowledge(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');

        $empStmt = $this->pdo->prepare('SELECT id FROM employees WHERE user_id = :u AND tenant_id = :t LIMIT 1');
        $empStmt->execute(['u' => $userId, 't' => $tenantId]);
        $empId = (string) $empStmt->fetchColumn();

        if ($empId === '') {
            $this->jsonError(422, 'Colaborador não vinculado ao usuário.');
            return;
        }

        $this->pdo->prepare(
            'INSERT INTO hr_announcement_reads (tenant_id, announcement_id, employee_id, acknowledged, read_at)
             VALUES (:t, :aid, :eid, 1, NOW())
             ON DUPLICATE KEY UPDATE acknowledged = 1, read_at = NOW()'
        )->execute(['t' => $tenantId, 'aid' => $id, 'eid' => $empId]);

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    private function enqueueRecipients(string $tenantId, string $annId): void
    {
        $aStmt = $this->pdo->prepare('SELECT * FROM hr_announcements WHERE id = :id AND tenant_id = :t LIMIT 1');
        $aStmt->execute(['id' => $annId, 't' => $tenantId]);
        $ann = $aStmt->fetch();
        if (!$ann || !(int) $ann['send_email']) return;

        $sql = "SELECT DISTINCT LOWER(e.email) AS email, e.full_name
                FROM employees e
                WHERE e.tenant_id = :t AND e.status = 'ativo' AND e.email != ''";
        $params = ['t' => $tenantId];

        if ($ann['origin_scope'] === 'empresa' && $ann['target_company_id']) {
            $sql .= ' AND e.company_id = :cid';
            $params['cid'] = $ann['target_company_id'];
        } elseif ($ann['origin_scope'] === 'setor' && $ann['target_department_id']) {
            $sql .= ' AND e.department_id = :did';
            $params['did'] = $ann['target_department_id'];
        }

        $empStmt = $this->pdo->prepare($sql);
        $empStmt->execute($params);

        $ins = $this->pdo->prepare(
            "INSERT INTO hr_notification_queue (tenant_id, company_id, recipient_email, recipient_name, subject, html_body, status, scheduled_at)
             VALUES (:t, :c, :email, :name, :subj, :html, 'pendente', NOW())"
        );

        foreach ($empStmt->fetchAll() as $emp) {
            $ins->execute([
                't' => $tenantId,
                'c' => $ann['target_company_id'],
                'email' => $emp['email'],
                'name' => $emp['full_name'],
                'subj' => $ann['title'],
                'html' => $ann['content_html'],
            ]);
        }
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
