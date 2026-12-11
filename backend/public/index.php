<?php

declare(strict_types=1);

use Echad\Core\AuthMiddleware;
use Echad\Core\Database;
use Echad\Modules\Admin\AdminUsersController;
use Echad\Modules\Auth\AuthController;
use Echad\Modules\Dashboard\DashboardController;
use Echad\Modules\Docs\DocsController;
use Echad\Modules\Facilities\Hard\HardFacilitiesController;
use Echad\Modules\Finance\FinanceController;
use Echad\Modules\HR\Engagement\AnnouncementsController;
use Echad\Modules\HR\Engagement\SmtpSettingsController;
use Echad\Modules\HR\Feedback\FeedbackController;
use Echad\Modules\HR\Goals\GoalsController;
use Echad\Modules\HR\HrController;
use Echad\Modules\IT\Assets\AssetsController;
use Echad\Modules\IT\Billing\BillingController;
use Echad\Modules\IT\CompaniesController;
use Echad\Modules\IT\Contracts\ContractsController;
use Echad\Modules\IT\Tickets\TicketsController;
use Echad\Modules\IT\Vault\VaultController;
use Echad\Modules\Planning\PlanningController;
use Echad\Modules\Search\SearchController;

// Autoloader PSR-4 (usa vendor/autoload.php se existir, senão resolve Echad\ -> src/)
$vendorAutoload = __DIR__ . '/../vendor/autoload.php';
if (is_file($vendorAutoload)) {
    require_once $vendorAutoload;
} else {
    spl_autoload_register(static function (string $class): void {
        $prefix = 'Echad\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }
        $relative = substr($class, strlen($prefix));
        $file = __DIR__ . '/../src/' . str_replace('\\', '/', $relative) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    });
}

// Carregador simples de .env
$envFile = __DIR__ . '/../.env';
if (is_file($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $trimmed, 2);
        $key = trim($key);
        $value = trim($value, " \t\n\r\0\x0B\"'");
        if ($key !== '' && getenv($key) === false) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
        }
    }
}

// Headers padrão e CORS
$allowedOrigin = $_ENV['CORS_ALLOWED_ORIGIN'] ?? getenv('CORS_ALLOWED_ORIGIN') ?: '*';
header('Content-Type: application/json; charset=utf-8');
header("Access-Control-Allow-Origin: {$allowedOrigin}");
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Tratamento global de erros e exceções em JSON
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(static function (Throwable $e): void {
    $code = $e->getCode();
    $status = ($code >= 400 && $code < 600) ? $code : 500;
    http_response_code($status);

    $isDev = (($_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: 'production') === 'development');
    echo json_encode([
        'ok' => false,
        'error' => $isDev ? $e->getMessage() : 'Erro interno do servidor.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
});

// Roteador limpo
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = '/' . trim($uriPath, '/');

if ($method === 'GET' && $path === '/api/health') {
    $pdo = Database::getConnection();
    $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();

    echo json_encode([
        'ok' => true,
        'status' => 'healthy',
        'database' => [
            'connected' => true,
            'version' => $version,
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method === 'POST' && $path === '/api/auth/login') {
    (new AuthController())->login();
    exit;
}

if ($method === 'GET' && $path === '/api/auth/me') {
    $authUser = AuthMiddleware::requireAuth();
    (new AuthController())->me($authUser);
    exit;
}

// Módulo de Planejamento & Tarefas (protegido por JWT)
if ($method === 'GET' && $path === '/api/workspaces') {
    $authUser = AuthMiddleware::requireAuth();
    (new PlanningController())->listWorkspaces($authUser);
    exit;
}

if ($method === 'POST' && $path === '/api/workspaces') {
    $authUser = AuthMiddleware::requireAuth();
    (new PlanningController())->createWorkspace($authUser);
    exit;
}

if ($method === 'GET' && preg_match('#^/api/workspaces/([^/]+)/boards$#', $path, $matches)) {
    $authUser = AuthMiddleware::requireAuth();
    (new PlanningController())->listBoards($authUser, $matches[1]);
    exit;
}

if ($method === 'POST' && $path === '/api/boards') {
    $authUser = AuthMiddleware::requireAuth();
    (new PlanningController())->createBoard($authUser);
    exit;
}

if ($method === 'GET' && preg_match('#^/api/boards/([^/]+)/tasks$#', $path, $matches)) {
    $authUser = AuthMiddleware::requireAuth();
    (new PlanningController())->listTasks($authUser, $matches[1]);
    exit;
}

if ($method === 'POST' && $path === '/api/tasks') {
    $authUser = AuthMiddleware::requireAuth();
    (new PlanningController())->createTask($authUser);
    exit;
}

if ($method === 'PATCH' && preg_match('#^/api/tasks/([^/]+)$#', $path, $matches)) {
    $authUser = AuthMiddleware::requireAuth();
    (new PlanningController())->updateTask($authUser, $matches[1]);
    exit;
}

if ($method === 'DELETE' && preg_match('#^/api/tasks/([^/]+)$#', $path, $matches)) {
    $authUser = AuthMiddleware::requireAuth();
    (new PlanningController())->deleteTask($authUser, $matches[1]);
    exit;
}

if ($method === 'GET' && $path === '/api/planning/lookups') {
    $authUser = AuthMiddleware::requireAuth();
    (new PlanningController())->lookups($authUser);
    exit;
}

// Módulo Docs & Canvas (protegido por JWT)
if ($method === 'GET' && preg_match('#^/api/workspaces/([^/]+)/documents$#', $path, $matches)) {
    $authUser = AuthMiddleware::requireAuth();
    (new DocsController())->listByWorkspace($authUser, $matches[1]);
    exit;
}

if ($method === 'GET' && preg_match('#^/api/documents/files/([^/]+)/([^/]+)$#', $path, $matches)) {
    $authUser = AuthMiddleware::requireAuth();
    (new DocsController())->serveFile($authUser, $matches[1], $matches[2]);
    exit;
}

if ($method === 'GET' && preg_match('#^/api/documents/([^/]+)$#', $path, $matches)) {
    $authUser = AuthMiddleware::requireAuth();
    (new DocsController())->show($authUser, $matches[1]);
    exit;
}

if ($method === 'POST' && $path === '/api/documents/upload') {
    $authUser = AuthMiddleware::requireAuth();
    (new DocsController())->upload($authUser);
    exit;
}

if ($method === 'POST' && $path === '/api/documents') {
    $authUser = AuthMiddleware::requireAuth();
    (new DocsController())->create($authUser);
    exit;
}

if ($method === 'PUT' && preg_match('#^/api/documents/([^/]+)$#', $path, $matches)) {
    $authUser = AuthMiddleware::requireAuth();
    (new DocsController())->update($authUser, $matches[1]);
    exit;
}

if ($method === 'DELETE' && preg_match('#^/api/documents/([^/]+)$#', $path, $matches)) {
    $authUser = AuthMiddleware::requireAuth();
    (new DocsController())->delete($authUser, $matches[1]);
    exit;
}

// Módulo RH (protegido por JWT)
if ($method === 'GET' && $path === '/api/hr/departments') {
    (new HrController())->listDepartments(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && $path === '/api/hr/departments') {
    (new HrController())->createDepartment(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'PUT' && preg_match('#^/api/hr/departments/([^/]+)$#', $path, $m)) {
    (new HrController())->updateDepartment(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'DELETE' && preg_match('#^/api/hr/departments/([^/]+)$#', $path, $m)) {
    (new HrController())->deleteDepartment(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}

if ($method === 'GET' && $path === '/api/hr/employees') {
    (new HrController())->listEmployees(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && $path === '/api/hr/employees') {
    (new HrController())->createEmployee(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'PUT' && preg_match('#^/api/hr/employees/([^/]+)$#', $path, $m)) {
    (new HrController())->updateEmployee(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'DELETE' && preg_match('#^/api/hr/employees/([^/]+)$#', $path, $m)) {
    (new HrController())->deleteEmployee(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}

if ($method === 'GET' && $path === '/api/hr/workload') {
    (new HrController())->workload(AuthMiddleware::requireAuth());
    exit;
}

if ($method === 'GET' && $path === '/api/hr/leaves') {
    (new HrController())->listLeaves(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && $path === '/api/hr/leaves') {
    (new HrController())->createLeave(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'PATCH' && preg_match('#^/api/hr/leaves/([^/]+)$#', $path, $m)) {
    (new HrController())->updateLeaveStatus(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}

// Módulo Financeiro (protegido por JWT)
if ($method === 'GET' && $path === '/api/finance/entries') {
    (new FinanceController())->listEntries(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && $path === '/api/finance/entries') {
    (new FinanceController())->createEntry(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'PUT' && preg_match('#^/api/finance/entries/([^/]+)$#', $path, $m)) {
    (new FinanceController())->updateEntry(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'DELETE' && preg_match('#^/api/finance/entries/([^/]+)$#', $path, $m)) {
    (new FinanceController())->deleteEntry(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'GET' && $path === '/api/finance/budget-vs-actual') {
    (new FinanceController())->budgetVsActual(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && preg_match('#^/api/finance/entries/from-task/([^/]+)$#', $path, $m)) {
    (new FinanceController())->createFromTask(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}

// Dashboard Executivo (protegido por JWT)
if ($method === 'GET' && $path === '/api/dashboard/summary') {
    (new DashboardController())->summary(AuthMiddleware::requireAuth());
    exit;
}

// Busca Global Unificada (protegida por JWT)
if ($method === 'GET' && $path === '/api/search') {
    (new SearchController())->search(AuthMiddleware::requireAuth());
    exit;
}

// Administração de Usuários (restrito a ADMIN)
if ($method === 'GET' && $path === '/api/admin/users') {
    (new AdminUsersController())->listUsers(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && $path === '/api/admin/users') {
    (new AdminUsersController())->createUser(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'PATCH' && preg_match('#^/api/admin/users/([^/]+)$#', $path, $m)) {
    (new AdminUsersController())->updateUser(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}

// Pilar de TI — Empresas do Grupo e Cofre de Credenciais
if ($method === 'GET' && $path === '/api/companies') {
    (new CompaniesController())->list(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && $path === '/api/companies') {
    (new CompaniesController())->create(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && preg_match('#^/api/admin/companies/([^/]+)/offboard$#', $path, $m)) {
    (new CompaniesController())->offboard(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}

if ($method === 'GET' && $path === '/api/it/credentials') {
    (new VaultController())->list(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && $path === '/api/it/credentials') {
    (new VaultController())->create(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'PUT' && preg_match('#^/api/it/credentials/([^/]+)$#', $path, $m)) {
    (new VaultController())->update(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'POST' && preg_match('#^/api/it/credentials/([^/]+)/reveal$#', $path, $m)) {
    (new VaultController())->reveal(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'GET' && preg_match('#^/api/it/credentials/([^/]+)/audit$#', $path, $m)) {
    (new VaultController())->audit(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'POST' && preg_match('#^/api/it/credentials/([^/]+)/share$#', $path, $m)) {
    (new VaultController())->share(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'GET' && preg_match('#^/api/it/shared-secret/([^/]+)$#', $path, $m)) {
    (new VaultController())->consumeSharedSecret($m[1]);
    exit;
}

// Pilar de TI — Inventário de Ativos
if ($method === 'GET' && $path === '/api/it/assets/summary') {
    (new AssetsController())->summary(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'GET' && $path === '/api/it/assets') {
    (new AssetsController())->list(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && $path === '/api/it/assets') {
    (new AssetsController())->create(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'PUT' && preg_match('#^/api/it/assets/([^/]+)$#', $path, $m)) {
    (new AssetsController())->update(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'POST' && preg_match('#^/api/it/assets/([^/]+)/move$#', $path, $m)) {
    (new AssetsController())->move(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'GET' && preg_match('#^/api/it/assets/([^/]+)/history$#', $path, $m)) {
    (new AssetsController())->history(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'POST' && preg_match('#^/api/it/assets/([^/]+)/generate-term$#', $path, $m)) {
    (new AssetsController())->generateTerm(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'PATCH' && preg_match('#^/api/it/assets/movements/([^/]+)/confirm-signature$#', $path, $m)) {
    (new AssetsController())->confirmSignature(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}

// Pilar de TI — Contratos e Recorrências
if ($method === 'GET' && $path === '/api/it/contracts/summary') {
    (new ContractsController())->summary(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'GET' && $path === '/api/it/contracts') {
    (new ContractsController())->list(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && $path === '/api/it/contracts') {
    (new ContractsController())->create(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'PUT' && preg_match('#^/api/it/contracts/([^/]+)$#', $path, $m)) {
    (new ContractsController())->update(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'POST' && preg_match('#^/api/it/contracts/([^/]+)/generate-financial-forecast$#', $path, $m)) {
    (new ContractsController())->generateFinancialForecast(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'POST' && preg_match('#^/api/it/contracts/([^/]+)/create-renewal-task$#', $path, $m)) {
    (new ContractsController())->createRenewalTask(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}

// Pilar de TI — Cobranças, XML & Visão Geral Consolidada
if ($method === 'GET' && $path === '/api/it/overview') {
    (new BillingController())->overview(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'GET' && $path === '/api/it/billing') {
    (new BillingController())->list(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && $path === '/api/it/billing/upload') {
    (new BillingController())->upload(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && preg_match('#^/api/it/billing/([^/]+)/approve$#', $path, $m)) {
    (new BillingController())->approve(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'PATCH' && preg_match('#^/api/it/billing/([^/]+)/reject$#', $path, $m)) {
    (new BillingController())->reject(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'GET' && preg_match('#^/api/it/billing/([^/]+)/download$#', $path, $m)) {
    (new BillingController())->download(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}

// Pilar de TI — Chamados (Help Desk / ITSM)
if ($method === 'GET' && $path === '/api/it/tickets/context') {
    (new TicketsController())->context(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'GET' && $path === '/api/it/tickets/active-mass-incidents') {
    (new TicketsController())->activeMassIncidents(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'GET' && $path === '/api/it/tickets/analytics') {
    (new TicketsController())->analytics(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'GET' && $path === '/api/it/tickets') {
    (new TicketsController())->list(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && $path === '/api/it/tickets') {
    (new TicketsController())->create(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && preg_match('#^/api/it/tickets/([^/]+)/link-parent$#', $path, $m)) {
    (new TicketsController())->linkParent(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'POST' && preg_match('#^/api/it/tickets/([^/]+)/convert-to-task$#', $path, $m)) {
    (new TicketsController())->convertToTask(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'POST' && preg_match('#^/api/it/tickets/([^/]+)/publish-kb-article$#', $path, $m)) {
    (new TicketsController())->publishKbArticle(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'GET' && preg_match('#^/api/it/tickets/([^/]+)$#', $path, $m)) {
    (new TicketsController())->show(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'POST' && preg_match('#^/api/it/tickets/([^/]+)/comments$#', $path, $m)) {
    (new TicketsController())->addComment(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'PATCH' && preg_match('#^/api/it/tickets/([^/]+)/status$#', $path, $m)) {
    (new TicketsController())->updateStatus(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'GET' && preg_match('#^/api/it/tickets/([^/]+)/mentionable-users$#', $path, $m)) {
    (new TicketsController())->mentionableUsers(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'POST' && preg_match('#^/api/it/tickets/([^/]+)/attachments$#', $path, $m)) {
    (new TicketsController())->uploadAttachment(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}

// Módulo RH Engajamento & Comunicação Interna
if ($method === 'GET' && $path === '/api/hr/settings/smtp') {
    (new SmtpSettingsController())->listSmtp(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && $path === '/api/hr/settings/smtp') {
    (new SmtpSettingsController())->createSmtp(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'PUT' && preg_match('#^/api/hr/settings/smtp/([^/]+)$#', $path, $m)) {
    (new SmtpSettingsController())->updateSmtp(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'POST' && preg_match('#^/api/hr/settings/smtp/([^/]+)/test$#', $path, $m)) {
    (new SmtpSettingsController())->testSmtp(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}

if ($method === 'GET' && $path === '/api/hr/settings/email-templates') {
    (new SmtpSettingsController())->listTemplates(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && $path === '/api/hr/settings/email-templates') {
    (new SmtpSettingsController())->createTemplate(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'PUT' && preg_match('#^/api/hr/settings/email-templates/([^/]+)$#', $path, $m)) {
    (new SmtpSettingsController())->updateTemplate(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'DELETE' && preg_match('#^/api/hr/settings/email-templates/([^/]+)$#', $path, $m)) {
    (new SmtpSettingsController())->deleteTemplate(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}

if ($method === 'POST' && $path === '/api/hr/announcements') {
    (new AnnouncementsController())->create(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'GET' && $path === '/api/hr/announcements/pending-approval') {
    (new AnnouncementsController())->pendingApproval(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && preg_match('#^/api/hr/announcements/([^/]+)/approve$#', $path, $m)) {
    (new AnnouncementsController())->approve(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'POST' && preg_match('#^/api/hr/announcements/([^/]+)/reject$#', $path, $m)) {
    (new AnnouncementsController())->reject(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'GET' && $path === '/api/hr/announcements/feed') {
    (new AnnouncementsController())->feed(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && preg_match('#^/api/hr/announcements/([^/]+)/acknowledge$#', $path, $m)) {
    (new AnnouncementsController())->acknowledge(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}

// Módulo RH Feedback Hierárquico
if ($method === 'GET' && $path === '/api/hr/feedbacks/eligible-recipients') {
    (new FeedbackController())->eligibleRecipients(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'GET' && $path === '/api/hr/feedbacks') {
    (new FeedbackController())->list(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && $path === '/api/hr/feedbacks') {
    (new FeedbackController())->create(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && preg_match('#^/api/hr/feedbacks/([^/]+)/reply$#', $path, $m)) {
    (new FeedbackController())->reply(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'GET' && $path === '/api/hr/feedback-requests') {
    (new FeedbackController())->listRequests(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && $path === '/api/hr/feedback-requests') {
    (new FeedbackController())->createRequest(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'GET' && $path === '/api/hr/settings/cultural-values') {
    (new FeedbackController())->listCulturalValues(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && $path === '/api/hr/settings/cultural-values') {
    (new FeedbackController())->createCulturalValue(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'PUT' && preg_match('#^/api/hr/settings/cultural-values/([^/]+)$#', $path, $m)) {
    (new FeedbackController())->updateCulturalValue(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}

// Módulo RH Metas & OKRs + Analytics Executivo
if ($method === 'GET' && $path === '/api/hr/goal-cycles') {
    (new GoalsController())->listCycles(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && $path === '/api/hr/goal-cycles') {
    (new GoalsController())->createCycle(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'PUT' && preg_match('#^/api/hr/goal-cycles/([^/]+)$#', $path, $m)) {
    (new GoalsController())->updateCycle(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'GET' && $path === '/api/hr/goals') {
    (new GoalsController())->listGoals(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && $path === '/api/hr/goals') {
    (new GoalsController())->createGoal(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && preg_match('#^/api/hr/key-results/([^/]+)/checkin$#', $path, $m)) {
    (new GoalsController())->checkin(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'GET' && $path === '/api/hr/engagement-analytics') {
    (new GoalsController())->engagementAnalytics(AuthMiddleware::requireAuth());
    exit;
}

// Módulo Facilities — Hard Facilities & Conformidade Legal
if ($method === 'GET' && $path === '/api/facilities/locations') {
    (new HardFacilitiesController())->listLocations(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && $path === '/api/facilities/locations') {
    (new HardFacilitiesController())->createLocation(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'PUT' && preg_match('#^/api/facilities/locations/([^/]+)$#', $path, $m)) {
    (new HardFacilitiesController())->updateLocation(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'GET' && $path === '/api/facilities/hard/summary') {
    (new HardFacilitiesController())->summary(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'GET' && $path === '/api/facilities/hard/assets') {
    (new HardFacilitiesController())->listAssets(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && $path === '/api/facilities/hard/assets') {
    (new HardFacilitiesController())->createAsset(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'PUT' && preg_match('#^/api/facilities/hard/assets/([^/]+)$#', $path, $m)) {
    (new HardFacilitiesController())->updateAsset(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'POST' && preg_match('#^/api/facilities/hard/assets/([^/]+)/maintenance$#', $path, $m)) {
    (new HardFacilitiesController())->recordMaintenance(AuthMiddleware::requireAuth(), $m[1]);
    exit;
}
if ($method === 'GET' && $path === '/api/facilities/compliance') {
    (new HardFacilitiesController())->listCompliance(AuthMiddleware::requireAuth());
    exit;
}
if ($method === 'POST' && $path === '/api/facilities/compliance') {
    (new HardFacilitiesController())->createCompliance(AuthMiddleware::requireAuth());
    exit;
}

http_response_code(404);
echo json_encode([
    'ok' => false,
    'error' => 'Rota não encontrada.',
], JSON_UNESCAPED_UNICODE);
