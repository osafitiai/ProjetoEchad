<?php

declare(strict_types=1);

namespace Echad\Modules\Docs;

use Echad\Core\Database;
use PDO;

final class DocsRepository
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function listByWorkspace(string $tenantId, string $workspaceId, ?string $docType = null): array
    {
        $sql = 'SELECT d.id, d.tenant_id, d.workspace_id, d.author_id, d.title, d.doc_type,
                       d.created_at, d.updated_at, u.name AS author_name
                FROM documents d
                LEFT JOIN users u ON u.id = d.author_id AND u.tenant_id = d.tenant_id
                WHERE d.tenant_id = :tenant_id AND d.workspace_id = :workspace_id';

        $params = [
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
        ];

        if ($docType !== null) {
            $sql .= ' AND d.doc_type = :doc_type';
            $params['doc_type'] = $docType;
        }

        $sql .= ' ORDER BY d.updated_at DESC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    public function findById(string $tenantId, string $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT d.id, d.tenant_id, d.workspace_id, d.author_id, d.title, d.doc_type,
                    d.content_json, d.created_at, d.updated_at, u.name AS author_name
             FROM documents d
             LEFT JOIN users u ON u.id = d.author_id AND u.tenant_id = d.tenant_id
             WHERE d.id = :id AND d.tenant_id = :tenant_id
             LIMIT 1'
        );
        $stmt->execute([
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function create(
        string $tenantId,
        string $workspaceId,
        string $authorId,
        string $title,
        string $docType,
        string $contentJson
    ): array {
        $stmt = $this->pdo->prepare(
            'INSERT INTO documents (tenant_id, workspace_id, author_id, title, doc_type, content_json)
             VALUES (:tenant_id, :workspace_id, :author_id, :title, :doc_type, :content_json)
             RETURNING id'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'author_id' => $authorId,
            'title' => $title,
            'doc_type' => $docType,
            'content_json' => $contentJson,
        ]);

        $id = (string) $stmt->fetchColumn();
        return $this->findById($tenantId, $id) ?? [];
    }

    /**
     * @return array{conflict: bool, document: ?array}
     */
    public function update(
        string $tenantId,
        string $id,
        string $title,
        string $contentJson,
        ?string $expectedUpdatedAt = null
    ): array {
        if ($expectedUpdatedAt !== null && $expectedUpdatedAt !== '') {
            $stmt = $this->pdo->prepare(
                'UPDATE documents
                 SET title = :title, content_json = :content_json
                 WHERE id = :id AND tenant_id = :tenant_id AND updated_at = :expected_updated_at'
            );
            $stmt->execute([
                'title' => $title,
                'content_json' => $contentJson,
                'id' => $id,
                'tenant_id' => $tenantId,
                'expected_updated_at' => $expectedUpdatedAt,
            ]);

            if ($stmt->rowCount() === 0) {
                $existing = $this->findById($tenantId, $id);
                return [
                    'conflict' => $existing !== null,
                    'document' => $existing,
                ];
            }

            return [
                'conflict' => false,
                'document' => $this->findById($tenantId, $id),
            ];
        }

        $stmt = $this->pdo->prepare(
            'UPDATE documents
             SET title = :title, content_json = :content_json
             WHERE id = :id AND tenant_id = :tenant_id'
        );
        $stmt->execute([
            'title' => $title,
            'content_json' => $contentJson,
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        return [
            'conflict' => false,
            'document' => $this->findById($tenantId, $id),
        ];
    }

    public function delete(string $tenantId, string $id): bool
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM documents WHERE id = :id AND tenant_id = :tenant_id'
        );
        $stmt->execute([
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        return $stmt->rowCount() > 0;
    }
}
