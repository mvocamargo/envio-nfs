# Staging na HostGator (T6a)

URL: <https://nf-staging.agenciavisia.com.br> · hospedagem compartilhada HostGator (H1) · estrutura do A18.

O staging é atualizado sozinho a cada merge na branch `staging` com o CI verde (`.github/workflows/deploy-staging.yml`). A `staging` é a base de todos os PRs; o `main` é só a produção e recebe só a promoção `staging -> main` (fluxo em `docs/runbook.md`, seção 0). A produção só aceita código que já teve deploy de staging com sucesso.

## 1. Acessos necessários (VISIA)

| Código | O quê | Usado para |
| --- | --- | --- |
| I6 | SSH por chave na HostGator, subdomínio `nf-staging`, banco MySQL de staging, PHP 8.4 | diagnóstico, deploy, cron |
| I5 | DNS de `agenciavisia.com.br` | subdomínio, DKIM/SPF/DMARC do Resend |
| I3 | conta AWS e bucket `visia-envio-nfs-staging-bucket` | PDFs e backups |
| I4 | ~~SES~~ **Resend** (decisão da VISIA, 28/12/2026): domínio verificado e API key | e-mails |
| I2 | OAuth Interno no Google Cloud, redirect `https://nf-staging.agenciavisia.com.br/auth/google/callback` | login da equipe |

Os valores chegam pelo Paperclip Secrets. Nada disso entra no repositório.

## 2. Diagnóstico da conta

```bash
ssh usuario@host 'bash -s' < scripts/infra/diagnostico-hostgator.sh
# com o banco, os limites do PHP web e o teste de mod_security (depois do primeiro deploy):
ssh usuario@host 'DB_USER=... DB_PASS=... DB_NAME=... PROBE_URL=https://nf-staging.agenciavisia.com.br PROBE_WEBROOT=~/apps/envio-nfs-staging/current/public bash -s' < scripts/infra/diagnostico-hostgator.sh
```

O script só lê a conta. Ele mostra o PHP 8.4 e as extensões do A18, os limites de upload do CLI, `proc_open`, `mysqldump`, a versão do banco, a saída HTTPS para S3 e para a API do Resend, a quota de espaço e inodes, o PHP de cada domínio (MultiPHP Manager) e se há outros sites (ex.: WordPress) na conta.

- **Limites do PHP web** (`PROBE_URL` + `PROBE_WEBROOT`): o script cria no docroot um `diag-<32 hex aleatórios>.php` que devolve **só** a SAPI, a versão, os limites de upload e as extensões (nada de `phpinfo()`), lê pela URL e apaga o arquivo na hora (e no `trap` de saída). Depois compara cada valor com o `public/.user.ini`: se tudo bater, o PHP web (FPM/CGI) lê o `.user.ini`; se algum valor for **DIFERENTE**, aplique os valores no **MultiPHP INI Editor** do subdomínio.
- **mod_security** (`PROBE_URL`): envia um PDF de 10 MB para `/up`. **403/406/413** significa bloqueio antes do PHP. **405/419 prova só que o mod_security deixou passar**: se o corpo passar do `post_max_size`, o PHP descarta o corpo e o Laravel responde 405 do mesmo jeito. Por isso o limite do PHP vem do item anterior, e o PDF de 10 MB de ponta a ponta é validado no staging (aceite).

O intervalo mínimo do cron é conferido no cPanel (Cron Jobs).

## 3. Estrutura no servidor (A18)

Tudo fica fora do `public_html`:

```
~/apps/envio-nfs-staging/            ← APP_DIR
├── releases/20270110123000-abc1234/ ← uma pasta por deploy (ficam as 5 últimas)
├── current -> releases/<última>     ← o subdomínio aponta para current/public
└── shared/
    ├── .env                         ← chmod 600, valores do Paperclip Secrets
    └── storage/                     ← logs, cache, sessões (persistem entre deploys)
```

Preparação, uma vez só:

1. **cPanel > Domains:** criar `nf-staging.agenciavisia.com.br` com a raiz do documento `apps/envio-nfs-staging/current/public`. Ativar **Force HTTPS Redirect**.
2. **cPanel > SSL/TLS Status:** rodar o AutoSSL para o subdomínio.
3. **cPanel > MultiPHP Manager:** PHP 8.4 no subdomínio.
4. **cPanel > MySQL Databases:** banco e usuário de staging, com todos os privilégios só nesse banco.
5. Por SSH: `mkdir -p ~/apps/envio-nfs-staging/shared` e criar `shared/.env` a partir do `.env.example` com:
   `APP_ENV=staging`, `APP_DEBUG=false`, `APP_URL=https://nf-staging.agenciavisia.com.br`, `APP_KEY` gerado (`php artisan key:generate --show`), `LOG_LEVEL=info`, `SESSION_DOMAIN=nf-staging.agenciavisia.com.br`, `SESSION_SECURE_COOKIE=true`, `FILESYSTEM_DISK=s3`, `MAIL_MAILER=resend`, além do banco, Google, AWS e `RESEND_API_KEY`.
6. **Chave de deploy:** a privada vai só para o secret `DEPLOY_SSH_KEY` do ambiente no GitHub; a pública fica autorizada em **cPanel > SSH Access**. Como revogar: `docs/runbook.md`, seção 8.
7. **GitHub > Settings > Environments > `staging`** (mesmos nomes no ambiente `production`, ver `producao.md`):
   - secrets: `DEPLOY_SSH_HOST`, `DEPLOY_SSH_PORT`, `DEPLOY_SSH_USER`, `DEPLOY_SSH_KEY`, `DEPLOY_SSH_KNOWN_HOSTS` (saída de `ssh-keyscan -p PORTA HOST`, conferida com a impressão digital do cPanel);
   - variáveis: `APP_DIR` (caminho absoluto do APP_DIR) e `PHP_BIN` (`/opt/cpanel/ea-php84/root/usr/bin/php`, conforme o diagnóstico).
8. **GitHub > Settings > Variables (repositório):** `STAGING_DEPLOY_ENABLED=true`. Antes disso o job de deploy é pulado.

## 4. Deploy automático

A cada merge em `staging`, quando o CI termina verde, o workflow **Deploy staging** (o nome do run traz o SHA publicado, usado pela trava da produção) chama o deploy reutilizável (`deploy.yml`, o mesmo da produção). Todo o SSH passa por **uma única conexão** multiplexada (`ControlMaster`), por causa do firewall da HostGator. O deploy:

1. faz checkout do SHA que passou no CI;
2. roda `composer install --no-dev --optimize-autoloader` e `npm ci && npm run build`;
3. envia por rsync para `releases/<data>-<sha>` (arquivos iguais aos da release atual viram hard links, o que economiza inodes);
4. roda no servidor `scripts/deploy/activate-release.sh`, que liga `.env` e `storage` do `shared/`, roda `migrate --force` e `optimize`, troca o link `current` de forma atômica, roda `queue:restart` e apaga as releases antigas;
5. confere `GET /up`. Se falhar, o job fica vermelho.

Para publicar à mão: **Actions > Deploy staging > Run workflow**.

**Regra para migrações:** elas rodam antes da troca do link. Por isso precisam ser compatíveis com a release anterior: primeiro adicionar e, num deploy seguinte, remover.

## 5. Rollback

**Automático.** O workflow guarda a release ativa antes de ativar a nova. Se qualquer passo falhar **depois da troca do link** (ex.: `/up` sem 200), o passo `Rollback automático` roda `scripts/deploy/rollback.sh` com a release anterior, confere o `/up` e o job termina em falha (com um aviso no resumo do Actions). Se a falha foi antes da troca (rsync, `migrate`, `optimize`), o `current` continua na release anterior e o rollback não roda. No primeiro deploy não há release anterior, então não há rollback.

**O rollback, automático ou manual, não desfaz migrações.** Por isso vale a regra da seção 4: migrações compatíveis com a release anterior. Se a migração da release ruim precisar sair, rode-a manualmente (abaixo).

**Manual:**

```bash
ssh staging
bash ~/apps/envio-nfs-staging/current/scripts/deploy/rollback.sh ~/apps/envio-nfs-staging "" /opt/cpanel/ea-php84/root/usr/bin/php
# ou para uma release específica:
bash ~/apps/envio-nfs-staging/current/scripts/deploy/rollback.sh ~/apps/envio-nfs-staging 20270110123000-abc1234 /opt/cpanel/ea-php84/root/usr/bin/php
```

O rollback troca o link `current` para a release anterior, refaz o `optimize` e roda `queue:restart`. **Ele não desfaz migrações.** Se a release ruim criou uma migração que precisa sair, rode antes, ainda na release ruim: `php artisan migrate:rollback --step=1 --force`.

Para evitar que o próximo merge publique de novo a versão com problema, corrija com um PR para `staging` ou desligue `STAGING_DEPLOY_ENABLED` enquanto isso.

## 6. Cron e fila

**cPanel > Cron Jobs**, uma linha só:

```
* * * * * cd ~/apps/envio-nfs-staging/current && /opt/cpanel/ea-php84/root/usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

O `routes/console.php` agenda `queue:work --stop-when-empty --max-time=50 --tries=3` a cada minuto com `withoutOverlapping()`. Assim a fila (driver `database`) é esvaziada sem worker permanente. Se o diagnóstico mostrar que o cron não aceita 1 minuto, o envio de e-mail passa para `afterResponse` (A18), num PR à parte revisado pelo CTO.

## 7. Limites de upload

`public/.user.ini` (vai junto com cada release): `upload_max_filesize=12M`, `post_max_size=64M`, `max_execution_time=120`, `memory_limit=256M`. Um envio tem até 5 PDFs de 10 MB. Se o PHP web ignorar o `.user.ini` (o diagnóstico com `PROBE_WEBROOT` mostra valores **DIFERENTE**), aplique os mesmos valores no **MultiPHP INI Editor** do subdomínio. Não publique `phpinfo()`.

## 8. HTTPS e HSTS

- AutoSSL do cPanel e Force HTTPS Redirect no subdomínio.
- O middleware `App\Http\Middleware\StrictTransportSecurity` envia `Strict-Transport-Security: max-age=31536000` nas respostas HTTPS de `staging` e `production`. O cabeçalho vai sem `includeSubDomains` para não afetar outros sites de `agenciavisia.com.br`.

## 9. S3 (bucket de staging)

Bucket `visia-envio-nfs-staging-bucket` em `sa-east-1`:

- **Block Public Access:** as quatro opções ligadas. Os objetos só são acessíveis por URL assinada.
- **Versionamento:** ligado.
- **Criptografia padrão:** SSE-S3 (AES-256).
- **Bucket policy:** `docs/infra/s3-bucket-policy-staging.json`. Ela nega acesso sem TLS e nega apagar `backups/` para qualquer um que não seja a conta raiz.
- **Lifecycle:** `docs/infra/s3-lifecycle.json` (o mesmo na produção): `backups/` expira em 30 dias, `livewire-tmp/` em 1 dia e versões antigas (noncurrent) de `invoices/` em 30 dias (regra `versoes-antigas-30-dias`).
  - Por que importa: quando um envio falha depois do upload, a compensação (A5) apaga o PDF com `DeleteObject`. Com o versionamento ligado, isso só cria um *delete marker*. A versão antiga fica no bucket até a regra de 30 dias apagá-la. O usuário do portal **não** tem `s3:DeleteObjectVersion` (decisão do CTO).
  - Regra esperada (filtro `invoices/` ou bucket inteiro): `NoncurrentVersionExpiration: { NoncurrentDays: 30 }`, e uma regra com `Expiration: { ExpiredObjectDeleteMarker: true }` para limpar os *delete markers* que ficarem sozinhos.
  - Como conferir: `aws s3api get-bucket-lifecycle-configuration --bucket visia-envio-nfs-staging-bucket`. A saída precisa ter uma regra `Enabled` cujo `Filter.Prefix` seja `invoices/` ou vazio, com `NoncurrentDays` igual a 30.
- **Usuário IAM do portal:** só com a política `docs/infra/iam-policy-staging.json` (troque `<AWS_ACCOUNT_ID>`). Ela permite:
  - ler, gravar e apagar apenas em `invoices/` (os PDFs da T3, em `invoices/{ano}/{mes}/{uuid}/{arquivo-uuid}.pdf`) e `livewire-tmp/`;
  - ler uma versão específica (`s3:GetObjectVersion`) só em `invoices/`. O download (A8) assina a URL com `VersionId`, e sem essa permissão o S3 devolve 403;
  - não permite `s3:DeleteObjectVersion`: o portal não apaga versões, quem faz isso é o lifecycle;
  - gravar e ler em `backups/`, sem apagar.

Teste do aceite: envie um objeto e confira que `curl -I https://visia-envio-nfs-staging-bucket.s3.sa-east-1.amazonaws.com/invoices/<ano>/<mes>/<uuid>/<arquivo>.pdf` devolve **403**, e que a URL assinada do download do fornecedor (com `versionId`) devolve **200**.

Depois de trocar a política, teste com as chaves do portal (não com um admin):

```bash
# precisa baixar o arquivo (GetObjectVersion liberado em invoices/)
aws s3api get-object --bucket visia-envio-nfs-staging-bucket --key invoices/<...>.pdf --version-id <VersionId> /tmp/x.pdf
# precisa dar AccessDenied (sem DeleteObjectVersion)
aws s3api delete-object --bucket visia-envio-nfs-staging-bucket --key invoices/<...>.pdf --version-id <VersionId>
```

## 10. E-mail (Resend)

Decisão da VISIA (28/12/2026): o e-mail sai pelo **Resend**, não pelo SES. A chave AWS do portal não envia e-mail.

- **Conta Resend** da VISIA. Em **Domains**, adicione `agenciavisia.com.br` e publique no DNS os registros que o Resend mostrar: DKIM (`resend._domainkey`, TXT) e, no subdomínio de envio (`send`), MX e TXT de SPF. Esses registros não mexem no SPF nem no MX do domínio raiz.
- **DMARC:** `_dmarc.agenciavisia.com.br TXT "v=DMARC1; p=none; rua=mailto:<caixa da VISIA>"` se ainda não existir. Depois de validar, subir para `quarantine`.
- **API key** com permissão **Sending access**, restrita ao domínio `agenciavisia.com.br`. Uma chave por ambiente (staging e produção), guardada no Paperclip Secrets.
- No `.env`: `MAIL_MAILER=resend`, `RESEND_API_KEY=<chave do ambiente>`, `MAIL_FROM_ADDRESS=nao-responda@agenciavisia.com.br`.
- Teste: `$PHP artisan tinker --execute="Mail::raw('teste', fn (\$m) => \$m->to('<e-mail técnico>')->subject('teste Resend'));"` e confira a entrega em **Resend > Emails**.

## 11. Conta cPanel compartilhada (decisão da VISIA: opção b)

A VISIA escolheu manter o portal **na mesma conta cPanel** do site da empresa e dos sites de teste (27/12/2026). O CTO recomendou a opção (a), uma conta separada, e aceita a (b) só com prazo curto e com os sites de teste fora da conta. Risco que sobra: todos os sites rodam com o mesmo usuário do sistema, então um site invadido consegue ler o `shared/.env` do portal.

Mitigações obrigatórias nesta conta:

1. **Sites de teste fora da conta** (ou desligados) antes de o portal receber dados reais. Responsável: VISIA.
2. Código, `.env` e `storage/` fora do `public_html` (seção 3); `shared/.env` com `chmod 600` (o diagnóstico confere).
3. **`open_basedir` nos outros sites** (MultiPHP INI Editor de cada domínio, limitado ao próprio docroot e `/tmp`). Assim o PHP desses sites não lê `~/apps/`. O diagnóstico mostra o `open_basedir` e o uid do PHP web.
4. Usuário MySQL exclusivo do portal, com privilégios só no banco dele.
5. Chaves AWS do portal com a política mínima (seção 9) e rotação depois de qualquer incidente em outro site da conta. O segredo do OAuth Google e a API key do Resend também são rotacionados nesse caso.
6. WordPress e plugins dos outros sites atualizados; PHP 8.4 só no subdomínio do portal.
