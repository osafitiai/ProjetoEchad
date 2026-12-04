<?php

declare(strict_types=1);

namespace Echad\Controllers;

use Echad\Config\Database;
use Echad\Middleware\AuthMiddleware;

final class CanvasController extends BaseController
{
    public function listBoards(): void
    {
        AuthMiddleware::authenticate();
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT id, workspace_id, author_id, title, doc_type, version, updated_at FROM documents WHERE doc_type = 'quadro_visual' ORDER BY updated_at DESC");
        $stmt->execute();

        $this->json(200, ['quadros' => $stmt->fetchAll()]);
    }
}
