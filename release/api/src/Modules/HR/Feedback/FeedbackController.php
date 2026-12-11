<?php

declare(strict_types=1);

namespace Echad\Modules\HR\Feedback;

use Echad\Core\Database;
use PDO;

final class FeedbackController
{
    private PDO $pdo;
    private HierarchyValidationService $hierarchy;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
        $this->hierarchy = new HierarchyValidationService();
    }

    public function eligibleRecipients(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $empId = $this->resolveEmployeeId($authUser);
        if ($empId === null) {
            echo json_encode(['ok' => true, 'data' => ['recipients' => [], 'cultural_values' => [], 'tasks' => []]], JSON_UNESCAPED_UNICODE);
            return;
        }

        $recipients = $this->hierarchy->getEligibleRecipients($tenantId, $empId);

        $cvStmt = $this->pdo->prepare(
            'SELECT id, title, description, badge_color FROM hr_cultural_values WHERE tenant_id = :t AND active = 1 ORDER BY title ASC'
        );
        $cvStmt->execute(['t' => $tenantId]);

        $tStmt = $this->pdo->prepare(
            'SELECT id, title FROM tasks WHERE tenant_id = :t ORDER BY updated_at DESC LIMIT 20'
        );
        $tStmt->execute(['t' => $tenantId]);

        echo json_encode([
            'ok' => true,
            'data' => [
                'recipients' => $recipients,
                'cultural_values' => $cvStmt->fetchAll(),
                'tasks' => $tStmt->fetchAll(),
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    public function list(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $empId = $this->resolveEmployeeId($authUser);
        if ($empId === null) {
            echo json_encode(['ok' => true, 'data' => []], JSON_UNESCAPED_UNICODE);
            return;
        }

        $box = (string) ($_GET['box'] ?? 'recebidos');
        $sql = 'SELECT f.*,
                       es.full_name AS sender_name, er.full_name AS recipient_name,
                       cv.title AS cultural_value_title, cv.badge_color AS cultural_value_color
                FROM hr_feedbacks f
                INNER JOIN employees es ON es.id = f.sender_employee_id AND es.tenant_id = f.tenant_id
                INNER JOIN employees er ON er.id = f.recipient_employee_id AND er.tenant_id = f.tenant_id
                LEFT JOIN hr_cultural_values cv ON cv.id = f.cultural_value_id AND cv.tenant_id = f.tenant_id
                WHERE f.tenant_id = :t';

        $params = ['t' => $tenantId];

        if ($box === 'enviados') {
            $sql .= ' AND f.sender_employee_id = :eid';
            $params['eid'] = $empId;
        } elseif ($box === 'equipe') {
            $sql .= ' AND (es.manager_employee_id = :eid1 OR er.manager_employee_id = :eid2)';
            $params['eid1'] = $empId;
            $params['eid2'] = $empId;
        } else {
            $sql .= ' AND f.recipient_employee_id = :eid';
            $params['eid'] = $empId;
        }

        if (!empty($_GET['feedback_type'])) {
            $sql .= ' AND f.feedback_type = :ft';
            $params['ft'] = (string) $_GET['feedback_type'];
        }
        if (!empty($_GET['company_id'])) {
            $sql .= ' AND f.company_id = :cid';
            $params['cid'] = (string) $_GET['company_id'];
        }

        $sql .= ' ORDER BY f.created_at DESC LIMIT 100';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function create(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $senderId = $this->resolveEmployeeId($authUser);
        if ($senderId === null) {
            $this->jsonError(422, 'Usuário não vinculado a um colaborador.');
            return;
        }

        $body = $this->readJsonBody();
        $recipientId = trim((string) ($body['recipient_employee_id'] ?? ''));
        $type = FeedbackType::tryFrom((string) ($body['feedback_type'] ?? ''));
        $content = trim((string) ($body['content'] ?? ''));

        if ($recipientId === '' || $type === null || $content === '') {
            $this->jsonError(422, 'Destinatário, tipo e conteúdo são obrigatórios.');
            return;
        }

        $rel = $this->hierarchy->assertValidHierarchy($tenantId, $senderId, $recipientId);

        $stmt = $this->pdo->prepare(
            'INSERT INTO hr_feedbacks (
                tenant_id, company_id, department_id, sender_employee_id, recipient_employee_id,
                direction, feedback_type, cultural_value_id, related_task_id, content
             ) VALUES (
                :t, :c, :d, :s, :r, :dir, :ft, :cv, :task, :content
             )
             RETURNING id'
        );
        $stmt->execute([
            't' => $tenantId,
            'c' => $rel['company_id'],
            'd' => $rel['department_id'],
            's' => $senderId,
            'r' => $recipientId,
            'dir' => $rel['direction'],
            'ft' => $type->value,
            'cv' => $this->nullable($body['cultural_value_id'] ?? null),
            'task' => $this->nullable($body['related_task_id'] ?? null),
            'content' => $content,
        ]);
        $fbId = (string) $stmt->fetchColumn();

        if (!empty($body['request_id'])) {
            $this->pdo->prepare(
                "UPDATE hr_feedback_requests SET status = 'respondido', fulfilled_feedback_id = :fid WHERE id = :rid AND tenant_id = :t"
            )->execute(['fid' => $fbId, 'rid' => (string) $body['request_id'], 't' => $tenantId]);
        }

        // Enfileira notificação por e-mail
        $recStmt = $this->pdo->prepare('SELECT email, full_name FROM employees WHERE id = :id AND tenant_id = :t LIMIT 1');
        $recStmt->execute(['id' => $recipientId, 't' => $tenantId]);
        $rec = $recStmt->fetch();
        if ($rec && !empty($rec['email'])) {
            $this->pdo->prepare(
                "INSERT INTO hr_notification_queue (tenant_id, company_id, recipient_email, recipient_name, subject, html_body, status, scheduled_at)
                 VALUES (:t, :c, :email, :name, 'Você recebeu um novo feedback no Projeto Echad', :html, 'pendente', NOW())"
            )->execute([
                't' => $tenantId,
                'c' => $rel['company_id'],
                'email' => $rec['email'],
                'name' => $rec['full_name'],
                'html' => '<p>Você recebeu um novo feedback hierárquico. Acesse o Projeto Echad &gt; RH &gt; Feedbacks para visualizar.</p>',
            ]);
        }

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => ['id' => $fbId]], JSON_UNESCAPED_UNICODE);
    }

    public function reply(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $empId = $this->resolveEmployeeId($authUser);
        $body = $this->readJsonBody();
        $reply = trim((string) ($body['recipient_reply'] ?? ''));

        $stmt = $this->pdo->prepare(
            'UPDATE hr_feedbacks
             SET recipient_reply = :reply, replied_at = NOW(), read_at = COALESCE(read_at, NOW())
             WHERE id = :id AND tenant_id = :t AND recipient_employee_id = :eid'
        );
        $stmt->execute(['reply' => $reply, 'id' => $id, 't' => $tenantId, 'eid' => $empId]);

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function listRequests(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $empId = $this->resolveEmployeeId($authUser);
        if ($empId === null) {
            echo json_encode(['ok' => true, 'data' => []], JSON_UNESCAPED_UNICODE);
            return;
        }

        $stmt = $this->pdo->prepare(
            'SELECT r.*, er.full_name AS requester_name, et.full_name AS target_name
             FROM hr_feedback_requests r
             INNER JOIN employees er ON er.id = r.requester_employee_id AND er.tenant_id = r.tenant_id
             INNER JOIN employees et ON et.id = r.target_employee_id AND et.tenant_id = r.tenant_id
             WHERE r.tenant_id = :t AND (r.requester_employee_id = :e1 OR r.target_employee_id = :e2)
             ORDER BY r.created_at DESC'
        );
        $stmt->execute(['t' => $tenantId, 'e1' => $empId, 'e2' => $empId]);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function createRequest(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $requesterId = $this->resolveEmployeeId($authUser);
        if ($requesterId === null) {
            $this->jsonError(422, 'Usuário não vinculado a um colaborador.');
            return;
        }

        $body = $this->readJsonBody();
        $targetId = trim((string) ($body['target_employee_id'] ?? ''));
        $topic = trim((string) ($body['context_topic'] ?? ''));

        if ($targetId === '' || $topic === '') {
            $this->jsonError(422, 'Destinatário e assunto são obrigatórios.');
            return;
        }

        $rel = $this->hierarchy->assertValidHierarchy($tenantId, $requesterId, $targetId);

        $stmt = $this->pdo->prepare(
            "INSERT INTO hr_feedback_requests (
                tenant_id, company_id, department_id, requester_employee_id, target_employee_id, context_topic, related_task_id, status
             ) VALUES (
                :t, :c, :d, :req, :tgt, :topic, :task, 'pendente'
             )
             RETURNING id"
        );
        $stmt->execute([
            't' => $tenantId,
            'c' => $rel['company_id'],
            'd' => $rel['department_id'],
            'req' => $requesterId,
            'tgt' => $targetId,
            'topic' => $topic,
            'task' => $this->nullable($body['related_task_id'] ?? null),
        ]);

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => ['id' => (string) $stmt->fetchColumn()]], JSON_UNESCAPED_UNICODE);
    }

    public function listCulturalValues(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $stmt = $this->pdo->prepare('SELECT * FROM hr_cultural_values WHERE tenant_id = :t ORDER BY title ASC');
        $stmt->execute(['t' => $tenantId]);
        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function createCulturalValue(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();
        $title = trim((string) ($body['title'] ?? ''));
        if ($title === '') {
            $this->jsonError(422, 'Título é obrigatório.');
            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO hr_cultural_values (tenant_id, company_id, title, description, badge_color)
             VALUES (:t, :c, :title, :desc, :color)
             RETURNING id'
        );
        $stmt->execute([
            't' => $tenantId,
            'c' => $this->nullable($body['company_id'] ?? null),
            'title' => $title,
            'desc' => $this->nullable($body['description'] ?? null),
            'color' => (string) ($body['badge_color'] ?? '#2563EB'),
        ]);

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => ['id' => (string) $stmt->fetchColumn()]], JSON_UNESCAPED_UNICODE);
    }

    public function updateCulturalValue(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $this->pdo->prepare(
            'UPDATE hr_cultural_values SET title = :title, description = :desc, badge_color = :color, active = :act WHERE id = :id AND tenant_id = :t'
        )->execute([
            'title' => trim((string) ($body['title'] ?? '')),
            'desc' => $this->nullable($body['description'] ?? null),
            'color' => (string) ($body['badge_color'] ?? '#2563EB'),
            'act' => (int) ((bool) ($body['active'] ?? true)),
            'id' => $id,
            't' => $tenantId,
        ]);

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    private function resolveEmployeeId(array $authUser): ?string
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');
        $stmt = $this->pdo->prepare('SELECT id FROM employees WHERE user_id = :u AND tenant_id = :t LIMIT 1');
        $stmt->execute(['u' => $userId, 't' => $tenantId]);
        $id = $stmt->fetchColumn();
        return $id ? (string) $id : null;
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
