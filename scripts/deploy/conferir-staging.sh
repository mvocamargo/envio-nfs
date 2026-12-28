#!/usr/bin/env bash
#
# Trava da produção (VIS-24): só segue se o MESMO código (árvore de arquivos)
# do commit informado já teve um deploy de staging com sucesso (/up 200).
#
# Compara a árvore, não o commit: o merge da promoção staging -> main cria um
# commit novo no main com o mesmo código que foi publicado no staging.
#
# Uso: scripts/deploy/conferir-staging.sh <sha>
# Precisa de: git (checkout com o histórico), gh autenticado (GH_TOKEN com
# actions:read) e GITHUB_REPOSITORY. Sai com 0 e imprime o run do staging que
# confere; sai com 1 e uma mensagem ::error:: quando não há.
#
# De onde vem o SHA publicado: deploy-staging.yml grava o SHA no nome do run
# ("Deploy staging · <sha>"). Um run só conta se o passo "Verificar /up" do
# deploy terminou com sucesso (run com o deploy pulado não conta).

set -euo pipefail

SHA="${1:?informe o SHA}"
LIMITE="${CONFERIR_STAGING_LIMITE:-100}"
REPO="${GITHUB_REPOSITORY:?GITHUB_REPOSITORY não definido}"

arvore() {
    git rev-parse --verify -q "$1^{tree}" 2>/dev/null \
        || gh api "repos/$REPO/git/commits/$1" --jq '.tree.sha' 2>/dev/null \
        || true
}

ALVO="$(arvore "$SHA")"
if [ -z "$ALVO" ]; then
    echo "::error::Não achei o commit $SHA para comparar com o staging."
    exit 1
fi

# "<id> <sha publicado>" dos deploys de staging com sucesso, do mais novo ao mais antigo
RUNS="$(gh run list --repo "$REPO" --workflow deploy-staging.yml --status success --limit "$LIMITE" \
    --json databaseId,displayTitle \
    --jq '.[] | "\(.databaseId) \(.displayTitle | split(" · ") | last)"')"

while read -r ID PUBLICADO; do
    [ -n "${ID:-}" ] || continue
    [[ "$PUBLICADO" =~ ^[0-9a-f]{40}$ ]] || continue
    [ "$(arvore "$PUBLICADO")" = "$ALVO" ] || continue

    UP="$(gh api "repos/$REPO/actions/runs/$ID/jobs" \
        --jq '[.jobs[] | select(.conclusion == "success") | .steps[] | select(.name == "Verificar /up" and .conclusion == "success")] | length')"
    if [ "${UP:-0}" -ge 1 ]; then
        echo "staging ok: o código de $SHA (árvore $ALVO) foi publicado no staging pelo run $ID (commit $PUBLICADO)"
        exit 0
    fi
done <<< "$RUNS"

echo "::error::O código de $SHA (árvore $ALVO) nunca teve um deploy de staging com sucesso. Publique no staging (merge em staging), teste, promova staging -> main e só então crie a tag. Ver docs/runbook.md, seção 1."
exit 1
