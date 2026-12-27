#!/usr/bin/env bash
# Diagnóstico da conta HostGator para a T6a. Roda no servidor, por SSH:
#
#   ssh usuario@host 'bash -s' < scripts/infra/diagnostico-hostgator.sh
#
# Opcional, por variável de ambiente (nada é impresso além da versão):
#   DB_NAME / DB_USER / DB_PASS   banco MySQL para o SELECT VERSION()
#                                 (ou um ~/.my.cnf com [client])
#   PROBE_URL                     URL HTTPS já servida pelo Laravel (ex.:
#                                 https://nf-staging.agenciavisia.com.br) para
#                                 testar o mod_security com um PDF de 10 MB
#
# O script só lê: não instala nada, não altera cron nem arquivos da conta
# (o PDF de teste vai para um diretório temporário e é apagado no fim).
set -uo pipefail

EXTENSOES=(bcmath ctype curl dom fileinfo intl mbstring openssl pdo_mysql sodium tokenizer xml zip)
INIS=(upload_max_filesize post_max_size max_execution_time max_input_time memory_limit max_file_uploads disable_functions)

secao() { printf '\n## %s\n' "$*"; }
item() { printf -- '- %s\n' "$*"; }

# PHP 8.4 do cPanel (EasyApache) ou o do PATH.
PHP84=""
for c in /opt/cpanel/ea-php84/root/usr/bin/php /usr/local/bin/ea-php84 "$(command -v php 2>/dev/null)"; do
    if [ -n "$c" ] && [ -x "$c" ] && "$c" -r 'exit(PHP_VERSION_ID >= 80400 && PHP_VERSION_ID < 80500 ? 0 : 1);' 2>/dev/null; then
        PHP84="$c"; break
    fi
done

secao "Conta"
item "usuário: $(whoami) · home: $HOME · host: $(hostname)"
item "sistema: $(uname -srm)"

secao "PHP"
for p in /opt/cpanel/ea-php*/root/usr/bin/php; do
    [ -x "$p" ] && item "disponível: $p ($("$p" -r 'echo PHP_VERSION;' 2>/dev/null))"
done
item "php do PATH: $(command -v php || echo 'nenhum') ($(php -r 'echo PHP_VERSION;' 2>/dev/null || echo '-'))"
if [ -z "$PHP84" ]; then
    item "**PHP 8.4 no CLI: NÃO encontrado**"
else
    item "PHP 8.4 no CLI: $PHP84"
    FALTAM=()
    for e in "${EXTENSOES[@]}"; do
        "$PHP84" -r "exit(extension_loaded('$e') ? 0 : 1);" || FALTAM+=("$e")
    done
    if [ ${#FALTAM[@]} -eq 0 ]; then item "extensões (A18): todas presentes"; else item "**extensões faltando: ${FALTAM[*]}**"; fi
    for i in "${INIS[@]}"; do
        item "CLI $i = $("$PHP84" -r "echo ini_get('$i') === '' ? '(vazio)' : ini_get('$i');")"
    done
    item "proc_open no CLI: $("$PHP84" -r 'echo function_exists("proc_open") ? "sim" : "NÃO";')"
    item "exec no CLI: $("$PHP84" -r 'echo function_exists("exec") ? "sim" : "NÃO";')"
fi
item "web: os limites do PHP web aparecem no MultiPHP INI Editor; confira também com o PROBE_URL abaixo"

secao "Banco"
item "mysql: $(command -v mysql >/dev/null && mysql --version || echo 'NÃO encontrado')"
item "mysqldump: $(command -v mysqldump >/dev/null && mysqldump --version || echo 'NÃO encontrado')"
if [ -n "${DB_USER:-}" ]; then
    item "SELECT VERSION(): $(MYSQL_PWD="${DB_PASS:-}" mysql -N -B -u "$DB_USER" "${DB_NAME:-}" -e 'SELECT VERSION()' 2>&1)"
elif [ -f "$HOME/.my.cnf" ]; then
    item "SELECT VERSION(): $(mysql -N -B -e 'SELECT VERSION()' 2>&1)"
else
    item "SELECT VERSION(): (sem credenciais; defina DB_USER/DB_PASS ou ~/.my.cnf)"
fi

secao "Saída HTTPS para a AWS"
for url in https://s3.sa-east-1.amazonaws.com https://email.sa-east-1.amazonaws.com https://sts.amazonaws.com; do
    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "$url" 2>&1)"
    item "$url -> HTTP $code (qualquer código HTTP = saída liberada; 000 = bloqueada)"
done

secao "Espaço e inodes"
if command -v uapi >/dev/null; then
    uapi --output=jsonpretty Quota get_quota_info 2>/dev/null | grep -E '"(megabytes_used|megabyte_limit|inodes_used|inode_limit)"' | sed 's/^ */- /'
fi
command -v quota >/dev/null && quota -s 2>/dev/null | sed 's/^/    /'
item "df: $(df -h "$HOME" | awk 'NR==2 {print $3 " usados de " $2 " (" $5 ")"}')"
item "arquivos no home: $(find "$HOME" -xdev 2>/dev/null | wc -l)"

secao "Conta compartilhada com outros sites?"
if command -v uapi >/dev/null; then
    uapi --output=jsonpretty DomainInfo list_domains 2>/dev/null | grep -E '^\s+"[a-z0-9.-]+\.[a-z]+",?$|"main_domain"' | sed 's/^ */- /'
fi
for d in "$HOME"/public_html "$HOME"/public_html/*/; do
    [ -f "$d/wp-config.php" ] && item "**WordPress em $d**"
done
item "conteúdo de ~/public_html: $(ls -1 "$HOME/public_html" 2>/dev/null | head -n 20 | tr '\n' ' ')"

secao "Cron"
item "crontab atual (comandos, sem horários): $(crontab -l 2>/dev/null | grep -v '^#' | grep -c .) linha(s)"
item "intervalo mínimo: conferir no cPanel > Cron Jobs se aceita '* * * * *' (se o mínimo for maior que 1 min, o e-mail passa para afterResponse, A18)"

if [ -n "${PROBE_URL:-}" ]; then
    secao "mod_security com PDF de 10 MB"
    TMP="$(mktemp -d)"
    { printf '%%PDF-1.4\n'; head -c $((10 * 1024 * 1024)) /dev/zero | tr '\0' 'A'; printf '\n%%%%EOF\n'; } > "$TMP/teste-10mb.pdf"
    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 120 -F "pdf=@$TMP/teste-10mb.pdf;type=application/pdf" "$PROBE_URL/up")"
    rm -rf "$TMP"
    item "POST de 10 MB em $PROBE_URL/up -> HTTP $code (405 ou 419 = chegou ao Laravel; 403/406/413 = bloqueado antes)"
fi

printf '\nfim do diagnóstico\n'
