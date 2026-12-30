# 0001 - Stack Laravel, Inertia, React e PostgreSQL

**Date:** 2026-12-29
**Status:** Accepted

## Context

O app anterior era um servidor HTTP em Python (biblioteca padrão) com banco SQLite em modo WAL e front-end em JavaScript puro. A leitura da planilha da Cielo acontecia no navegador (SheetJS) e o servidor recebia as linhas já processadas. A identidade das estações vinha do IP mais um PIN compartilhado por perfil, sem login por pessoa. "Hoje" e "Histórico" eram tabelas separadas, com cópia de linhas no arquivamento das 06:00. Valores em dinheiro eram guardados como `REAL` (ponto flutuante).

A reescrita precisava de login individual com perfis, leitura da planilha no servidor, valores monetários exatos, histórico sem cópia de linhas e testes automatizados contra o mesmo banco de produção.

## Decision

- Laravel 13 com o starter kit oficial de React: Inertia 3, React 19 em TypeScript, Tailwind 4 e Fortify para o login provisório.
- PostgreSQL 18 como banco do app e dos testes (banco separado `cielo_reconciler_test`), com sessões, cache, trava de importação e fila no próprio PostgreSQL (drivers `database`).
- Tabela única `sales` com `tid` UNIQUE, `numeric(12,2)` para valores e restrições CHECK para o estado da conferência.
- `phpoffice/phpspreadsheet` para ler a planilha e gerar a exportação no servidor, sem executar fórmulas.
- `brick/math` para contas monetárias em decimal exato.
- Pest para testes; Larastan, Pint e vite-plus para checagens.

## Consequences

**Positive:**

- A leitura da planilha e as permissões ficam só no servidor; o navegador não envia dados já processados.
- `numeric(12,2)` e `BigDecimal` eliminam erros de arredondamento de ponto flutuante.
- `UNIQUE` e `CHECK` no PostgreSQL garantem as regras de TID e de conferência mesmo com erro no código.
- Os testes rodam no PostgreSQL, então consultas como `ILIKE` e `COUNT(*) FILTER` são testadas no mesmo banco de produção.
- Inertia evita manter uma API separada e um cliente HTTP no front-end.

**Negative:**

- O starter kit só existe em TypeScript; o Wayfinder gera arquivos `.ts`.
- Os testes exigem um PostgreSQL disponível (local e no CI).
- As restrições CHECK só são criadas quando o driver é `pgsql`.
- A atualização entre estações é por polling a cada 4 s, que recarrega a lista do dia inteira.
