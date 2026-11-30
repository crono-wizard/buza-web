#!/usr/bin/env bash
#
# Deploy de BUZA a Hostinger desde WSL.
#
#   scripts/deploy.sh
#
# 1. Verifica que el repo local está en la rama de deploy, limpio y al día con origin.
# 2. Compila los assets (npm run build) y los sube con rsync a public/build.
# 3. Por SSH: git pull, composer install, package:discover, migrate, caches.
# 4. Comprueba el health check (/up).
#
# Se detiene ante cualquier error. Variables sobrescribibles:
#   DEPLOY_HOST   alias SSH (default: buza-hostinger)
#   DEPLOY_PATH   ruta del proyecto en el servidor, relativa al home (default: apps/buza-prod)
#   DEPLOY_BRANCH rama a desplegar (default: main)
#   HEALTH_URL    URL del health check (default: https://gestion.buza.click/up)

set -euo pipefail

DEPLOY_HOST="${DEPLOY_HOST:-buza-hostinger}"
DEPLOY_PATH="${DEPLOY_PATH:-apps/buza-prod}"
DEPLOY_BRANCH="${DEPLOY_BRANCH:-main}"
HEALTH_URL="${HEALTH_URL:-https://gestion.buza.click/up}"

step() { printf '\n==> %s\n' "$*"; }
fail() { printf '\nERROR: %s\n' "$*" >&2; exit 1; }

cd "$(dirname "$0")/.."

step "Verificando repositorio local"
current_branch="$(git rev-parse --abbrev-ref HEAD)"
[[ "$current_branch" == "$DEPLOY_BRANCH" ]] \
    || fail "estás en '$current_branch'; el deploy se hace desde '$DEPLOY_BRANCH'."
git diff --quiet && git diff --cached --quiet \
    || fail "hay cambios sin commit; los assets no corresponderían al código desplegado."
git fetch --quiet origin "$DEPLOY_BRANCH"
local_sha="$(git rev-parse HEAD)"
[[ "$local_sha" == "$(git rev-parse "origin/$DEPLOY_BRANCH")" ]] \
    || fail "HEAD local no coincide con origin/$DEPLOY_BRANCH (haz push o pull primero)."

step "Compilando assets"
npm run build

step "Subiendo public/build a $DEPLOY_HOST:$DEPLOY_PATH/public/build"
rsync -az public/build/ "$DEPLOY_HOST:$DEPLOY_PATH/public/build/"

step "Actualizando el servidor"
ssh "$DEPLOY_HOST" bash -s -- "$DEPLOY_PATH" "$DEPLOY_BRANCH" "$local_sha" <<'REMOTE'
set -euo pipefail
cd "$1"

git pull --ff-only origin "$2"
[[ "$(git rev-parse HEAD)" == "$3" ]] \
    || { echo "ERROR: el servidor quedó en $(git rev-parse HEAD), se esperaba $3" >&2; exit 1; }

composer install --no-dev --optimize-autoloader --no-scripts --no-interaction
php artisan package:discover --ansi
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
REMOTE

step "Health check: $HEALTH_URL"
curl --fail --silent --show-error --max-time 20 "$HEALTH_URL" > /dev/null

step "Deploy completado ($local_sha)"
