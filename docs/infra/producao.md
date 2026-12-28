# Produção na HostGator (T6b)

URL: <https://nf.agenciavisia.com.br>. Mesma estrutura do staging ([`staging.md`](staging.md)), com banco, `.env`, bucket e chaves próprios.
Operação do dia a dia (deploy, rollback, backup, cron): [`docs/runbook.md`](../runbook.md).

## 1. O que o diagnóstico mostrou (28/12/2026)

Rodado com `scripts/infra/diagnostico-hostgator.sh` numa única conexão SSH:

| Item | Resultado |
| --- | --- |
| PHP 8.4 no CLI | `/opt/cpanel/ea-php84/root/usr/bin/php` (8.4.29), todas as extensões do A18 |
| PHP do subdomínio `nf` (MultiPHP) | **ea-php82**: trocar para **ea-php84** |
| Banco | **Percona Server 5.7.44**. O CI passou a testar no MySQL 5.7 |
| `mysqldump` no servidor | 5.7.44 (usado pelo backup) |
| Saída HTTPS para S3/STS | liberada (a da API do Resend o diagnóstico confere a partir de agora) |
| Espaço | 41 GB de 150 GB usados, sem limite de inodes |
| HTTPS de `nf` e `nf-staging` | certificado AutoSSL válido; hoje respondem 403 (pasta vazia) |
| Docroot de `nf` | `~/public_html/envio-nfs` (só `.well-known/`) |
| Cron da conta | vazio |
| Conta | compartilhada com outros sites da VISIA. Ver [staging.md, seção 11](staging.md#11-conta-cpanel-compartilhada-decisão-da-visia-opção-b) |

## 2. Estrutura no servidor

```
~/apps/envio-nfs-production/
├── releases/<data>-<sha>/
├── current -> releases/<última>
└── shared/
    ├── .env          ← chmod 600
    └── storage/
~/public_html/envio-nfs  -> ~/apps/envio-nfs-production/current/public   (docroot do nf)
```

**Por que fora do `public_html`:** a conta serve dezenas de sites. Se o código ficasse dentro do `public_html`, um erro de `.htaccess` ou de handler do PHP poderia servir o `.env` (banco, AWS, `APP_KEY`) ou os logs pela web. Fora dele, só a pasta `public/` do Laravel fica exposta.

O docroot de `nf` já existe (`~/public_html/envio-nfs`) e só tem `.well-known/`. A pasta vira um link simbólico para `current/public` (decisão do CTO na T6a), ou o docroot é trocado no cPanel. Depois do primeiro deploy, confira que `https://nf.agenciavisia.com.br/.env` e `/../.env` dão 404/403.

## 3. Preparação (uma vez)

**VISIA (cPanel e AWS):**

1. **MultiPHP Manager:** `nf.agenciavisia.com.br` em **PHP 8.4**.
2. **MySQL Databases:** banco `<cpanel>_envio_nfs_prd` e um usuário **só dele** com **ALL PRIVILEGES** nesse banco. O portal precisa de `DELETE` (sessões, fila), `DROP` e `ALTER` (migrações), além de `SELECT`, `INSERT`, `UPDATE`, `CREATE`, `INDEX`, `REFERENCES` e `CREATE TEMPORARY TABLES`.
3. **AWS (I3):** bucket `visia-envio-nfs-production` em `sa-east-1`, igual ao staging (`staging.md`, seção 9): Block Public Access, versionamento, SSE-S3, bucket policy `s3-bucket-policy-production.json`, **lifecycle `s3-lifecycle.json`** (backups 30 dias). Usuário IAM só com `iam-policy-production.json` (troque `<AWS_ACCOUNT_ID>`).
4. **Resend (no lugar do SES, decisão da VISIA em 28/12/2026):** domínio verificado e uma API key só da produção (`staging.md`, seção 10).
5. **Google OAuth (I2):** redirect `https://nf.agenciavisia.com.br/auth/google/callback`.

**Dev 2 (SSH, uma sessão):**

```bash
mkdir -p ~/apps/envio-nfs-production/{releases,shared}
# .env a partir do .env.example; valores do Paperclip Secrets
install -m 600 /dev/null ~/apps/envio-nfs-production/shared/.env
```

`.env` de produção: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://nf.agenciavisia.com.br`, `APP_KEY` do cofre (seção 4), `LOG_LEVEL=warning`, `SESSION_DOMAIN=nf.agenciavisia.com.br`, `SESSION_SECURE_COOKIE=true`, `FILESYSTEM_DISK=s3`, `AWS_BUCKET=visia-envio-nfs-production`, `MAIL_MAILER=resend`, `RESEND_API_KEY`, `BACKUP_ALERT_EMAIL=<e-mail técnico>`, banco, Google e AWS.

**GitHub (admin do repositório):**

1. **Settings > Environments > New environment `production`:**
   - **Required reviewers:** `mvocamargo` (decisão da VISIA, 28/12/2026). *Prevent self-review* fica **desligado**: com um aprovador só, ele não conseguiria aprovar a release que ele mesmo publicar. Já configurado pelo Dev 2 em 28/12/2026, junto com a regra de tag `v*`.
   - secrets: `DEPLOY_SSH_HOST`, `DEPLOY_SSH_PORT`, `DEPLOY_SSH_USER`, `DEPLOY_SSH_KEY`, `DEPLOY_SSH_KNOWN_HOSTS` (`ssh-keyscan -p PORTA HOST`, conferido com a impressão digital do cPanel);
   - variáveis: `APP_DIR=<HOME da conta>/apps/envio-nfs-production`, `PHP_BIN=/opt/cpanel/ea-php84/root/usr/bin/php`.
2. **Settings > Variables (repositório):** `PRODUCTION_DEPLOY_ENABLED=true`.

**Primeiro deploy:** publique a release `v0.1.0` (runbook, seção 1). Depois:

```bash
# só se o docroot não for trocado no cPanel: a pasta atual (só .well-known/) vira link para current/public
mv ~/public_html/envio-nfs ~/public_html/envio-nfs.orig
ln -s ~/apps/envio-nfs-production/current/public ~/public_html/envio-nfs
cd ~/apps/envio-nfs-production/current && /opt/cpanel/ea-php84/root/usr/bin/php artisan admin:create
```

Cron (**cPanel > Cron Jobs**): runbook, seção 6.

## 4. APP_KEY (A11)

A `APP_KEY` de produção é gerada uma vez e guardada no **Paperclip Secrets** (`envio-nfs/production/app-key`), além do `shared/.env`. A rotação usa `APP_PREVIOUS_KEYS` (runbook, seção 7).

## 5. Aceite

| Item | Como conferir |
| --- | --- |
| Produção em HTTPS | `curl -I https://nf.agenciavisia.com.br/up` → 200 com `Strict-Transport-Security` |
| Backup real no S3 | `php artisan backup:database` → objeto em `backups/production/AAAA/MM/` |
| Restauração testada | `php artisan backup:restore --latest --database=<cpanel>_envio_nfs_restore` num banco vazio (runbook, seção 5); resultado registrado na tarefa |
| Runbook | `docs/runbook.md`, revisado pelo CTO |
