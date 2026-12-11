$ErrorActionPreference = "Stop"

Write-Host "=== Projeto Echad: Build de Producao KingHost ===" -ForegroundColor Cyan

# 1. Limpa pasta /release
if (Test-Path "release") {
    Remove-Item -Recurse -Force "release"
}
New-Item -ItemType Directory -Path "release" | Out-Null

# 2. Build do Frontend com VITE_API_URL=/api
Write-Host "[1/3] Gerando build do Frontend..." -ForegroundColor Yellow
$env:VITE_API_URL = "/api"
Push-Location "frontend"
npm run build
Pop-Location
Copy-Item -Recurse -Force "frontend/dist/*" "release/"

# 3. Empacotamento do Backend PHP 8.4
Write-Host "[2/3] Empacotando Backend PHP 8.4..." -ForegroundColor Yellow
$apiDir = "release/api"
New-Item -ItemType Directory -Path $apiDir | Out-Null

if (Get-Command "composer" -ErrorAction SilentlyContinue) {
    Push-Location "backend"
    composer install --no-dev --optimize-autoloader --no-interaction
    Pop-Location
} else {
    Write-Host "Aviso: composer nao encontrado no PATH; pulando vendor/." -ForegroundColor DarkYellow
}

Copy-Item -Recurse -Force "backend/public" "$apiDir/public"
Copy-Item -Recurse -Force "backend/src" "$apiDir/src"
Copy-Item -Recurse -Force "backend/bin" "$apiDir/bin"
Copy-Item -Force "backend/.env.example" "$apiDir/.env.example"
if (Test-Path "backend/vendor") {
    Copy-Item -Recurse -Force "backend/vendor" "$apiDir/vendor"
}

$denyHtaccess = @"
<IfModule mod_authz_core.c>
    Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
    Order allow,deny
    Deny from all
</IfModule>
"@

$storageDirs = @(
    "$apiDir/storage",
    "$apiDir/storage/uploads",
    "$apiDir/storage/private",
    "$apiDir/storage/private/it_billing",
    "$apiDir/storage/private/it_tickets",
    "$apiDir/storage/logs",
    "$apiDir/storage/ratelimit"
)
foreach ($d in $storageDirs) {
    New-Item -ItemType Directory -Force -Path $d | Out-Null
    Set-Content -Path "$d/.htaccess" -Value $denyHtaccess -Encoding ASCII
}

# 4. Copia /database para _database_deploy (nao subir para www/)
Write-Host "[3/3] Copiando scripts SQL para _database_deploy..." -ForegroundColor Yellow
Copy-Item -Recurse -Force "database" "release/_database_deploy"

Write-Host "Build concluido em /release! Suba o conteudo (exceto _database_deploy) para www/ na KingHost." -ForegroundColor Green
