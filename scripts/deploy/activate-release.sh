#!/usr/bin/env bash
# Ativa uma release já enviada por rsync para APP_DIR/releases/RELEASE.
# Roda no servidor (HostGator), chamado pelo workflow de deploy.
#
# Uso: activate-release.sh APP_DIR RELEASE [PHP_BIN]
#
# Estrutura esperada (A18), toda fora do public_html:
#   APP_DIR/releases/<release>/   código de cada deploy
#   APP_DIR/current -> releases/<release>   (o subdomínio aponta para current/public)
#   APP_DIR/shared/.env           segredos do ambiente (nunca no repositório)
#   APP_DIR/shared/storage/       storage persistente entre releases
set -euo pipefail

APP_DIR="${1:?informe APP_DIR}"
RELEASE="${2:?informe RELEASE}"
PHP_BIN="${3:-php}"
KEEP_RELEASES="${KEEP_RELEASES:-5}"

RELEASE_DIR="$APP_DIR/releases/$RELEASE"
SHARED_DIR="$APP_DIR/shared"

log() { printf '[deploy %s] %s\n' "$(date -u +%H:%M:%S)" "$*"; }

[ -d "$RELEASE_DIR" ] || { echo "release não encontrada: $RELEASE_DIR" >&2; exit 1; }
[ -f "$SHARED_DIR/.env" ] || { echo "falta $SHARED_DIR/.env (ver docs/infra/staging.md)" >&2; exit 1; }

log "release $RELEASE ($(cat "$RELEASE_DIR/REVISION" 2>/dev/null || echo 'sem REVISION'))"

# storage persistente
mkdir -p "$SHARED_DIR"/storage/{app/private,app/public,framework/cache/data,framework/sessions,framework/views,logs}
rm -rf "$RELEASE_DIR/storage"
ln -sfn "$SHARED_DIR/storage" "$RELEASE_DIR/storage"
ln -sfn "$SHARED_DIR/.env" "$RELEASE_DIR/.env"
mkdir -p "$RELEASE_DIR/bootstrap/cache"
chmod 600 "$SHARED_DIR/.env"

cd "$RELEASE_DIR"

# Migrações rodam antes da troca do link: precisam ser compatíveis com a
# release anterior (só adicionar; remover colunas num deploy seguinte).
log "migrate --force"
"$PHP_BIN" artisan migrate --force --no-interaction

log "optimize"
"$PHP_BIN" artisan optimize --no-interaction

# Troca atômica do link current.
log "current -> releases/$RELEASE"
ln -sfn "releases/$RELEASE" "$APP_DIR/current.next"
mv -Tf "$APP_DIR/current.next" "$APP_DIR/current"

# Workers do cron terminam sozinhos em até 50 s; o restart garante que
# nenhum continue com o código antigo.
"$PHP_BIN" artisan queue:restart --no-interaction

# Mantém as últimas KEEP_RELEASES releases (nunca apaga a atual).
cd "$APP_DIR/releases"
ls -1 | sort | head -n "-$KEEP_RELEASES" | while read -r old; do
    [ "$old" = "$RELEASE" ] && continue
    log "removendo release antiga $old"
    rm -rf -- "$old"
done

log "ok"
