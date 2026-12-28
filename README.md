# Portal de Faturamento de Fornecedores (envio-nfs)

Portal da Agência VISIA para fornecedores enviarem notas fiscais (NFs) e PDFs de faturamento.

- Produção: `https://nf.agenciavisia.com.br`
- Staging: `https://nf-staging.agenciavisia.com.br`

## Stack

| Item | Versão |
| --- | --- |
| PHP | 8.4 (`config.platform.php = 8.4` no `composer.json`) |
| Laravel | 13.x, sem starter kit de autenticação |
| Banco | MySQL 8.0 / MariaDB 10.11, sempre com o driver `mysql` |
| Front-end | Livewire 4 + Tailwind CSS 4 (Vite) |
| Testes e qualidade | Pest 4, Laravel Pint, Larastan (nível 6) |
| Fila | driver `database` (tabela `jobs`) |
| Locale / fuso | `pt_BR` / `America/Sao_Paulo` |

## Pré-requisitos

- PHP 8.4 com as extensões `bcmath`, `ctype`, `fileinfo`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml` e `zip`
- Composer 2
- Node.js 22+ e npm
- MySQL 8.0 ou MariaDB 10.11

## Setup local do zero

```bash
git clone https://github.com/mvocamargo/envio-nfs.git
cd envio-nfs

# 1. Dependências
composer install
npm ci

# 2. Ambiente
cp .env.example .env
php artisan key:generate
# Ajuste DB_HOST, DB_PORT, DB_USERNAME e DB_PASSWORD no .env

# 3. Bancos (desenvolvimento e testes)
mysql -u root -p -e "CREATE DATABASE envio_nfs CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
                     CREATE DATABASE envio_nfs_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 4. Migrações e assets
php artisan migrate
npm run build

# 5. Subir a aplicação (servidor, fila, logs e Vite juntos)
composer dev
```

A aplicação fica em <http://localhost:8000>. Para subir só o necessário, use `php artisan serve`, `php artisan queue:work` e `npm run dev` em terminais separados.

### Testes

Os testes usam o banco `envio_nfs_testing`, definido em `phpunit.xml`, com as credenciais do `.env`. Para usar outro host ou porta, exporte as variáveis antes de rodar:

```bash
php artisan test
DB_PORT=3307 php artisan test
```

### Qualidade (o mesmo que o CI roda)

```bash
vendor/bin/pint --test                              # estilo (use sem --test para corrigir)
vendor/bin/phpstan analyse --memory-limit=1G        # Larastan, nível 6
php artisan test                                    # Pest
```

## Rodar com Docker

Alternativa ao setup acima, só para desenvolvimento e testes locais: sobe o portal completo sem instalar PHP, Composer, Node ou MySQL. Staging e produção continuam na HostGator, sem Docker.

| Serviço | O que faz | Endereço no host |
| --- | --- | --- |
| `web` | Nginx (limite de 64 MB por requisição) | <http://localhost:8000> |
| `app` | PHP 8.4-FPM com as extensões do README e os limites do `public/.user.ini` | — |
| `queue` | `php artisan queue:work` (e-mails do envio) | — |
| `scheduler` | `php artisan schedule:work` (órfãos, limpeza das exportações) | — |
| `vite` | `npm run dev` com HMR | <http://localhost:5173> |
| `mysql` | MySQL 8.0 com os bancos `envio_nfs` e `envio_nfs_testing` (usuário `envio`, senha `envio`) | `localhost:3306` |
| `mailpit` | Caixa de entrada de todos os e-mails enviados | <http://localhost:8025> (SMTP na 1025) |
| `minio` | S3 local para os PDFs (bucket `envio-nfs-local`, com versionamento) | API `minio:9000`, console <http://localhost:9001> |
| `minio-init` | Cria o bucket e liga o versionamento a cada `up`, e termina | — |

### Pré-requisitos

- **Docker** com Compose v2 (`docker compose version`) e `make`.
- **Windows:** Docker Desktop com WSL2. Clone o repositório **dentro do WSL** (ex.: `~/projetos/envio-nfs`), não em `C:\` ou `/mnt/c`: pelo `/mnt/c` o bind mount fica muito lento. Rode os comandos no terminal do WSL (`sudo apt install make` se faltar).
- **Host `minio` apontando para `127.0.0.1`** (uma vez por máquina; ver [URL assinada do MinIO](#url-assinada-do-minio)):
  - Linux/macOS: `echo '127.0.0.1 minio' | sudo tee -a /etc/hosts`
  - Windows: adicione `127.0.0.1 minio` em `C:\Windows\System32\drivers\etc\hosts` (Bloco de Notas como administrador) e rode `wsl --shutdown` no PowerShell para o WSL reler o arquivo.

### Primeiro uso

```bash
git clone https://github.com/mvocamargo/envio-nfs.git && cd envio-nfs
cp .env.docker.example .env     # opcional: o make setup copia se não houver .env
make setup                      # imagem, composer install, APP_KEY, npm ci + build, migrações
make up                         # sobe tudo em segundo plano
make artisan cmd=admin:create   # primeiro admin do /admin (a senha é pedida no terminal)
```

O portal fica em <http://localhost:8000> (`/login` para o fornecedor, `/admin` para o painel). O `make setup` não sobrescreve um `APP_KEY` que já exista no `.env`. Para o login do fornecedor com o Google, preencha `GOOGLE_CLIENT_ID` e `GOOGLE_CLIENT_SECRET` no seu `.env` (redirect `http://localhost:8000/auth/google/callback`); essas credenciais nunca vão para o repositório.

Sem o `make`, os mesmos passos estão no `Makefile` como comandos `docker compose`. Fora do `make`, exporte `HOST_UID=$(id -u) HOST_GID=$(id -g)` (ou ponha no `.env`) se o seu usuário não for o 1000.

### Dia a dia

| Comando | O que faz |
| --- | --- |
| `make up` / `make down` | Sobe / para (os dados do banco e do MinIO ficam nos volumes) |
| `make ps` / `make logs cmd=queue` | Estado dos serviços / logs de um serviço |
| `make shell` | Terminal no container `app` |
| `make artisan cmd="migrate:status"` | Qualquer comando do Artisan |
| `make composer cmd="require x/y"` / `make npm cmd="run build"` | Composer e npm nos containers |
| `make fresh` | `migrate:fresh --seed` (apaga os dados de desenvolvimento) |
| `make restart` | Reinicia os containers, ex.: depois de mudar o `.env` |
| `make destroy` | Remove containers **e volumes** (banco e bucket zerados; o `minio-init` recria o bucket no próximo `up`) |
| `make hosts` | Confere se o host `minio` resolve na sua máquina |

### Testes e qualidade no container

O mesmo que o CI roda. Os testes usam o banco `envio_nfs_testing` (definido no `phpunit.xml`), nunca o `envio_nfs`.

```bash
make pint                    # vendor/bin/pint --test
make stan                    # vendor/bin/phpstan analyse --memory-limit=1G
make test                    # php artisan test
make test cmd="--filter=Envio"
make qa                      # os três
```

### URL assinada do MinIO

O download do PDF usa `temporaryUrl` (com `VersionId`): a URL é assinada dentro do container e aberta pelo navegador da sua máquina. O host e a porta fazem parte da assinatura, então têm de ser **iguais nos dois lados**; trocar o host depois de assinar (como faz a opção `temporary_url` do disco `s3`) invalida a URL.

A solução adotada é usar o nome `minio` nos dois lados, sem mudar nada no código nem em staging/produção:

- Dentro dos containers, `AWS_ENDPOINT=http://minio:9000` resolve pelo DNS do Docker para o serviço `minio`.
- Na sua máquina, a linha `127.0.0.1 minio` no arquivo hosts leva `http://minio:9000` à porta 9000 publicada pelo mesmo serviço.

Por isso a porta da API do MinIO no host tem de continuar **9000** (a mesma de dentro). Sem a linha no hosts, o upload e o resto do portal funcionam; só o download abre "servidor não encontrado". Quem não quiser o MinIO pode usar `FATURAMENTO_DISCO=local` no `.env`.

**Console do MinIO:** <http://localhost:9001>, usuário `envio-local` e senha `envio-local-secret` (`AWS_ACCESS_KEY_ID` / `AWS_SECRET_ACCESS_KEY` do `.env.docker.example`, só para desenvolvimento). Em **Buckets > envio-nfs-local** dá para ver os PDFs e as versões. Na linha de comando: `docker compose exec minio mc ls --versions -r local/envio-nfs-local` (depois de `docker compose exec minio mc alias set local http://localhost:9000 envio-local envio-local-secret`).

As imagens oficiais `minio/minio` e `minio/mc` não estão mais publicadas no Docker Hub nem no quay.io; o `compose.yaml` usa o fork comunitário `pgsty/minio` (mesmo binário AGPL, com console e `mc`), numa versão fixa. Para trocar, defina `MINIO_IMAGE` no `.env`.

### Outros ajustes

- **MariaDB 10.11:** `DB_IMAGE=mariadb:10.11` no `.env`, depois `make destroy` e `make setup` (o volume de um banco não serve para o outro).
- **Portas ocupadas:** `APP_PORT`, `VITE_PORT`, `FORWARD_DB_PORT`, `FORWARD_MAILPIT_PORT` etc. no `.env` (lista no fim do `.env.docker.example`). Se mudar a `APP_PORT`, mude também o `APP_URL`.
- **Ajustes só seus** (portas, volumes extras): `compose.override.yaml`, que fica fora do Git.

## CI

O GitHub Actions (`.github/workflows/ci.yml`) roda em todo PR e push em `staging` e `main`, com PHP 8.4, numa matriz **MySQL 8.0** e **MariaDB 10.11**: Pint, Larastan, migração com rollback e Pest. Depois do diagnóstico da T6a, a matriz fica só com o banco real da HostGator.

## Staging e deploy

Cada merge na branch `staging` com o CI verde publica o staging (`.github/workflows/deploy-staging.yml`) na HostGator por SSH: releases em `releases/`, link `current`, `migrate --force` e `optimize`. A estrutura no servidor, o cron da fila, os limites de upload, o S3, o e-mail (Resend), o diagnóstico da conta (`scripts/infra/diagnostico-hostgator.sh`) e o rollback estão em [`docs/infra/staging.md`](docs/infra/staging.md).

A produção (`https://nf.agenciavisia.com.br`) só recebe **releases `vX.Y.Z`** que estão no `main` e cujo código já teve deploy de staging com sucesso, com aprovação manual no ambiente `production` do GitHub (`.github/workflows/deploy-production.yml`). Backup diário do banco no S3 (`php artisan backup:database`) e restauração (`php artisan backup:restore`). Operação: [`docs/runbook.md`](docs/runbook.md) · preparação da produção: [`docs/infra/producao.md`](docs/infra/producao.md).

## Configuração

- **Segredos:** nenhum segredo vai para o repositório. O `.env.example` lista todas as variáveis (Google, AWS/S3, Resend, fila, domínios). Os valores reais de staging e produção chegam pelo Paperclip Secrets.
- **Regras de faturamento:** os limites ficam em `config/faturamento.php` e podem ser sobrescritos por variáveis `FATURAMENTO_*`:
  - `max_nfs_por_envio` = 5
  - `max_pdfs_por_envio` = 5
  - `max_mb_por_pdf` = 10
  - `dominio_permitido` = `agenciavisia.com.br`
- **Layout:** `resources/views/layouts/app.blade.php` é o layout base responsivo em pt-BR. Use `<x-layouts::app title="…">`, que também é o layout padrão dos componentes Livewire.

## Login do fornecedor (Google Workspace)

A área do fornecedor só aceita login com Google (Socialite). Não existem rotas de senha, cadastro nem reset para o fornecedor.

| Rota | Nome | Observação |
| --- | --- | --- |
| `GET /login` | `login` | Tela com o botão "Entrar com Google" |
| `GET /auth/google/redirect` | `auth.google.redirect` | Envia `hd=agenciavisia.com.br` e `prompt=select_account` (o `hd` é só dica visual) |
| `GET /auth/google/callback` | `auth.google.callback` | Validação no servidor |
| `POST /logout` | `logout` | Invalida a sessão |
| `GET /fornecedor` | `fornecedor.inicio` | Área autenticada |

- **Validação no callback (A3):** o claim `hd` tem de ser igual a `dominio_permitido`, `email_verified` tem de ser `true` e o e-mail tem de terminar em `@agenciavisia.com.br`. Se algo falhar, nenhum usuário é criado, o usuário vê uma mensagem em pt-BR e a tentativa vai para `audit_logs` (`login.recusado`, com o `motivo`).
- **Usuário (A2):** localizado ou criado pelo `google_id`. Nome, e-mail, avatar e `last_login_at` são atualizados a cada login.
- **Sessão:** 8 h (`SESSION_LIFETIME=480`), regenerada no login e invalidada no logout. Login e logout são auditados (`login.sucesso`, `logout`).
- **Rate limit:** 10 requisições por minuto por IP nas rotas `auth/google/*` (limiter `login-google`).
- **Testes:** usam um Socialite simulado; o OAuth real só entra no staging (T6a). Para testar localmente com o Google, preencha `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` e `GOOGLE_REDIRECT_URI` no `.env`.

## Empresa do fornecedor e aviso de privacidade

Fluxo do primeiro acesso: login → **aviso de privacidade** (`/fornecedor/privacidade`) → **dados da empresa** (`/fornecedor/empresa/nova`) → área do fornecedor. Os middlewares `aviso-privacidade` e `empresa` garantem a ordem em todas as rotas da área.

- **CNPJ** numérico ou alfanumérico (`App\Support\Cnpj`): gravado sem máscara, em maiúsculas, único. Pode ser trocado em "Minha empresa" (`/fornecedor/empresa`); a troca gera a auditoria `company.cnpj_changed`.
- **Bancos**: lista versionada em `database/data/bancos.php` (COMPE + ISPB). O campo aceita a opção da lista, o código ou um nome livre.
- **Chave Pix** validada pelo tipo (`App\Enums\PixKeyType`). Agência, conta e chave Pix são gravadas criptografadas com a `APP_KEY`.
- **Declaração de titularidade**: texto e versão em `resources/legal/declaracao-titularidade.md`. É exigida no primeiro preenchimento e sempre que mudam CNPJ, banco, agência, conta, tipo de conta ou Pix.
- **Histórico**: toda edição grava `company_changes` (campos alterados, antes/depois criptografados, autor, data e IP).
- **Aviso de privacidade**: texto em `resources/legal/aviso-privacidade.md`. Para publicar um texto novo, troque o texto **e** a `versao:` do cabeçalho; todos os fornecedores terão de aceitar de novo. A tela pode ser desligada com `FATURAMENTO_AVISO_PRIVACIDADE_ATIVO=false`.

## Auditoria

Toda ação relevante deve ser registrada na tabela `audit_logs` (somente inserção: o model impede update e delete):

```php
use App\Facades\Audit;

Audit::log('fornecedor.envio_criado', $envio, ['nfs' => 3]);
Audit::log('sistema.importacao', actor: $usuario); // autor explícito
```

Por padrão, o autor é o usuário autenticado. O serviço também grava o IP e o user agent da requisição.

> **Limite da imutabilidade:** o bloqueio de update/delete vale só no Eloquent (`AuditLog`). Uma query direta (`DB::table('audit_logs')->update(...)`) não é bloqueada. A imutabilidade real, por permissões do usuário do banco, fica para a T6a.

## Painel administrativo (`/admin`)

Filament 5, com guard próprio (`admin`) e tabela `admins`, separada dos fornecedores (`users`, guard `web`). Um login não vale no outro.

**Primeiro admin** (a senha é pedida de forma interativa, nunca por argumento):

```bash
php artisan admin:create --name="Marcus Camargo" --email=marcus@agenciavisia.com.br
```

No primeiro login, o painel obriga a configurar o **MFA por app** (TOTP: Google Authenticator, Microsoft Authenticator, 1Password etc.) e mostra os **códigos de recuperação**, que devem ser guardados fora do celular. O QR code é gerado no servidor; o painel não chama nenhum serviço do Google.

| Regra | Como funciona |
| --- | --- |
| Senha | `Password::defaults()`: mínimo de 12 caracteres, com letras maiúsculas e minúsculas, números e símbolos; em produção também recusa senhas vazadas (Have I Been Pwned). |
| Tentativas | 5 senhas erradas por minuto por e-mail + IP; depois disso o login fica bloqueado até o minuto passar. O código de MFA tem limite próprio por usuário. |
| Esqueci a senha | Não existe. Outro admin usa **Redefinir senha** (as outras sessões do admin caem). Se o admin perder o celular e os códigos de recuperação, outro admin usa **Redefinir MFA**. |
| Desativar | O admin desativado não entra mais, e a sessão aberta cai no próximo request. Admins não são excluídos (a auditoria aponta para eles), e ninguém desativa a si mesmo. Para recuperar o acesso se todos ficarem sem login, use `admin:create`. |
| Lembrar de mim | Desligado. |

Ações gravadas em `audit_logs`: `admin.login`, `admin.logout`, `admin.login_failed` (com o motivo: `unknown_email`, `invalid_password` ou `inactive`), `admin.login_throttled`, `admin.session_revoked`, `admin.created`, `admin.updated`, `admin.deactivated`, `admin.reactivated`, `admin.password_reset` e `admin.mfa_reset`. Senhas e segredos nunca entram nos metadados.

Os assets do Filament (`public/css/filament`, `public/js/filament`, `public/fonts/filament`) não vão para o repositório: o `composer install` os publica (`php artisan filament:upgrade` no `post-autoload-dump`).

## Convenções

- Duas trilhas no mesmo repositório: área do fornecedor (Dev 1) e painel/infra (Dev 2). Faça PRs pequenos e use migrações com timestamp.
- **Staging obrigatório:** cada tarefa tem uma branch e um PR para **`staging`** (branch padrão). Faça rebase em `staging` antes de pedir revisão e só peça revisão com o CI verde.
- O `main` é só a produção e só recebe o PR de promoção `staging -> main`, depois do teste no staging. Hotfix também passa pelo staging. Passo a passo (tarefa, teste no staging, promoção, release, hotfix): [`docs/runbook.md`, seção 0](docs/runbook.md).
