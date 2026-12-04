<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use Echad\Controllers\AuthController;
use Echad\Controllers\CanvasController;
use Echad\Controllers\DocsController;
use Echad\Controllers\FinanceiroController;
use Echad\Controllers\PlanejamentoController;
use Echad\Controllers\RhController;

require_once __DIR__ . '/../vendor/autoload.php';

$rootDir = dirname(__DIR__);
if (file_exists($rootDir . '/.env')) {
    Dotenv::createImmutable($rootDir)->safeLoad();
}

$allowedOrigin = $_ENV['CORS_ALLOWED_ORIGIN'] ?? '*';
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: ' . $allowedOrigin);
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = preg_replace('#^/api#', '', rtrim($uri, '/')) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    match ([$method, $path]) {
        ['GET', '/'], ['GET', '/health'] => (static function (): void {
            echo json_encode(['status' => 'ok', 'servico' => 'Echad API PHP'], JSON_UNESCAPED_UNICODE);
        })(),
        ['POST', '/auth/login'] => (new AuthController())->login(),
        ['GET', '/rh/colaboradores'] => (new RhController())->listEmployees(),
        ['GET', '/planejamento/tarefas'] => (new PlanejamentoController())->listTasks(),
        ['GET', '/financeiro/lancamentos'] => (new FinanceiroController())->listEntries(),
        ['GET', '/docs'] => (new DocsController())->listDocuments(),
        ['GET', '/canvas'] => (new CanvasController())->listBoards(),
        default => (static function (): void {
            http_response_code(404);
            echo json_encode(['erro' => 'Endpoint não encontrado.'], JSON_UNESCAPED_UNICODE);
        })(),
    };
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['erro' => 'Erro interno no servidor.'], JSON_UNESCAPED_UNICODE);
}
