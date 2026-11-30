#!/usr/bin/env bash
#
# Deploy de BUZA a Hostinger desde WSL.
#
#   scripts/deploy.sh
#
# 1. Verifica que el repo local está en la rama de deploy, limpio y al día con origin.
# 2. Limpia las vistas compiladas, compila los assets (npm run build) y los sube
#    con rsync a public/build.
# 3. Por SSH: git pull, composer install, package:discover, respaldo de la BD,
#    migrate, caches.
# 4. Comprueba el health check (/up).
#
# Se detiene ante cualquier error (incluido un respaldo fallido). Variables sobrescribibles:
#   DEPLOY_ENV     nombre del entorno para el respaldo (default: prod)
#   DEPLOY_HOST    alias SSH (default: buza-hostinger)
#   DEPLOY_PATH    ruta del proyecto en el servidor, relativa al home (default: apps/buza-prod)
#   DEPLOY_BRANCH  rama a desplegar (default: main)
#   HEALTH_URL     URL del health check (default: https://gestion.buza.click/up)
#   BACKUP_KEEP    respaldos a conservar por entorno (default: 14)
#
# Respaldo: requiere ~/.my.cnf (permisos 600) en el servidor con las credenciales
# de MariaDB; ver docs/arquitectura.md §13.

set -euo pipefail

DEPLOY_ENV="${DEPLOY_ENV:-prod}"
DEPLOY_HOST="${DEPLOY_HOST:-buza-hostinger}"
DEPLOY_PATH="${DEPLOY_PATH:-apps/buza-prod}"
DEPLOY_BRANCH="${DEPLOY_BRANCH:-main}"
HEALTH_URL="${HEALTH_URL:-https://gestion.buza.click/up}"
BACKUP_KEEP="${BACKUP_KEEP:-14}"

[[ "$DEPLOY_ENV" =~ ^[a-z0-9-]+$ ]] || { echo "ERROR: DEPLOY_ENV inválido: $DEPLOY_ENV" >&2; exit 1; }
[[ "$BACKUP_KEEP" =~ ^[1-9][0-9]*$ ]] || { echo "ERROR: BACKUP_KEEP inválido: $BACKUP_KEEP" >&2; exit 1; }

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
# Tailwind escanea storage/framework/views: las vistas compiladas viejas inflan el CSS.
php artisan view:clear
npm run build

step "Subiendo public/build a $DEPLOY_HOST:$DEPLOY_PATH/public/build"
rsync -az public/build/ "$DEPLOY_HOST:$DEPLOY_PATH/public/build/"

step "Actualizando el servidor"
ssh "$DEPLOY_HOST" bash -s -- "$DEPLOY_PATH" "$DEPLOY_BRANCH" "$local_sha" "$DEPLOY_ENV" "$BACKUP_KEEP" <<'REMOTE'
set -euo pipefail
cd "$1"
deploy_env="$4"
backup_keep="$5"

git pull --ff-only origin "$2"
[[ "$(git rev-parse HEAD)" == "$3" ]] \
    || { echo "ERROR: el servidor quedó en $(git rev-parse HEAD), se esperaba $3" >&2; exit 1; }

composer install --no-dev --optimize-autoloader --no-scripts --no-interaction
php artisan package:discover --ansi

echo "==> Respaldo de la base de datos"
[[ -f "$HOME/.my.cnf" ]] \
    || { echo "ERROR: falta ~/.my.cnf con las credenciales de MariaDB" >&2; exit 1; }
[[ "$(stat -c '%a' "$HOME/.my.cnf")" == "600" ]] \
    || { echo "ERROR: ~/.my.cnf debe tener permisos 600" >&2; exit 1; }
db_name="$({ grep -E '^DB_DATABASE=' .env || true; } | tail -n 1 | cut -d= -f2- | tr -d "\"'")"
[[ -n "$db_name" ]] || { echo "ERROR: DB_DATABASE no está definido en .env" >&2; exit 1; }

mkdir -p "$HOME/backups"
chmod 700 "$HOME/backups"
backup_file="$HOME/backups/buza-${deploy_env}-$(date +%Y%m%d-%H%M%S).sql.gz"
[[ ! -e "$backup_file" ]] \
    || { echo "ERROR: ya existe $backup_file; reintenta en un momento" >&2; exit 1; }
# Se escribe a un archivo temporal propio: si algo falla solo se borra ese,
# nunca un respaldo existente.
partial_file="$(mktemp "$HOME/backups/.buza-${deploy_env}-XXXXXX.partial")"
trap 'rm -f "$partial_file"' EXIT
mysqldump --defaults-extra-file="$HOME/.my.cnf" --single-transaction --quick \
    --routines --triggers --no-tablespaces "$db_name" | gzip -9 > "$partial_file"
gzip -t "$partial_file"
[[ "$(gzip -dc "$partial_file" | head -c 1 | wc -c)" -eq 1 ]] \
    || { echo "ERROR: el respaldo quedó vacío" >&2; exit 1; }
chmod 600 "$partial_file"
mv -n "$partial_file" "$backup_file"
[[ -e "$backup_file" && ! -e "$partial_file" ]] \
    || { echo "ERROR: no se pudo guardar $backup_file" >&2; exit 1; }
trap - EXIT
echo "Respaldo: $backup_file ($(du -h "$backup_file" | cut -f1))"

# Conservar solo los últimos N respaldos de este entorno.
find "$HOME/backups" -maxdepth 1 -name "buza-${deploy_env}-*.sql.gz" -printf '%T@ %p\n' \
    | sort -rn | tail -n +"$((backup_keep + 1))" | cut -d' ' -f2- | xargs -r rm -f --

php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
REMOTE

step "Health check: $HEALTH_URL"
curl --fail --silent --show-error --max-time 20 "$HEALTH_URL" > /dev/null

step "Deploy completado ($local_sha)"
