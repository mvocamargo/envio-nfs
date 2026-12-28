# Runbook · Portal de Faturamento (envio-nfs)

Produção: <https://nf.agenciavisia.com.br> · Staging: <https://nf-staging.agenciavisia.com.br>
Hospedagem: HostGator compartilhada, conta cPanel da VISIA (SSH na porta da conta).
Preparação dos ambientes: [`docs/infra/producao.md`](infra/producao.md) e [`docs/infra/staging.md`](infra/staging.md).

Convenções usadas abaixo (ajuste para o ambiente):

```bash
APP=~/apps/envio-nfs-production          # staging: ~/apps/envio-nfs-staging
PHP=/opt/cpanel/ea-php84/root/usr/bin/php
cd $APP/current
```

> **Firewall da HostGator:** várias conexões SSH seguidas bloqueiam o IP. Abra **uma** sessão e faça tudo nela.
> Se o IP for bloqueado, a liberação é feita pela VISIA no cPanel ou no suporte da HostGator.

## 0. Fluxo de branches (staging obrigatório)

```
tarefa/hotfix ──PR──▶ staging ──(CI verde, deploy automático)──▶ nf-staging   ← teste
                         │
                         └──PR de promoção──▶ main ──(release vX.Y.Z + aprovação)──▶ nf (produção)
```

- **`staging`** é a branch padrão e a base de **todos** os PRs. Cada merge nela, com o CI verde, publica o staging.
- **`main`** é só a produção. Só recebe o PR de promoção `staging -> main`. O check **Origem do PR para main** reprova qualquer outra origem, e a proteção do GitHub não deixa mesclar sem ele.
- Push direto em `staging` e em `main` é recusado (proteção de branch, vale para admins também).
- A produção confere o staging: o workflow **Deploy produção** só segue se o **mesmo código** (árvore de arquivos) da tag teve um deploy de staging com sucesso (`/up` 200). Senão para antes da aprovação.

**Começar uma tarefa**

1. `git fetch && git switch -c t9/minha-tarefa origin/staging`
2. Commits, `git push -u origin t9/minha-tarefa` e PR com **base `staging`** (é a padrão).
3. CI verde e revisão do CTO; merge em `staging`.

**Testar no staging**

1. Depois do merge, **Actions > Deploy staging** publica o commit (o nome do run traz o SHA). Espere ficar verde.
2. Teste em <https://nf-staging.agenciavisia.com.br> com o roteiro da tarefa.
3. Se algo quebrar: corrija com um novo PR para `staging` (ou faça o rollback do staging, `docs/infra/staging.md`, seção 5).

**Promover para a produção**

1. Abra o PR **`staging -> main`** (GitHub > Pull requests > New, base `main`, compare `staging`).
2. Preencha a parte "Promoção" do modelo: commit publicado no staging, tarefas incluídas, roteiro testado, quem testou.
3. CI verde, check **Origem do PR para main** verde, revisão. Merge com **Create a merge commit** (sem squash): o `main` fica com o mesmo código do staging.

**Correção urgente (hotfix)**

Também passa pelo staging, sem atalho para o `main`:

1. `git switch -c hotfix/descricao origin/staging`, PR para `staging`, merge.
2. Teste no staging, promoção `staging -> main` e release nova (seção 1).
3. Enquanto isso, se a produção estiver quebrada, faça o rollback da release (seção 2).

## 1. Deploy da produção

A produção só recebe **tags `vX.Y.Z` que estão no `main`, com o CI verde e cujo código já foi publicado no staging com sucesso**.

1. Faça a promoção `staging -> main` (seção 0). O staging tem que estar publicado e testado com o mesmo código.
2. GitHub > **Releases > Draft a new release**: tag nova `vX.Y.Z` no `main`, notas do que muda, **Publish release**.
3. O workflow **Deploy produção** confere a tag (formato, `main`, CI) e o staging (`scripts/deploy/conferir-staging.sh`: procura um run verde do **Deploy staging** com a mesma árvore de arquivos e o passo `Verificar /up` verde). Se o código nunca passou pelo staging, ele para com erro antes da aprovação. Se passou, para em **Waiting for review**.
4. O aprovador do ambiente `production` (hoje `mvocamargo`) clica em **Review deployments > Approve**.
5. O deploy envia a release, roda `migrate --force` e `optimize`, troca o link `current`, roda `queue:restart` e confere `/up`. Se o `/up` falhar, o rollback automático volta para a release anterior e o job fica vermelho.

Republicar uma tag que já existe: **Actions > Deploy produção > Run workflow** com a tag (a conferência do staging roda de novo).

## 2. Rollback

**Automático:** se o `/up` falhar depois da troca do link, o workflow volta sozinho para a release anterior.

**Manual** (release ruim, mas com `/up` respondendo):

```bash
bash $APP/current/scripts/deploy/rollback.sh $APP "" $PHP                 # volta uma release
bash $APP/current/scripts/deploy/rollback.sh $APP 20270110123000-abc1234 $PHP   # release específica
ls $APP/releases                                                           # as 5 últimas ficam guardadas
```

- **O rollback não desfaz migrações.** Se a migração da release ruim precisar sair, rode antes do rollback, ainda na release ruim: `$PHP artisan migrate:rollback --step=1 --force`. Por isso as migrações só adicionam (remover colunas num deploy seguinte).
- Depois, corrija pelo fluxo normal (PR para `staging`, teste, promoção) e publique uma tag nova. Não reaproveite a tag da versão ruim.

## 3. Criar admin

```bash
$PHP artisan admin:create --name="Nome Sobrenome" --email=pessoa@agenciavisia.com.br
```

A senha é pedida de forma interativa (nunca por argumento). O MFA é configurado pelo próprio admin no primeiro login em `/admin`. Para os próximos admins, use o painel (**Admins > Novo**). Desativar, redefinir senha e redefinir MFA também são feitos pelo painel.

## 4. Backup

- **O quê:** `php artisan backup:database`. O comando faz o `mysqldump` (com `--single-transaction`, sem travar as tabelas), comprime com gzip, confere se o dump terminou e envia para `backups/<ambiente>/AAAA/MM/envio-nfs-<ambiente>-<data>.sql.gz` no bucket do ambiente.
- **Quando:** todo dia às 03:15 (Brasília), pelo scheduler (`routes/console.php`). Só roda em `staging` e `production`.
- **Retenção:** 30 dias, pelo ciclo de vida do bucket (`docs/infra/s3-lifecycle.json`). O app não consegue apagar backups: a política IAM não permite e o bucket nega.
- **Falhou?** O comando grava `critical` no log (`storage/logs/laravel.log`) e envia e-mail para `BACKUP_ALERT_EMAIL`. Para investigar:

  ```bash
  grep -n "backup do banco" $APP/shared/storage/logs/laravel*.log | tail
  $PHP artisan backup:database          # roda na hora e mostra o erro
  ```

  Causas comuns: senha do banco trocada no cPanel sem atualizar o `shared/.env`; chave AWS revogada ou sem `s3:PutObject` em `backups/*`; disco da conta cheio; cron parado (seção 6).
- **Conferir que há backup recente:** no console da AWS (S3 > bucket > `backups/production/`) ou `$PHP artisan backup:restore --latest --database=...` num banco vazio (seção 5).

## 5. Restaurar backup

O comando **nunca restaura no banco do app** e recusa um banco que não esteja vazio. O caminho é sempre: restaurar num banco novo, conferir, e só então apontar o app para ele.

1. **cPanel > MySQL Databases:** crie um banco vazio (ex.: `<cpanel>_envio_nfs_restore`) e dê ao usuário do portal todos os privilégios nele.
2. Restaure e confira:

   ```bash
   $PHP artisan backup:restore --latest --database=<cpanel>_envio_nfs_restore
   # ou um backup específico:
   $PHP artisan backup:restore backups/production/2027/01/envio-nfs-production-20270110T061500Z.sql.gz --database=<cpanel>_envio_nfs_restore
   # usuário diferente do .env (a senha é pedida):
   $PHP artisan backup:restore --latest --database=<cpanel>_envio_nfs_restore --username=<cpanel>_outro
   ```

   O comando baixa o arquivo, confere o gzip e a linha final do `mysqldump`, restaura e mostra quantas tabelas e migrações vieram.
3. **Teste de restauração (A12):** pare aqui. Confira algumas contagens (`SELECT COUNT(*) FROM ...`) contra a produção, registre o resultado e apague o banco de teste no cPanel.
4. **Recuperação de verdade:** coloque o app em manutenção (`$PHP artisan down`), troque `DB_DATABASE` no `$APP/shared/.env` para o banco restaurado, rode `$PHP artisan optimize` e `$PHP artisan up`. Guarde o banco antigo até ter certeza.

Restaurar a produção no staging (para reproduzir um problema): `--from-env=production` com `--latest`. A chave do staging precisa ler `backups/production/`. Hoje ela não lê, e isso é de propósito: peça ao CTO antes.

## 6. O cron parou

Sintomas: e-mails não saem (fila parada), nenhum backup novo no S3, alerta de backup.

```bash
crontab -l                                         # precisa ter a linha do schedule:run
cd $APP/current && $PHP artisan schedule:list      # próximas execuções
$PHP artisan schedule:run                          # roda na mão e mostra erros
$PHP artisan queue:monitor database:default        # tamanho da fila
$PHP artisan queue:failed                          # jobs com falha
```

A linha do cron (**cPanel > Cron Jobs**), uma por ambiente:

```
* * * * * cd ~/apps/envio-nfs-production/current && /opt/cpanel/ea-php84/root/usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

- **A linha sumiu ou o caminho mudou:** recrie a linha acima.
- **Trava presa do `withoutOverlapping`** (a fila ou o backup não rodam mais, sem erro): `$PHP artisan schedule:clear-cache`.
- **Jobs com falha:** veja o erro em `queue:failed` e reenvie com `$PHP artisan queue:retry all` depois de corrigir a causa.
- **A HostGator mudou o intervalo mínimo do cron:** registre na tarefa e avise o CTO. O plano B é o e-mail em `afterResponse` (A18).
- Depois de voltar: confira se o backup do dia rodou (seção 4). Se não rodou, rode `$PHP artisan backup:database` na mão.

## 7. APP_KEY

- A `APP_KEY` de produção fica **só** no `shared/.env` do servidor (`chmod 600`) e no cofre do **Paperclip Secrets** (`envio-nfs/production/app-key`). Ela não vai para o GitHub, o repositório ou comentários.
- **Perdeu o `.env`:** recupere a chave do cofre. Sem ela, sessões e qualquer dado cifrado (ex.: segredo de MFA dos admins) deixam de abrir.
- **Rotação** (suspeita de vazamento ou incidente em outro site da conta):
  1. Gere a nova chave: `$PHP artisan key:generate --show` (não grava nada).
  2. No `shared/.env`: `APP_PREVIOUS_KEYS=<chave antiga>` e `APP_KEY=<chave nova>`.
  3. `$PHP artisan optimize`. O Laravel passa a cifrar com a nova e ainda lê o que foi cifrado com a antiga.
  4. Atualize o cofre (nova chave e a anterior, com a data).
  5. Os admins refazem o login. Quando todos os dados cifrados tiverem sido regravados, tire a chave antiga do `APP_PREVIOUS_KEYS`.

## 8. Acessos e chaves

- **Chave de deploy** (decisão do CTO, 28/12/2026): uma chave **ed25519 exclusiva por ambiente**, sem reaproveitar a do Bitbucket. Assim um vazamento ou uma revogação atinge só este deploy, e não os outros sites da conta.
  - A privada fica **só** no secret `DEPLOY_SSH_KEY` do ambiente no GitHub (`staging` e `production`); não há cópia em outro lugar.
  - A pública fica no `~/.ssh/authorized_keys` com o comentário `envio-nfs-staging-github` ou `envio-nfs-production-github`.
  - Impressões digitais atuais: staging `SHA256:IRRMcnZ3mK90k3Opc+oKJ1jEc2lvoknY0/+b94/WPek`, produção `SHA256:IRFhO5PZG5MVZfCv8qtaVkhzw/38iy7EvSuCLZGORIQ`.
  - **Revogar:** tire a linha com o comentário do ambiente em **cPanel > SSH Access > Manage SSH Keys** (ou do `~/.ssh/authorized_keys`) e apague o secret no GitHub. A chave do Bitbucket não é afetada.
  - **Trocar:** `ssh-keygen -t ed25519 -N "" -C envio-nfs-<ambiente>-github -f chave`, adicione `chave.pub` ao `authorized_keys`, grave a privada com `gh secret set DEPLOY_SSH_KEY -e <ambiente> < chave`, tire a linha antiga e apague o arquivo local (`shred -u chave`).
  - `DEPLOY_SSH_KNOWN_HOSTS` guarda a saída de `ssh-keyscan -p PORTA HOST`. Se a HostGator trocar a chave do servidor, o deploy para com *host key verification failed*: confira a nova impressão digital no cPanel antes de atualizar o secret.
- **Chaves AWS do portal:** troque em **IAM > Users > Security credentials**, atualize o `shared/.env` e rode `$PHP artisan optimize`. Faça isso depois de qualquer incidente em outro site da conta.
- **Senha do banco:** troque em **cPanel > MySQL Databases**, atualize o `shared/.env` e rode `$PHP artisan optimize`.
