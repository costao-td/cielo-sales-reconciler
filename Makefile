# Atalhos do ambiente Docker de desenvolvimento. Uso: make <alvo>  |  make help
.DEFAULT_GOAL := help

COMPOSE := docker compose
APP     := $(COMPOSE) exec app
VITE    := $(COMPOSE) exec vite

# Argumento opcional: make artisan c="route:list"
c ?=

.PHONY: help up down restart ps logs shell install artisan migrate seed fresh test pint pint-test check build

help: ## Mostra esta ajuda
	@awk 'BEGIN {FS = ":.*##"} /^[a-zA-Z_-]+:.*##/ { printf "  \033[36m%-10s\033[0m %s\n", $$1, $$2 }' $(MAKEFILE_LIST)

up: ## Sobe app, vite e postgres (gera a imagem se ela não existir)
	$(COMPOSE) up -d

down: ## Para e remove os containers (o banco fica no volume)
	$(COMPOSE) down

restart: ## Reinicia os containers
	$(COMPOSE) restart

ps: ## Lista os containers
	$(COMPOSE) ps

logs: ## Acompanha os logs
	$(COMPOSE) logs -f --tail=100

shell: ## Abre um terminal no container do app
	$(APP) bash

install: ## Instala as dependências PHP e Node
	$(APP) composer install
	$(VITE) npm ci

artisan: ## Roda um comando artisan: make artisan c="route:list"
	@if [ -z "$(c)" ]; then echo 'Uso: make artisan c="comando"'; exit 1; fi
	$(APP) php artisan $(c)

migrate: ## Roda as migrations
	$(APP) php artisan migrate

seed: ## Roda os seeders (não há usuários de teste: o login é pelo AD)
	$(APP) php artisan db:seed

fresh: ## Apaga o banco de desenvolvimento e recria as tabelas
	$(APP) php artisan migrate:fresh --seed

test: ## Roda os testes
	$(APP) php artisan test

pint: ## Formata o PHP
	$(APP) composer lint

pint-test: ## Confere o formato do PHP
	$(APP) composer lint:check

check: ## Confere formato, lint e tipos do front-end
	$(VITE) npm run check

build: ## Gera o build do front-end
	$(VITE) npm run build
