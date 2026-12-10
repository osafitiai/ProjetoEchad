<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acesso permitido apenas via CLI.');
}

$key = bin2hex(random_bytes(32));
echo "VAULT_MASTER_KEY={$key}\n";
