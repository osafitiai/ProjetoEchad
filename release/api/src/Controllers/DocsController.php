<?php

declare(strict_types=1);

namespace Echad\Controllers;

use Echad\Config\Database;
use Echad\Middleware\AuthMiddleware;

final class DocsController extends BaseController
{
    public function listDocuments(): void
    {
        AuthMiddleware::authenticate();
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT id, workspace_id, author_id, title, doc_type, version, updated_at FROM documents WHERE doc_type = 'documento' ORDER BY updated_at DESC");
        $stmt->execute();

        $this->json(200, ['documentos' => $stmt->fetchAll()]);
    }
}
