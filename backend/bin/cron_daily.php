<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Core/Database.php';

use Echad\Core\Database;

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

$pdo = Database::getConnection();

// Verifica contratos entrando na janela de aviso prévio (notice_days)
$stmt = $pdo->prepare(
    "UPDATE it_contracts
     SET status = 'em_renovacao'
     WHERE status = 'ativo'
       AND DATEDIFF(renewal_date, CURDATE()) <= notice_days"
);
$stmt->execute();
$updated = $stmt->rowCount();

$logLine = sprintf("[%s] cron_daily: %d contrato(s) movido(s) para em_renovacao.\n", date('Y-m-d H:i:s'), $updated);
echo $logLine;
file_put_contents(__DIR__ . '/../storage/cron_daily.log', $logLine, FILE_APPEND);

// Encerra automaticamente chamados resolvidos há mais de 48h úteis (~72h corridas) sem contestação
$closeStmt = $pdo->prepare(
    "UPDATE it_tickets
     SET status = 'concluido', closed_at = NOW()
     WHERE status = 'resolvido'
       AND resolved_at IS NOT NULL
       AND resolved_at <= DATE_SUB(NOW(), INTERVAL 72 HOUR)"
);
$closeStmt->execute();
$closedTickets = $closeStmt->rowCount();
$ticketLog = sprintf("[%s] cron_daily: %d chamado(s) encerrado(s) automaticamente.\n", date('Y-m-d H:i:s'), $closedTickets);
echo $ticketLog;
file_put_contents(__DIR__ . '/../storage/cron_daily.log', $ticketLog, FILE_APPEND);

// Lembrete de metas sem check-in há > 15 dias ou vencendo em 7 dias
$goalStmt = $pdo->prepare(
    "SELECT g.tenant_id, g.company_id, g.title, e.email, e.full_name
     FROM hr_goals g
     INNER JOIN employees e ON e.id = g.owner_employee_id AND e.tenant_id = g.tenant_id
     WHERE g.health_status != 'concluido'
       AND e.email != ''
       AND (g.updated_at <= DATE_SUB(NOW(), INTERVAL 15 DAY)
            OR (g.due_date IS NOT NULL AND DATEDIFF(g.due_date, CURDATE()) BETWEEN 0 AND 7))"
);
$goalStmt->execute();
$goalReminders = 0;
foreach ($goalStmt->fetchAll() as $gr) {
    $pdo->prepare(
        "INSERT INTO hr_notification_queue (tenant_id, company_id, recipient_email, recipient_name, subject, html_body, status, scheduled_at)
         VALUES (:t, :c, :email, :name, :subj, :html, 'pendente', NOW())"
    )->execute([
        't' => $gr['tenant_id'],
        'c' => $gr['company_id'],
        'email' => $gr['email'],
        'name' => $gr['full_name'],
        'subj' => 'Lembrete de Meta: ' . $gr['title'],
        'html' => '<p>Sua meta <strong>' . htmlspecialchars((string) $gr['title']) . '</strong> precisa de atualização de check-in no Projeto Echad.</p>',
    ]);
    $goalReminders++;
}
$goalLog = sprintf("[%s] cron_daily: %d lembrete(s) de meta enfileirado(s).\n", date('Y-m-d H:i:s'), $goalReminders);
echo $goalLog;
file_put_contents(__DIR__ . '/../storage/cron_daily.log', $goalLog, FILE_APPEND);

// Atualiza status de laudos de Facilities (vencendo / vencido)
$pdo->exec(
    "UPDATE facility_compliance_docs
     SET status = CASE
         WHEN valid_until < CURDATE() THEN 'vencido'
         WHEN DATEDIFF(valid_until, CURDATE()) <= alert_days_before THEN 'vencendo'
         ELSE 'vigente'
     END"
);
