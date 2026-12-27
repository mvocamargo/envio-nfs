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
#   PROBE_WEBROOT                 docroot do subdomínio do PROBE_URL (ex.:
#                                 ~/apps/envio-nfs-staging/current/public) para
#                                 ler os limites do PHP WEB (não o do CLI)
#
# O script só lê: não instala nada, não altera cron nem arquivos da conta.
# Exceções, ambas temporárias e apagadas no fim (trap): o PDF de teste num
# diretório temporário e, com PROBE_WEBROOT, um arquivo diag-<aleatório>.php no
# docroot que devolve SÓ os limites de upload e a SAPI (nada de phpinfo()).
set -uo pipefail

TMP="$(mktemp -d)"
WEB_PROBE=""
limpar() { rm -rf "$TMP"; if [ -n "$WEB_PROBE" ]; then rm -f "$WEB_PROBE"; fi; }
trap limpar EXIT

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
if command -v uapi >/dev/null; then
    item "PHP por domínio (MultiPHP Manager):"
    uapi --output=jsonpretty LangPHP php_get_vhost_versions 2>/dev/null | grep -E '"(vhost|version|php_fpm)"' | sed 's/^ */    /'
fi
item "limites do PHP WEB: seção 'PHP web' abaixo (precisa de PROBE_URL + PROBE_WEBROOT) ou MultiPHP INI Editor"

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
item "uid da conta (compare com processo_uid do PHP web; igual = todos os sites leem os arquivos do portal): $(id -u)"
for envf in "$HOME"/apps/envio-nfs-*/shared/.env; do
    [ -f "$envf" ] && item "permissão de $envf: $(stat -c '%a' "$envf") (esperado 600)"
done

secao "Cron"
item "crontab atual (comandos, sem horários): $(crontab -l 2>/dev/null | grep -v '^#' | grep -c .) linha(s)"
item "intervalo mínimo: conferir no cPanel > Cron Jobs se aceita '* * * * *' (se o mínimo for maior que 1 min, o e-mail passa para afterResponse, A18)"

if [ -n "${PROBE_URL:-}" ] && [ -n "${PROBE_WEBROOT:-}" ]; then
    secao "PHP web (limites efetivos no subdomínio)"
    if [ -d "$PROBE_WEBROOT" ] && [ -w "$PROBE_WEBROOT" ]; then
        NOME="diag-$(head -c 16 /dev/urandom | od -An -tx1 | tr -d ' \n').php"
        WEB_PROBE="$PROBE_WEBROOT/$NOME"
        cat > "$WEB_PROBE" <<'PHP'
<?php
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
echo 'sapi = ', PHP_SAPI, "\n", 'versao = ', PHP_VERSION, "\n";
echo 'user_ini.filename = ', ini_get('user_ini.filename'), "\n";
echo 'user_ini.cache_ttl = ', ini_get('user_ini.cache_ttl'), "\n";
echo 'processo_uid = ', function_exists('posix_geteuid') ? posix_geteuid() : 'sem posix', "\n";
echo 'open_basedir = ', ini_get('open_basedir') ?: '(vazio)', "\n";
foreach (['upload_max_filesize', 'post_max_size', 'max_execution_time', 'max_input_time', 'memory_limit', 'max_file_uploads'] as $k) {
    echo $k, ' = ', ini_get($k), "\n";
}
foreach (['intl', 'zip', 'bcmath', 'sodium', 'fileinfo', 'pdo_mysql'] as $e) {
    echo 'ext ', $e, ' = ', extension_loaded($e) ? 'sim' : 'NÃO', "\n";
}
PHP
        chmod 644 "$WEB_PROBE"
        if curl -fsS --max-time 20 "$PROBE_URL/$NOME" > "$TMP/web.txt" 2>&1; then
            sed 's/^/    /' "$TMP/web.txt"
            if [ -f "$PROBE_WEBROOT/.user.ini" ]; then
                DIFERENTES=0
                while IFS='=' read -r chave valor; do
                    chave="$(echo "$chave" | tr -d ' ')"; valor="$(echo "$valor" | tr -d ' ')"
                    web="$(grep -E "^$chave = " "$TMP/web.txt" | sed 's/^[^=]*= //')"
                    [ -z "$web" ] && continue
                    if [ "$web" = "$valor" ]; then
                        item ".user.ini $chave=$valor -> web $web (ok)"
                    else
                        item "**.user.ini $chave=$valor -> web $web (DIFERENTE)**"; DIFERENTES=$((DIFERENTES + 1))
                    fi
                done < <(grep -E '^[a-z_.]+ *=' "$PROBE_WEBROOT/.user.ini")
                if [ "$DIFERENTES" -eq 0 ]; then
                    item "conclusão: o PHP web lê o .user.ini"
                else
                    item "**conclusão: o PHP web NÃO aplica o .user.ini ($DIFERENTES valor(es)); aplicar no MultiPHP INI Editor do subdomínio**"
                fi
            fi
        else
            item "**não foi possível ler o PHP web em $PROBE_URL/$NOME**: $(head -c 200 "$TMP/web.txt")"
        fi
        rm -f "$WEB_PROBE"; WEB_PROBE=""
    else
        item "**PROBE_WEBROOT não existe ou não é gravável: $PROBE_WEBROOT**"
    fi
fi

if [ -n "${PROBE_URL:-}" ]; then
    secao "mod_security com PDF de 10 MB"
    { printf '%%PDF-1.4\n'; head -c $((10 * 1024 * 1024)) /dev/zero | tr '\0' 'A'; printf '\n%%%%EOF\n'; } > "$TMP/teste-10mb.pdf"
    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 120 -F "pdf=@$TMP/teste-10mb.pdf;type=application/pdf" "$PROBE_URL/up")"
    item "POST de 10 MB em $PROBE_URL/up -> HTTP $code (403/406/413 = bloqueado pelo mod_security/servidor antes do PHP)"
    item "atenção: 405/419 prova só que o mod_security deixou passar. Se o corpo passar do post_max_size, o PHP descarta o corpo e o Laravel responde 405 do mesmo jeito; o limite do PHP web está na seção 'PHP web'. O PDF de 10 MB de ponta a ponta é validado no staging."
fi

printf '\nfim do diagnóstico\n'
