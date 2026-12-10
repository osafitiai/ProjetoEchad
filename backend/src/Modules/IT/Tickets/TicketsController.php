<?php

declare(strict_types=1);

namespace Echad\Modules\IT\Tickets;

use DateTimeImmutable;
use Echad\Core\Database;
use PDO;

final class TicketsController
{
    private PDO $pdo;
    private TicketRoutingAndSlaService $slaService;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
        $this->slaService = new TicketRoutingAndSlaService();
    }

    public function context(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');

        $empStmt = $this->pdo->prepare('SELECT id, company_id, department_id FROM employees WHERE user_id = :u AND tenant_id = :t LIMIT 1');
        $empStmt->execute(['u' => $userId, 't' => $tenantId]);
        $emp = $empStmt->fetch();

        $companiesStmt = $this->pdo->prepare(
            'SELECT id, trade_name, cnpj FROM companies WHERE tenant_id = :t AND active = 1 ORDER BY trade_name ASC'
        );
        $companiesStmt->execute(['t' => $tenantId]);

        $assets = [];
        if ($emp) {
            $aStmt = $this->pdo->prepare(
                'SELECT id, asset_tag, manufacturer, model FROM it_assets WHERE tenant_id = :t AND assigned_employee_id = :e'
            );
            $aStmt->execute(['t' => $tenantId, 'e' => $emp['id']]);
            $assets = $aStmt->fetchAll();
        }

        $docsStmt = $this->pdo->prepare(
            "SELECT id, title FROM documents WHERE tenant_id = :t AND doc_type = 'documento' ORDER BY updated_at DESC LIMIT 10"
        );
        $docsStmt->execute(['t' => $tenantId]);

        echo json_encode([
            'ok' => true,
            'data' => [
                'employee_id' => $emp['id'] ?? null,
                'companies' => $companiesStmt->fetchAll(),
                'my_assets' => $assets,
                'suggested_docs' => $docsStmt->fetchAll(),
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    public function list(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');
        $role = strtoupper((string) ($authUser['role'] ?? 'COLABORADOR'));

        $sql = 'SELECT t.*, c.trade_name AS company_name, e.full_name AS requester_name, u.name AS assigned_name
                FROM it_tickets t
                INNER JOIN companies c ON c.id = t.company_id AND c.tenant_id = t.tenant_id
                INNER JOIN employees e ON e.id = t.requester_employee_id AND e.tenant_id = t.tenant_id
                LEFT JOIN users u ON u.id = t.assigned_user_id AND u.tenant_id = t.tenant_id
                WHERE t.tenant_id = :tenant_id';

        $params = ['tenant_id' => $tenantId];

        // Isolamento RBAC
        if (!in_array($role, ['ADMIN', 'ADMIN_TI', 'ANALISTA_TI', 'RESOLVE'], true)) {
            $sql .= ' AND (e.user_id = :uid1 OR EXISTS (SELECT 1 FROM it_ticket_watchers w WHERE w.ticket_id = t.id AND w.user_id = :uid2))';
            $params['uid1'] = $userId;
            $params['uid2'] = $userId;
        }

        if (!empty($_GET['company_id'])) {
            $sql .= ' AND t.company_id = :company_id';
            $params['company_id'] = (string) $_GET['company_id'];
        }
        if (!empty($_GET['assigned_queue'])) {
            $sql .= ' AND t.assigned_queue = :assigned_queue';
            $params['assigned_queue'] = (string) $_GET['assigned_queue'];
        }
        if (!empty($_GET['status'])) {
            $sql .= ' AND t.status = :status';
            $params['status'] = (string) $_GET['status'];
        }
        if (!empty($_GET['priority'])) {
            $sql .= ' AND t.priority = :priority';
            $params['priority'] = (string) $_GET['priority'];
        }

        $sql .= ' ORDER BY t.created_at DESC LIMIT 200';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function create(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');
        $body = $this->readJsonBody();

        $companyId = trim((string) ($body['company_id'] ?? ''));
        $subject = trim((string) ($body['subject'] ?? ''));
        $description = trim((string) ($body['description'] ?? ''));
        $category = TicketCategory::tryFrom((string) ($body['category'] ?? ''));
        $affectedScope = AffectedScope::tryFrom((string) ($body['affected_scope'] ?? 'individual'));
        $workImpact = WorkImpact::tryFrom((string) ($body['work_impact'] ?? 'duvida_solicitacao'));
        $systemScope = (string) ($body['system_scope'] ?? 'exclusivo_empresa');

        if ($companyId === '' || $subject === '' || $description === '' || !$category || !$affectedScope || !$workImpact) {
            $this->jsonError(422, 'Empresa, assunto, descrição, categoria, escopo e impacto são obrigatórios.');
            return;
        }

        $empStmt = $this->pdo->prepare('SELECT id, department_id FROM employees WHERE user_id = :u AND tenant_id = :t LIMIT 1');
        $empStmt->execute(['u' => $userId, 't' => $tenantId]);
        $emp = $empStmt->fetch();
        $requesterId = (string) ($body['requester_employee_id'] ?? $emp['id'] ?? '');
        if ($requesterId === '') {
            $this->jsonError(422, 'Colaborador solicitante não identificado.');
            return;
        }

        $queue = $this->slaService->resolveQueue($category);
        $priority = $this->slaService->calculatePriority($category, $systemScope, $affectedScope, $workImpact);
        $sla = $this->slaService->getSlaMinutes($priority);
        $holidays = $this->getCompanyHolidays($tenantId, $companyId);

        $now = new DateTimeImmutable('now');
        $firstResponseDue = $this->slaService->addBusinessMinutes($now, $sla['first_response_minutes'], $holidays);
        $resolutionDue = $this->slaService->addBusinessMinutes($now, $sla['resolution_minutes'], $holidays);

        $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM it_tickets WHERE tenant_id = :t');
        $countStmt->execute(['t' => $tenantId]);
        $seq = (int) $countStmt->fetchColumn() + 1;
        $ticketCode = sprintf('OSA-%s-%04d', date('Y'), $seq);

        $stmt = $this->pdo->prepare(
            'INSERT INTO it_tickets (
                ticket_code, tenant_id, company_id, department_id, requester_employee_id,
                assigned_queue, asset_id, category, system_scope, affected_scope, work_impact,
                priority, status, subject, description, first_response_due_at, resolution_due_at
             ) VALUES (
                :ticket_code, :tenant_id, :company_id, :department_id, :requester_employee_id,
                :assigned_queue, :asset_id, :category, :system_scope, :affected_scope, :work_impact,
                :priority, \'aberto\', :subject, :description, :first_response_due_at, :resolution_due_at
             )
             RETURNING id'
        );
        $stmt->execute([
            'ticket_code' => $ticketCode,
            'tenant_id' => $tenantId,
            'company_id' => $companyId,
            'department_id' => $emp['department_id'] ?? null,
            'requester_employee_id' => $requesterId,
            'assigned_queue' => $queue->value,
            'asset_id' => $this->nullable($body['asset_id'] ?? null),
            'category' => $category->value,
            'system_scope' => $systemScope,
            'affected_scope' => $affectedScope->value,
            'work_impact' => $workImpact->value,
            'priority' => $priority->value,
            'subject' => $subject,
            'description' => $description,
            'first_response_due_at' => $firstResponseDue->format('Y-m-d H:i:s'),
            'resolution_due_at' => $resolutionDue->format('Y-m-d H:i:s'),
        ]);
        $ticketId = (string) $stmt->fetchColumn();

        $this->pdo->prepare(
            "INSERT IGNORE INTO it_ticket_watchers (tenant_id, ticket_id, user_id, added_via) VALUES (:t, :tid, :uid, 'abertura')"
        )->execute(['t' => $tenantId, 'tid' => $ticketId, 'uid' => $userId]);

        http_response_code(201);
        echo json_encode([
            'ok' => true,
            'data' => [
                'id' => $ticketId,
                'ticket_code' => $ticketCode,
                'assigned_queue' => $queue->value,
                'priority' => $priority->value,
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    public function show(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $stmt = $this->pdo->prepare(
            'SELECT t.*, c.trade_name AS company_name, e.full_name AS requester_name,
                    u.name AS assigned_name, a.asset_tag, a.model AS asset_model
             FROM it_tickets t
             INNER JOIN companies c ON c.id = t.company_id AND c.tenant_id = t.tenant_id
             INNER JOIN employees e ON e.id = t.requester_employee_id AND e.tenant_id = t.tenant_id
             LEFT JOIN users u ON u.id = t.assigned_user_id AND u.tenant_id = t.tenant_id
             LEFT JOIN it_assets a ON a.id = t.asset_id AND a.tenant_id = t.tenant_id
             WHERE t.id = :id AND t.tenant_id = :t
             LIMIT 1'
        );
        $stmt->execute(['id' => $id, 't' => $tenantId]);
        $ticket = $stmt->fetch();

        if (!$ticket) {
            $this->jsonError(404, 'Chamado não encontrado.');
            return;
        }

        $commStmt = $this->pdo->prepare(
            'SELECT tc.*, u.name AS author_name
             FROM it_ticket_comments tc
             INNER JOIN users u ON u.id = tc.author_user_id AND u.tenant_id = tc.tenant_id
             WHERE tc.ticket_id = :tid AND tc.tenant_id = :t
             ORDER BY tc.created_at ASC'
        );
        $commStmt->execute(['tid' => $id, 't' => $tenantId]);

        $watchStmt = $this->pdo->prepare(
            'SELECT w.user_id, w.added_via, u.name, u.email
             FROM it_ticket_watchers w
             INNER JOIN users u ON u.id = w.user_id AND u.tenant_id = w.tenant_id
             WHERE w.ticket_id = :tid AND w.tenant_id = :t'
        );
        $watchStmt->execute(['tid' => $id, 't' => $tenantId]);

        echo json_encode([
            'ok' => true,
            'data' => [
                'ticket' => $ticket,
                'comments' => $commStmt->fetchAll(),
                'watchers' => $watchStmt->fetchAll(),
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    public function addComment(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');
        $body = $this->readJsonBody();

        $text = trim((string) ($body['body'] ?? ''));
        $type = (string) ($body['comment_type'] ?? 'publico');
        if ($text === '' || !in_array($type, ['publico', 'nota_interna', 'mudanca_status'], true)) {
            $this->jsonError(422, 'Comentário inválido.');
            return;
        }

        $tStmt = $this->pdo->prepare('SELECT id, company_id FROM it_tickets WHERE id = :id AND tenant_id = :t LIMIT 1');
        $tStmt->execute(['id' => $id, 't' => $tenantId]);
        $ticket = $tStmt->fetch();
        if (!$ticket) {
            $this->jsonError(404, 'Chamado não encontrado.');
            return;
        }

        $ins = $this->pdo->prepare(
            'INSERT INTO it_ticket_comments (tenant_id, ticket_id, author_user_id, comment_type, body)
             VALUES (:t, :tid, :uid, :type, :body)
             RETURNING id'
        );
        $ins->execute(['t' => $tenantId, 'tid' => $id, 'uid' => $userId, 'type' => $type, 'body' => $text]);

        // Processa menções @nome validando mesma empresa ou equipe TI/Resolve
        if (preg_match_all('/@([a-zA-Z0-9._-]+)/', $text, $matches)) {
            foreach ($matches[1] as $mention) {
                $uStmt = $this->pdo->prepare(
                    "SELECT u.id
                     FROM users u
                     LEFT JOIN employees e ON e.user_id = u.id AND e.tenant_id = u.tenant_id
                     WHERE u.tenant_id = :t AND u.active = 1
                       AND (u.name LIKE :m1 OR u.email LIKE :m2)
                       AND (e.company_id = :cid OR UPPER(u.role_code) IN ('ADMIN', 'ADMIN_TI', 'ANALISTA_TI', 'RESOLVE'))
                     LIMIT 1"
                );
                $uStmt->execute([
                    't' => $tenantId,
                    'm1' => "%{$mention}%",
                    'm2' => "{$mention}%",
                    'cid' => $ticket['company_id'],
                ]);
                $mentionedId = $uStmt->fetchColumn();
                if ($mentionedId) {
                    $this->pdo->prepare(
                        "INSERT IGNORE INTO it_ticket_watchers (tenant_id, ticket_id, user_id, added_via) VALUES (:t, :tid, :uid, 'mencao')"
                    )->execute(['t' => $tenantId, 'tid' => $id, 'uid' => $mentionedId]);
                }
            }
        }

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => ['id' => (string) $ins->fetchColumn()]], JSON_UNESCAPED_UNICODE);
    }

    public function updateStatus(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $newStatus = TicketStatus::tryFrom((string) ($body['status'] ?? ''));
        if ($newStatus === null) {
            $this->jsonError(422, 'Status inválido.');
            return;
        }

        $stmt = $this->pdo->prepare('SELECT * FROM it_tickets WHERE id = :id AND tenant_id = :t LIMIT 1');
        $stmt->execute(['id' => $id, 't' => $tenantId]);
        $ticket = $stmt->fetch();
        if (!$ticket) {
            $this->jsonError(404, 'Chamado não encontrado.');
            return;
        }

        $now = new DateTimeImmutable('now');
        $updates = ['status = :status'];
        $params = ['status' => $newStatus->value, 'id' => $id, 't' => $tenantId];

        if ($newStatus === TicketStatus::EM_ANDAMENTO && $ticket['first_responded_at'] === null) {
            $updates[] = 'first_responded_at = :first_resp';
            $params['first_resp'] = $now->format('Y-m-d H:i:s');
        }

        if (in_array($newStatus, [TicketStatus::AGUARDANDO_SOLICITANTE, TicketStatus::AGUARDANDO_TERCEIRO], true)) {
            if ($ticket['sla_paused_at'] === null) {
                $updates[] = 'sla_paused_at = :paused_at';
                $params['paused_at'] = $now->format('Y-m-d H:i:s');
            }
        } elseif ($newStatus === TicketStatus::EM_ANDAMENTO && $ticket['sla_paused_at'] !== null) {
            $holidays = $this->getCompanyHolidays($tenantId, (string) $ticket['company_id']);
            $pausedAt = new DateTimeImmutable((string) $ticket['sla_paused_at']);
            $pausedMins = $this->slaService->diffBusinessMinutes($pausedAt, $now, $holidays);
            $newResDue = $this->slaService->addBusinessMinutes(
                new DateTimeImmutable((string) $ticket['resolution_due_at']),
                $pausedMins,
                $holidays
            );
            $updates[] = 'sla_paused_at = NULL';
            $updates[] = 'sla_paused_minutes = sla_paused_minutes + :add_mins';
            $updates[] = 'resolution_due_at = :new_due';
            $params['add_mins'] = $pausedMins;
            $params['new_due'] = $newResDue->format('Y-m-d H:i:s');
        }

        if ($newStatus === TicketStatus::RESOLVIDO) {
            $updates[] = 'resolved_at = :resolved_at';
            $params['resolved_at'] = $now->format('Y-m-d H:i:s');
        }

        if ($newStatus === TicketStatus::CONCLUIDO) {
            $updates[] = 'closed_at = :closed_at';
            $params['closed_at'] = $now->format('Y-m-d H:i:s');
            if (isset($body['csat_score'])) {
                $updates[] = 'csat_score = :csat';
                $params['csat'] = max(1, min(5, (int) $body['csat_score']));
            }
        }

        $sql = 'UPDATE it_tickets SET ' . implode(', ', $updates) . ' WHERE id = :id AND tenant_id = :t';
        $this->pdo->prepare($sql)->execute($params);

        // Encerramento em lote de chamados filhos quando o Pai é resolvido/concluído
        if (in_array($newStatus, [TicketStatus::RESOLVIDO, TicketStatus::CONCLUIDO], true)) {
            $userId = (string) ($authUser['sub'] ?? '');
            $childrenStmt = $this->pdo->prepare('SELECT id FROM it_tickets WHERE parent_ticket_id = :pid AND tenant_id = :t');
            $childrenStmt->execute(['pid' => $id, 't' => $tenantId]);
            $children = $childrenStmt->fetchAll();

            foreach ($children as $child) {
                $this->pdo->prepare(
                    "UPDATE it_tickets SET status = :st, resolved_at = COALESCE(resolved_at, NOW()) WHERE id = :cid AND tenant_id = :t"
                )->execute(['st' => $newStatus->value, 'cid' => $child['id'], 't' => $tenantId]);

                if ($userId !== '') {
                    $this->pdo->prepare(
                        "INSERT INTO it_ticket_comments (tenant_id, ticket_id, author_user_id, comment_type, body)
                         VALUES (:t, :cid, :uid, 'mudanca_status', :body)"
                    )->execute([
                        't' => $tenantId,
                        'cid' => $child['id'],
                        'uid' => $userId,
                        'body' => 'Encerrado automaticamente em lote pela resolução do incidente principal ' . $ticket['ticket_code'],
                    ]);
                }
            }
        }

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function activeMassIncidents(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $stmt = $this->pdo->prepare(
            "SELECT t.id, t.ticket_code, t.subject, t.status, t.priority, t.created_at, c.trade_name AS company_name
             FROM it_tickets t
             INNER JOIN companies c ON c.id = t.company_id AND c.tenant_id = t.tenant_id
             WHERE t.tenant_id = :t
               AND t.priority = 'P1'
               AND t.status IN ('aberto', 'em_andamento')
               AND (t.system_scope = 'compartilhado_holding' OR t.affected_scope IN ('toda_empresa', 'multiplas_empresas'))
             ORDER BY t.created_at DESC"
        );
        $stmt->execute(['t' => $tenantId]);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function linkParent(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();
        $parentId = trim((string) ($body['parent_ticket_id'] ?? ''));

        if ($parentId === '' || $parentId === $id) {
            $this->jsonError(422, 'parent_ticket_id inválido.');
            return;
        }

        $this->pdo->prepare(
            'UPDATE it_tickets SET parent_ticket_id = :pid WHERE id = :id AND tenant_id = :t'
        )->execute(['pid' => $parentId, 'id' => $id, 't' => $tenantId]);

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function convertToTask(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $tStmt = $this->pdo->prepare('SELECT * FROM it_tickets WHERE id = :id AND tenant_id = :t LIMIT 1');
        $tStmt->execute(['id' => $id, 't' => $tenantId]);
        $ticket = $tStmt->fetch();

        if (!$ticket) {
            $this->jsonError(404, 'Chamado não encontrado.');
            return;
        }

        $boardId = (string) $this->pdo->query("SELECT id FROM boards WHERE tenant_id = '{$tenantId}' ORDER BY created_at ASC LIMIT 1")->fetchColumn();
        if ($boardId === '') {
            $this->jsonError(422, 'Nenhum quadro de planejamento encontrado.');
            return;
        }

        $taskStmt = $this->pdo->prepare(
            "INSERT INTO tasks (tenant_id, board_id, department_id, title, description, status, priority)
             VALUES (:t, :b, :d, :title, :desc, 'pendente', 'alta')
             RETURNING id"
        );
        $taskStmt->execute([
            't' => $tenantId,
            'b' => $boardId,
            'd' => $ticket['department_id'],
            'title' => '[' . $ticket['ticket_code'] . '] ' . $ticket['subject'],
            'desc' => $ticket['description'],
        ]);
        $taskId = (string) $taskStmt->fetchColumn();

        $this->pdo->prepare(
            "UPDATE it_tickets SET planned_task_id = :tid, status = 'aguardando_terceiro' WHERE id = :id AND tenant_id = :t"
        )->execute(['tid' => $taskId, 'id' => $id, 't' => $tenantId]);

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => ['task_id' => $taskId]], JSON_UNESCAPED_UNICODE);
    }

    public function publishKbArticle(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');

        $tStmt = $this->pdo->prepare('SELECT * FROM it_tickets WHERE id = :id AND tenant_id = :t LIMIT 1');
        $tStmt->execute(['id' => $id, 't' => $tenantId]);
        $ticket = $tStmt->fetch();
        if (!$ticket) {
            $this->jsonError(404, 'Chamado não encontrado.');
            return;
        }

        $wsStmt = $this->pdo->prepare('SELECT id FROM workspaces WHERE tenant_id = :t ORDER BY created_at ASC LIMIT 1');
        $wsStmt->execute(['t' => $tenantId]);
        $wsId = (string) $wsStmt->fetchColumn();
        if ($wsId === '') {
            $this->jsonError(422, 'Nenhum workspace encontrado.');
            return;
        }

        $contentJson = json_encode([
            'type' => 'doc',
            'content' => [
                ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Base de Conhecimento — Origem: ' . $ticket['ticket_code']]]],
                ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $ticket['description']]]],
            ],
        ], JSON_UNESCAPED_UNICODE);

        $docStmt = $this->pdo->prepare(
            "INSERT INTO documents (tenant_id, workspace_id, author_id, title, doc_type, content_json)
             VALUES (:t, :w, :u, :title, 'documento', :json)
             RETURNING id"
        );
        $docStmt->execute([
            't' => $tenantId,
            'w' => $wsId,
            'u' => $userId,
            'title' => '[KB TI] ' . $ticket['subject'],
            'json' => $contentJson,
        ]);

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => ['document_id' => (string) $docStmt->fetchColumn()]], JSON_UNESCAPED_UNICODE);
    }

    public function analytics(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $companyId = !empty($_GET['company_id']) ? (string) $_GET['company_id'] : null;
        $where = 'WHERE tenant_id = :t';
        $params = ['t' => $tenantId];
        if ($companyId) {
            $where .= ' AND company_id = :c';
            $params['c'] = $companyId;
        }

        $sumStmt = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total,
                COUNT(CASE WHEN status = 'aberto' THEN 1 END) AS abertos,
                COUNT(CASE WHEN status = 'em_andamento' THEN 1 END) AS em_andamento,
                COUNT(CASE WHEN status IN ('resolvido', 'concluido') AND (resolved_at IS NULL OR resolved_at <= resolution_due_at) THEN 1 END) AS sla_ok,
                COUNT(CASE WHEN status NOT IN ('resolvido', 'concluido') AND resolution_due_at < NOW() THEN 1 END) AS sla_breached
             FROM it_tickets {$where}"
        );
        $sumStmt->execute($params);
        $summary = $sumStmt->fetch() ?: [];

        $queueStmt = $this->pdo->prepare(
            "SELECT assigned_queue,
                    COUNT(*) AS total,
                    ROUND(AVG(csat_score), 2) AS avg_csat,
                    ROUND(AVG(TIMESTAMPDIFF(MINUTE, created_at, COALESCE(resolved_at, NOW()))), 0) AS avg_resolution_mins
             FROM it_tickets {$where}
             GROUP BY assigned_queue"
        );
        $queueStmt->execute($params);

        $catStmt = $this->pdo->prepare(
            "SELECT category, COUNT(*) AS total FROM it_tickets {$where} GROUP BY category ORDER BY total DESC"
        );
        $catStmt->execute($params);

        echo json_encode([
            'ok' => true,
            'data' => [
                'summary' => $summary,
                'by_queue' => $queueStmt->fetchAll(),
                'by_category' => $catStmt->fetchAll(),
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    public function mentionableUsers(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $q = trim((string) ($_GET['q'] ?? ''));

        $tStmt = $this->pdo->prepare('SELECT company_id FROM it_tickets WHERE id = :id AND tenant_id = :t LIMIT 1');
        $tStmt->execute(['id' => $id, 't' => $tenantId]);
        $companyId = $tStmt->fetchColumn();
        if (!$companyId) {
            $this->jsonError(404, 'Chamado não encontrado.');
            return;
        }

        $like = '%' . $q . '%';
        $stmt = $this->pdo->prepare(
            "SELECT DISTINCT u.id, u.name, u.email, u.role_code
             FROM users u
             LEFT JOIN employees e ON e.user_id = u.id AND e.tenant_id = u.tenant_id
             LEFT JOIN employee_companies ec ON ec.employee_id = e.id AND ec.tenant_id = u.tenant_id
             WHERE u.tenant_id = :t AND u.active = 1
               AND (u.name LIKE :q1 OR u.email LIKE :q2)
               AND (
                   e.company_id = :cid1
                   OR ec.company_id = :cid2
                   OR UPPER(u.role_code) IN ('ADMIN', 'ADMIN_TI', 'ANALISTA_TI', 'RESOLVE')
               )
             ORDER BY u.name ASC
             LIMIT 10"
        );
        $stmt->execute([
            't' => $tenantId,
            'q1' => $like,
            'q2' => $like,
            'cid1' => $companyId,
            'cid2' => $companyId,
        ]);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function uploadAttachment(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
            $this->jsonError(422, 'Nenhum arquivo enviado.');
            return;
        }

        $file = $_FILES['file'];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->jsonError(400, 'Falha no upload.');
            return;
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > 5 * 1024 * 1024) {
            $this->jsonError(422, 'O anexo deve ter no máximo 5MB.');
            return;
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo !== false ? (string) finfo_file($finfo, $tmpPath) : '';
        if ($finfo !== false) {
            finfo_close($finfo);
        }

        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
        ];
        if (!isset($allowed[$mime])) {
            $this->jsonError(422, 'Formato inválido. Aceito apenas JPEG, PNG, WebP ou PDF.');
            return;
        }

        $base = $_ENV['STORAGE_PATH'] ?? getenv('STORAGE_PATH') ?: (__DIR__ . '/../../../../storage');
        if (!str_starts_with($base, '/') && !preg_match('/^[A-Za-z]:\\\\/', $base)) {
            $base = __DIR__ . '/../../../../public/' . $base;
        }
        $dir = rtrim($base, '/\\') . "/private/it_tickets/{$tenantId}/{$id}";
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            $this->jsonError(500, 'Falha ao criar diretório de anexos.');
            return;
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
        if (!move_uploaded_file($tmpPath, "{$dir}/{$filename}")) {
            $this->jsonError(500, 'Falha ao salvar anexo.');
            return;
        }

        http_response_code(201);
        echo json_encode([
            'ok' => true,
            'data' => [
                'filename' => $filename,
                'mime_type' => $mime,
                'size' => $size,
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return string[]
     */
    private function getCompanyHolidays(string $tenantId, string $companyId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT holiday_date FROM company_holidays WHERE tenant_id = :t AND (company_id IS NULL OR company_id = :c)'
        );
        $stmt->execute(['t' => $tenantId, 'c' => $companyId]);
        return array_map(static fn (array $r): string => (string) $r['holiday_date'], $stmt->fetchAll());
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
