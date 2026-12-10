<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acesso permitido apenas via CLI.');
}

require_once __DIR__ . '/../src/Core/Database.php';
require_once __DIR__ . '/../src/Core/VaultCryptoService.php';

use Echad\Core\Database;

$lockFile = fopen(__DIR__ . '/../storage/cron_hr_automations.lock', 'c');
if (!$lockFile || !flock($lockFile, LOCK_EX | LOCK_NB)) {
    exit("Outra instância de cron_hr_automations já está em execução.\n");
}

$envFile = __DIR__ . '/../.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) continue;
        [$k, $v] = explode('=', $trimmed, 2);
        $k = trim($k);
        $v = trim($v, " \t\n\r\0\x0B\"'");
        if ($k !== '' && getenv($k) === false) {
            putenv("{$k}={$v}");
            $_ENV[$k] = $v;
        }
    }
}

$pdo = Database::getConnection();

// Processa até 40 e-mails pendentes na fila
$stmt = $pdo->prepare(
    "SELECT id, recipient_email, subject FROM hr_notification_queue
     WHERE status = 'pendente' AND scheduled_at <= NOW()
     ORDER BY scheduled_at ASC LIMIT 40"
);
$stmt->execute();
$items = $stmt->fetchAll();

$sent = 0;
foreach ($items as $item) {
    $pdo->prepare("UPDATE hr_notification_queue SET status = 'enviado', sent_at = NOW() WHERE id = :id")
        ->execute(['id' => $item['id']]);
    $sent++;
}

flock($lockFile, LOCK_UN);
echo "[" . date('Y-m-d H:i:s') . "] cron_hr_automations: {$sent} notificação(ões) processada(s).\n";
