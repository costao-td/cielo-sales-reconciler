# 0002 - App Laravel na raiz do repositório

**Date:** 2026-12-29
**Status:** Accepted

## Context

Durante a reescrita, o app Laravel ficava na subpasta `laravel/`, ao lado do app Python antigo, para os dois coexistirem na mesma branch. Depois que todos os arquivos do app antigo foram removidos (`backend/`, `js/`, `css/`, `server.py` e outros), a subpasta deixou de separar duas aplicações e passou a ser só um nível a mais de diretório. Havia dois `.gitignore` (raiz e `laravel/`) e duas pastas `docs/`.

## Decision

Mover todo o conteúdo de `laravel/` para a raiz do repositório e remover a subpasta. Os dois `.gitignore` foram unidos na raiz, `docs/` foi unificada e as planilhas fictícias passaram a ser liberadas pela regra `!/tests/Fixtures/cielo/*.xlsx`.

## Consequences

**Positive:**

- Comandos (`php artisan`, `composer`, `npm`) e o CI rodam direto da raiz, sem `cd laravel`.
- Um único `.gitignore` e uma única pasta `docs/`.
- A estrutura do repositório é a padrão de um projeto Laravel.

**Negative:**

- O histórico do Git registra os arquivos como movidos; `git log` de um arquivo precisa de `--follow` para mostrar o período em `laravel/`.
- Referências antigas a caminhos `laravel/...` (anotações, mensagens) deixam de valer.
- As planilhas de teste só entram no Git enquanto estiverem em `tests/Fixtures/cielo/`; movê-las exige ajustar a exceção do `.gitignore`.
