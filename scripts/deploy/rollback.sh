#!/usr/bin/env bash
# Volta o link current para uma release anterior. Roda no servidor.
#
# Uso: rollback.sh APP_DIR [RELEASE] [PHP_BIN]
#   sem RELEASE: volta para a release imediatamente anterior à atual.
#
# Não desfaz migrações: as migrações são compatíveis com a release anterior
# (ver docs/infra/staging.md). Se precisar desfazer uma, rode
# `php artisan migrate:rollback --step=1` na release nova ANTES do rollback.
set -euo pipefail

APP_DIR="${1:?informe APP_DIR}"
TARGET="${2:-}"
PHP_BIN="${3:-php}"

cd "$APP_DIR/releases"
CURRENT="$(basename "$(readlink "$APP_DIR/current")")"

if [ -z "$TARGET" ]; then
    TARGET="$(ls -1 | sort | grep -B1 -x -F -- "$CURRENT" | head -n 1)"
    if [ -z "$TARGET" ] || [ "$TARGET" = "$CURRENT" ]; then
        echo "não há release anterior a $CURRENT" >&2
        exit 1
    fi
fi

[ -d "$APP_DIR/releases/$TARGET" ] || { echo "release não encontrada: $TARGET" >&2; exit 1; }

echo "rollback: $CURRENT -> $TARGET"
cd "$APP_DIR/releases/$TARGET"
"$PHP_BIN" artisan optimize --no-interaction
ln -sfn "releases/$TARGET" "$APP_DIR/current.next"
mv -Tf "$APP_DIR/current.next" "$APP_DIR/current"
"$PHP_BIN" artisan queue:restart --no-interaction
echo "ok: current -> releases/$TARGET"
