#!/usr/bin/env bash
set -euo pipefail

echo "=== Projeto Echad: Build de Producao KingHost ==="

rm -rf release
mkdir -p release

echo "[1/3] Gerando build do Frontend..."
(cd frontend && VITE_API_URL=/api npm run build)
cp -r frontend/dist/* release/

echo "[2/3] Empacotando Backend PHP 8.4..."
API_DIR="release/api"
mkdir -p "$API_DIR"

if command -v composer >/dev/null 2>&1; then
  (cd backend && composer install --no-dev --optimize-autoloader --no-interaction)
else
  echo "Aviso: composer nao encontrado; pulando vendor/."
fi

cp -r backend/public "$API_DIR/public"
cp -r backend/src "$API_DIR/src"
cp -r backend/bin "$API_DIR/bin"
cp backend/.env.example "$API_DIR/.env.example"
[ -d backend/vendor ] && cp -r backend/vendor "$API_DIR/vendor"

DENY_HTACCESS='<IfModule mod_authz_core.c>
    Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
    Order allow,deny
    Deny from all
</IfModule>'

for dir in \
  "$API_DIR/storage" \
  "$API_DIR/storage/uploads" \
  "$API_DIR/storage/private" \
  "$API_DIR/storage/private/it_billing" \
  "$API_DIR/storage/private/it_tickets" \
  "$API_DIR/storage/logs" \
  "$API_DIR/storage/ratelimit"; do
  mkdir -p "$dir"
  printf '%s\n' "$DENY_HTACCESS" > "$dir/.htaccess"
done

echo "[3/3] Copiando scripts SQL para _database_deploy..."
cp -r database release/_database_deploy

echo "Build concluido em /release! Suba o conteudo (exceto _database_deploy) para www/ na KingHost."
