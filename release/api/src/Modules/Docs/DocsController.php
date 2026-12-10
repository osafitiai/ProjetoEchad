<?php

declare(strict_types=1);

namespace Echad\Modules\Docs;

final class DocsController
{
    private const int MAX_UPLOAD_BYTES = 5 * 1024 * 1024; // 5MB
    private const array ALLOWED_MIME_EXT = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    private DocsRepository $repo;

    public function __construct()
    {
        $this->repo = new DocsRepository();
    }

    public function listByWorkspace(array $authUser, string $workspaceId): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $docTypeParam = isset($_GET['doc_type']) ? trim((string) $_GET['doc_type']) : null;

        if ($docTypeParam !== null && $docTypeParam !== '') {
            $docType = DocumentType::tryFrom($docTypeParam);
            if ($docType === null) {
                $this->jsonError(422, 'Tipo de documento inválido.');
                return;
            }
            $docTypeParam = $docType->value;
        } else {
            $docTypeParam = null;
        }

        $items = $this->repo->listByWorkspace($tenantId, $workspaceId, $docTypeParam);
        echo json_encode(['ok' => true, 'data' => $items], JSON_UNESCAPED_UNICODE);
    }

    public function show(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $doc = $this->repo->findById($tenantId, $id);

        if ($doc === null) {
            $this->jsonError(404, 'Documento não encontrado.');
            return;
        }

        echo json_encode(['ok' => true, 'data' => $doc], JSON_UNESCAPED_UNICODE);
    }

    public function create(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $authorId = (string) ($authUser['sub'] ?? '');
        $body = $this->readJsonBody();

        $workspaceId = trim((string) ($body['workspace_id'] ?? ''));
        $title = trim((string) ($body['title'] ?? ''));
        $docTypeInput = (string) ($body['doc_type'] ?? DocumentType::DOCUMENTO->value);

        if ($workspaceId === '' || $title === '') {
            $this->jsonError(422, 'workspace_id e title são obrigatórios.');
            return;
        }

        $docType = DocumentType::tryFrom($docTypeInput);
        if ($docType === null) {
            $this->jsonError(422, 'Tipo de documento inválido.');
            return;
        }

        $defaultContent = $docType === DocumentType::QUADRO_VISUAL
            ? '{"nodes":[],"edges":[],"viewport":{"x":0,"y":0,"zoom":1}}'
            : '{"blocks":[{"type":"paragraph","text":""}]}';

        $contentJson = isset($body['content_json'])
            ? (is_string($body['content_json']) ? $body['content_json'] : (string) json_encode($body['content_json'], JSON_UNESCAPED_UNICODE))
            : $defaultContent;

        if (!json_validate($contentJson)) {
            $this->jsonError(422, 'content_json inválido.');
            return;
        }

        $created = $this->repo->create($tenantId, $workspaceId, $authorId, $title, $docType->value, $contentJson);
        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => $created], JSON_UNESCAPED_UNICODE);
    }

    public function update(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $title = trim((string) ($body['title'] ?? ''));
        if ($title === '') {
            $this->jsonError(422, 'O título é obrigatório.');
            return;
        }

        $contentRaw = $body['content_json'] ?? '{}';
        $contentJson = is_string($contentRaw)
            ? $contentRaw
            : (string) json_encode($contentRaw, JSON_UNESCAPED_UNICODE);

        if (!json_validate($contentJson)) {
            $this->jsonError(422, 'content_json inválido.');
            return;
        }

        $expectedUpdatedAt = isset($body['updated_at']) ? trim((string) $body['updated_at']) : null;
        $result = $this->repo->update($tenantId, $id, $title, $contentJson, $expectedUpdatedAt);

        if ($result['conflict']) {
            http_response_code(409);
            echo json_encode([
                'ok' => false,
                'error' => 'Conflito de edição: o documento foi modificado por outro usuário.',
                'data' => $result['document'],
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        if ($result['document'] === null) {
            $this->jsonError(404, 'Documento não encontrado.');
            return;
        }

        echo json_encode(['ok' => true, 'data' => $result['document']], JSON_UNESCAPED_UNICODE);
    }

    public function delete(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $deleted = $this->repo->delete($tenantId, $id);

        if (!$deleted) {
            $this->jsonError(404, 'Documento não encontrado.');
            return;
        }

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function upload(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');

        if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
            $this->jsonError(422, 'Nenhum arquivo enviado.');
            return;
        }

        $file = $_FILES['file'];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->jsonError(400, 'Falha no upload do arquivo.');
            return;
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_UPLOAD_BYTES) {
            $this->jsonError(422, 'O arquivo deve ter no máximo 5MB.');
            return;
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo !== false ? (string) finfo_file($finfo, $tmpPath) : '';
        if ($finfo !== false) {
            finfo_close($finfo);
        }

        if (!isset(self::ALLOWED_MIME_EXT[$mime])) {
            $this->jsonError(422, 'Formato não permitido. Envie apenas JPEG, PNG ou WebP.');
            return;
        }

        $ext = self::ALLOWED_MIME_EXT[$mime];
        $uuid = $this->generateUuidV4();
        $filename = "{$uuid}.{$ext}";

        $uploadDir = $this->getUploadDir($tenantId);
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
            $this->jsonError(500, 'Não foi possível criar o diretório de uploads.');
            return;
        }

        $destination = "{$uploadDir}/{$filename}";
        if (!move_uploaded_file($tmpPath, $destination)) {
            $this->jsonError(500, 'Não foi possível salvar o arquivo.');
            return;
        }

        http_response_code(201);
        echo json_encode([
            'ok' => true,
            'data' => [
                'filename' => $filename,
                'mime_type' => $mime,
                'size' => $size,
                'url' => "/api/documents/files/{$tenantId}/{$filename}",
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    public function serveFile(array $authUser, string $tenantId, string $filename): void
    {
        $authTenantId = (string) ($authUser['tenant_id'] ?? '');
        if ($authTenantId === '' || !hash_equals($authTenantId, $tenantId)) {
            $this->jsonError(403, 'Acesso negado ao arquivo.');
            return;
        }

        if (!preg_match('/^[a-f0-9\-]{36}\.(jpg|png|webp)$/i', $filename)) {
            $this->jsonError(400, 'Nome de arquivo inválido.');
            return;
        }

        $path = $this->getUploadDir($tenantId) . '/' . $filename;
        if (!is_file($path)) {
            $this->jsonError(404, 'Arquivo não encontrado.');
            return;
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo !== false ? (string) finfo_file($finfo, $path) : 'application/octet-stream';
        if ($finfo !== false) {
            finfo_close($finfo);
        }

        header("Content-Type: {$mime}");
        header('Cache-Control: private, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . (string) filesize($path));
        readfile($path);
    }

    private function getUploadDir(string $tenantId): string
    {
        $base = $_ENV['STORAGE_PATH'] ?? getenv('STORAGE_PATH') ?: (__DIR__ . '/../../../storage');
        if (!str_starts_with($base, '/') && !preg_match('/^[A-Za-z]:\\\\/', $base)) {
            $base = __DIR__ . '/../../../public/' . $base;
        }
        return rtrim($base, '/\\') . '/uploads/' . $tenantId;
    }

    private function generateUuidV4(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    private function readJsonBody(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function jsonError(int $status, string $message): void
    {
        http_response_code($status);
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    }
}
