# 0003 - Docker para o ambiente de desenvolvimento

**Date:** 2026-12-29
**Status:** Proposed

## Context

O ambiente local dependia de PHP 8.5, Composer, Node e PostgreSQL 18 instalados direto no WSL. O PostgreSQL local e o de outro projeto em container disputavam a porta 5432: com o container ocupando a porta, os testes conectavam no banco errado e 89 deles falhavam com `server closed the connection unexpectedly`. O `AGENTS.md` também citava comandos `make` que não existiam no repositório.

O plugin do Wayfinder roda `php artisan wayfinder:generate` dentro do Vite, então o processo do Vite precisa ter PHP disponível. O `phpunit.xml` troca o banco para `cielo_reconciler_test` com `<env>` sem `force`, o que só funciona se `DB_DATABASE` não vier definido pelo ambiente do container.

## Decision

Adotar Docker Compose só para desenvolvimento (`docker-compose.yml`), com três serviços:

- `app`: imagem própria (`docker/app/Dockerfile`) com PHP 8.5 CLI, as extensões `pdo_pgsql`, `intl`, `zip` e `gd`, Composer 2 e Node 26. Roda `php artisan serve`.
- `vite`: a mesma imagem, rodando `npm run dev`.
- `postgres`: `postgres:18-alpine`, com volume nomeado e um script em `docker/postgres/init/` que cria o banco de testes.

O código entra por bind mount; `vendor/` e `node_modules/` são os mesmos da pasta do projeto. Os containers rodam com o UID/GID do usuário do WSL. As portas publicadas ficam só em `127.0.0.1` (padrão: app 8081, Vite 5174, Postgres 5436). O compose define apenas `DB_HOST` e `DB_PORT`; nome do banco, usuário e senha continuam no `.env`. O serviço `vite` liga o modo container do `laravel-vite-plugin` (`LARAVEL_SAIL=1` e `VITE_PORT`): o Vite escuta em `0.0.0.0` e grava `http://localhost:<porta>` em `public/hot`, sem mudar o `vite.config.ts`. Um `Makefile` reúne os comandos (`make up`, `make test`, `make pint`).

Produção não usa este compose.

## Consequences

**Positive:**

- PHP, extensões, Node e PostgreSQL ficam com versões fixas no repositório.
- O banco do projeto não disputa porta com outros projetos.
- `make test` roda os testes no mesmo PostgreSQL 18 do ambiente.

**Negative:**

- Precisa do Docker funcionando no WSL; o build da imagem depende do BuildKit ou do builder clássico do Docker.
- O modo container depende da variável `LARAVEL_SAIL` do `laravel-vite-plugin`, embora o projeto não use o Sail. Uma mudança nesse comportamento do plugin quebra o Vite no Docker.
- O banco do container começa vazio e é separado do PostgreSQL instalado no WSL.
- `DB_DATABASE` não pode ser definido no `environment` do compose, senão os testes passam a rodar no banco de desenvolvimento e o `RefreshDatabase` apaga os dados dele.
- As versões da imagem (PHP 8.5, Node 26, PostgreSQL 18) precisam ser atualizadas à mão junto com o projeto.
