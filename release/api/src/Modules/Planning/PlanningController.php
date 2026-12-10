<?php

declare(strict_types=1);

namespace Echad\Modules\Planning;

final class PlanningController
{
    private PlanningRepository $repo;

    public function __construct()
    {
        $this->repo = new PlanningRepository();
    }

    public function listWorkspaces(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $items = $this->repo->listWorkspaces($tenantId);

        echo json_encode(['ok' => true, 'data' => $items], JSON_UNESCAPED_UNICODE);
    }

    public function createWorkspace(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $name = trim((string) ($body['name'] ?? ''));
        if ($name === '') {
            $this->jsonError(422, 'O nome do workspace é obrigatório.');
            return;
        }

        $description = isset($body['description']) ? trim((string) $body['description']) : null;
        $moduleScope = (string) ($body['module_scope'] ?? 'geral');
        $allowedScopes = ['geral', 'rh', 'planejamento', 'financeiro', 'docs', 'canvas'];
        if (!in_array($moduleScope, $allowedScopes, true)) {
            $this->jsonError(422, 'Escopo de módulo inválido.');
            return;
        }

        $created = $this->repo->createWorkspace($tenantId, $name, $description, $moduleScope);
        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => $created], JSON_UNESCAPED_UNICODE);
    }

    public function listBoards(array $authUser, string $workspaceId): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $items = $this->repo->listBoardsByWorkspace($tenantId, $workspaceId);

        echo json_encode(['ok' => true, 'data' => $items], JSON_UNESCAPED_UNICODE);
    }

    public function createBoard(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $workspaceId = trim((string) ($body['workspace_id'] ?? ''));
        $name = trim((string) ($body['name'] ?? ''));
        $boardType = (string) ($body['board_type'] ?? 'kanban');

        if ($workspaceId === '' || $name === '') {
            $this->jsonError(422, 'workspace_id e name são obrigatórios.');
            return;
        }

        if (!in_array($boardType, ['kanban', 'tabela', 'cronograma'], true)) {
            $this->jsonError(422, 'Tipo de quadro inválido.');
            return;
        }

        $created = $this->repo->createBoard($tenantId, $workspaceId, $name, $boardType);
        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => $created], JSON_UNESCAPED_UNICODE);
    }

    public function listTasks(array $authUser, string $boardId): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $items = $this->repo->listTasksByBoard($tenantId, $boardId);

        echo json_encode(['ok' => true, 'data' => $items], JSON_UNESCAPED_UNICODE);
    }

    public function createTask(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $boardId = trim((string) ($body['board_id'] ?? ''));
        $title = trim((string) ($body['title'] ?? ''));

        if ($boardId === '' || $title === '') {
            $this->jsonError(422, 'board_id e title são obrigatórios.');
            return;
        }

        $statusInput = (string) ($body['status'] ?? TaskStatus::PENDENTE->value);
        $status = TaskStatus::tryFrom($statusInput);
        if ($status === null) {
            $this->jsonError(422, 'Status de tarefa inválido.');
            return;
        }

        $priorityInput = (string) ($body['priority'] ?? TaskPriority::MEDIA->value);
        $priority = TaskPriority::tryFrom($priorityInput);
        if ($priority === null) {
            $this->jsonError(422, 'Prioridade de tarefa inválida.');
            return;
        }

        $created = $this->repo->createTask($tenantId, [
            'board_id' => $boardId,
            'department_id' => $this->nullableString($body['department_id'] ?? null),
            'assignee_id' => $this->nullableString($body['assignee_id'] ?? null),
            'title' => $title,
            'description' => $this->nullableString($body['description'] ?? null),
            'status' => $status->value,
            'priority' => $priority->value,
            'due_date' => $this->nullableString($body['due_date'] ?? null),
            'estimated_cost' => (float) ($body['estimated_cost'] ?? 0),
            'position_order' => (int) ($body['position_order'] ?? 0),
        ]);

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => $created], JSON_UNESCAPED_UNICODE);
    }

    public function updateTask(array $authUser, string $taskId): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $fields = [];

        if (array_key_exists('title', $body)) {
            $title = trim((string) $body['title']);
            if ($title === '') {
                $this->jsonError(422, 'O título não pode ficar vazio.');
                return;
            }
            $fields['title'] = $title;
        }

        if (array_key_exists('description', $body)) {
            $fields['description'] = $this->nullableString($body['description']);
        }

        if (array_key_exists('status', $body)) {
            $status = TaskStatus::tryFrom((string) $body['status']);
            if ($status === null) {
                $this->jsonError(422, 'Status de tarefa inválido.');
                return;
            }
            $fields['status'] = $status->value;
        }

        if (array_key_exists('priority', $body)) {
            $priority = TaskPriority::tryFrom((string) $body['priority']);
            if ($priority === null) {
                $this->jsonError(422, 'Prioridade de tarefa inválida.');
                return;
            }
            $fields['priority'] = $priority->value;
        }

        if (array_key_exists('assignee_id', $body)) {
            $fields['assignee_id'] = $this->nullableString($body['assignee_id']);
        }

        if (array_key_exists('department_id', $body)) {
            $fields['department_id'] = $this->nullableString($body['department_id']);
        }

        if (array_key_exists('due_date', $body)) {
            $fields['due_date'] = $this->nullableString($body['due_date']);
        }

        if (array_key_exists('estimated_cost', $body)) {
            $fields['estimated_cost'] = (float) $body['estimated_cost'];
        }

        if (array_key_exists('position_order', $body)) {
            $fields['position_order'] = (int) $body['position_order'];
        }

        $updated = $this->repo->updateTaskPartial($tenantId, $taskId, $fields);
        if ($updated === null) {
            $this->jsonError(404, 'Tarefa não encontrada.');
            return;
        }

        echo json_encode(['ok' => true, 'data' => $updated], JSON_UNESCAPED_UNICODE);
    }

    public function deleteTask(array $authUser, string $taskId): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $deleted = $this->repo->deleteTask($tenantId, $taskId);

        if (!$deleted) {
            $this->jsonError(404, 'Tarefa não encontrada.');
            return;
        }

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function lookups(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $data = $this->repo->getLookups($tenantId);

        echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
    }

    private function readJsonBody(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $str = trim((string) $value);
        return $str === '' ? null : $str;
    }

    private function jsonError(int $status, string $message): void
    {
        http_response_code($status);
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    }
}
