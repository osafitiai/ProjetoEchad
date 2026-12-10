<?php

declare(strict_types=1);

namespace Echad\Controllers;

abstract class BaseController
{
    /**
     * @param array<string, mixed> $data
     */
    protected function json(int $status, array $data): never
    {
        http_response_code($status);
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * @return array<string, mixed>
     */
    protected function body(): array
    {
        $decoded = json_decode((string) file_get_contents('php://input'), true);
        return is_array($decoded) ? $decoded : [];
    }
}
