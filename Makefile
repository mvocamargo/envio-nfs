# Atalhos do ambiente Docker de desenvolvimento (ver "Rodar com Docker" no README).
# Uso: make <alvo>   ·   make help

# UID/GID do host, para os arquivos criados nos containers terem o seu dono.
export HOST_UID ?= $(shell id -u)
export HOST_GID ?= $(shell id -g)

COMPOSE ?= docker compose
# `make artisan cmd="migrate:status"`, `make test cmd="--filter=Envio"`.
cmd ?=

.DEFAULT_GOAL := help
.PHONY: help setup build up down restart ps logs shell artisan composer npm test pint stan qa fresh hosts destroy

help: ## Lista os atalhos
	@grep -E '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*## "}; {printf "  make %-9s %s\n", $$1, $$2}'

.env:
	cp .env.docker.example .env
	@echo ".env criado a partir do .env.docker.example."

setup: .env build ## Primeiro uso: dependências, APP_KEY, migrações e assets
	$(COMPOSE) run --rm --no-deps app composer install
	@grep -q '^APP_KEY=base64:' .env || $(COMPOSE) run --rm --no-deps app php artisan key:generate
	$(COMPOSE) run --rm --no-deps vite npm ci
	$(COMPOSE) run --rm --no-deps vite npm run build
	$(COMPOSE) run --rm app php artisan migrate --force
	@$(MAKE) --no-print-directory hosts
	@echo "Pronto. Agora: make up  ->  http://localhost:8000"

build: ## Monta a imagem PHP
	$(COMPOSE) build

up: ## Sobe tudo em segundo plano
	$(COMPOSE) up -d
	@$(COMPOSE) ps

down: ## Para e remove os containers (os volumes ficam)
	$(COMPOSE) down

restart: ## Reinicia os containers (ex.: depois de mudar o .env)
	$(COMPOSE) restart

ps: ## Estado dos serviços
	$(COMPOSE) ps -a

logs: ## Acompanha os logs (make logs cmd=queue para um serviço)
	$(COMPOSE) logs -f --tail=100 $(cmd)

shell: ## Terminal no container da aplicação
	$(COMPOSE) exec app bash

artisan: ## php artisan $(cmd)
	$(COMPOSE) exec app php artisan $(cmd)

composer: ## composer $(cmd)
	$(COMPOSE) exec app composer $(cmd)

npm: ## npm $(cmd) (no container do Vite)
	$(COMPOSE) run --rm --no-deps vite npm $(cmd)

test: ## Pest no banco envio_nfs_testing (make test cmd="--filter=Envio")
	$(COMPOSE) exec app php artisan config:clear
	$(COMPOSE) exec app php artisan test $(cmd)

pint: ## Pint em modo de verificação (igual ao CI)
	$(COMPOSE) exec app vendor/bin/pint --test

stan: ## Larastan (igual ao CI)
	$(COMPOSE) exec app vendor/bin/phpstan analyse --memory-limit=1G

qa: pint stan test ## Pint + Larastan + Pest

fresh: ## Recria o banco de desenvolvimento: migrate:fresh --seed (APAGA os dados)
	$(COMPOSE) exec app php artisan migrate:fresh --seed

hosts: ## Confere se o host "minio" resolve na sua máquina (download dos PDFs)
	@if getent hosts minio >/dev/null 2>&1 || dscacheutil -q host -a name minio 2>/dev/null | grep -q ip_address; then \
		echo "OK: o host 'minio' resolve nesta máquina."; \
	else \
		echo "ATENÇÃO: o host 'minio' não resolve. Sem isso o download dos PDFs não abre no navegador."; \
		echo "  Linux/macOS: echo '127.0.0.1 minio' | sudo tee -a /etc/hosts"; \
		echo "  Windows (WSL2): adicione '127.0.0.1 minio' em C:\\Windows\\System32\\drivers\\etc\\hosts"; \
		echo "                  (Bloco de Notas como administrador) e rode 'wsl --shutdown' no PowerShell."; \
	fi

destroy: ## Remove containers E volumes (banco e bucket do MinIO são apagados)
	$(COMPOSE) down -v
