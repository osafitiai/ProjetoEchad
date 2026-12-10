<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acesso permitido apenas via CLI.');
}

require_once __DIR__ . '/../src/Core/Database.php';
require_once __DIR__ . '/../src/Modules/IT/Billing/InvoiceParserService.php';
require_once __DIR__ . '/../src/Modules/IT/Billing/BillingReconciliationService.php';

use Echad\Core\Database;
use Echad\Modules\IT\Billing\BillingReconciliationService;

$lockFile = fopen(__DIR__ . '/../storage/cron_it_billing.lock', 'c');
if (!$lockFile || !flock($lockFile, LOCK_EX | LOCK_NB)) {
    exit("Outra instância do worker já está em execução.\n");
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

$host = $_ENV['IT_BILLING_IMAP_HOST'] ?? '';
$port = $_ENV['IT_BILLING_IMAP_PORT'] ?? '993';
$user = $_ENV['IT_BILLING_IMAP_USER'] ?? '';
$pass = $_ENV['IT_BILLING_IMAP_PASS'] ?? '';
$folder = $_ENV['IT_BILLING_IMAP_FOLDER'] ?? 'INBOX';

if ($host === '' || $user === '' || !function_exists('imap_open')) {
    echo "[" . date('Y-m-d H:i:s') . "] IMAP não configurado ou extensão imap ausente.\n";
    flock($lockFile, LOCK_UN);
    exit(0);
}

$mailbox = sprintf('{%s:%s/imap/ssl}%s', $host, $port, $folder);
$imap = @imap_open($mailbox, $user, $pass);
if (!$imap) {
    echo "[" . date('Y-m-d H:i:s') . "] Falha ao conectar IMAP: " . imap_last_error() . "\n";
    flock($lockFile, LOCK_UN);
    exit(1);
}

$pdo = Database::getConnection();
$tenantId = (string) $pdo->query('SELECT id FROM tenants WHERE active = 1 ORDER BY created_at ASC LIMIT 1')->fetchColumn();
$reconciler = new BillingReconciliationService();

$emails = imap_search($imap, 'UNSEEN') ?: [];
$processed = 0;

foreach (array_slice($emails, 0, 25) as $msgNo) {
    $header = imap_headerinfo($imap, $msgNo);
    $sender = isset($header->from[0]) ? ($header->from[0]->mailbox . '@' . $header->from[0]->host) : null;
    $subject = isset($header->subject) ? imap_utf8((string) $header->subject) : null;
    $structure = imap_fetchstructure($imap, $msgNo);

    if (isset($structure->parts) && is_array($structure->parts)) {
        foreach ($structure->parts as $partIdx => $part) {
            $filename = '';
            if (!empty($part->dparameters)) {
                foreach ($part->dparameters as $dp) {
                    if (strtolower($dp->attribute) === 'filename') $filename = $dp->value;
                }
            }
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            if (!in_array($ext, ['xml', 'pdf'], true)) continue;

            $body = imap_fetchbody($imap, $msgNo, (string) ($partIdx + 1));
            if ($part->encoding === 3) $body = base64_decode($body);
            elseif ($part->encoding === 4) $body = quoted_printable_decode($body);

            $tmp = tempnam(sys_get_temp_dir(), 'echad_imap_');
            if ($tmp !== false) {
                file_put_contents($tmp, $body);
                $reconciler->ingestFile($tenantId, $tmp, $filename, 'email_imap', $sender, $subject);
                $processed++;
            }
        }
    }
    imap_setflag_full($imap, (string) $msgNo, '\\Seen');
}

imap_close($imap);
flock($lockFile, LOCK_UN);
echo "[" . date('Y-m-d H:i:s') . "] cron_it_billing: {$processed} anexo(s) processado(s).\n";
