# Build e convenções

## Checagens

`composer ci:check` roda tudo o que o CI roda:

1. `npm run check`: lint e formatação do front-end (vite-plus).
2. `npm run types:check`: TypeScript (`tsc --noEmit`).
3. `composer test`: Pint em modo checagem, Larastan (nível 7) e `php artisan test`.

Antes de considerar uma mudança pronta, essas checagens precisam passar.

## Código

- **Regras fora dos controllers.** Regra de negócio vai em `app/Cielo/`. O controller valida, confere permissão (`SalePolicy`) e chama a classe.
- **Dinheiro em decimal.** Nada de `float` em conta de dinheiro: no PHP, `Brick\Math\BigDecimal` ou SQL; no front-end, o valor chega como texto e só vira número para exibir.
- **Datas da venda como texto `AAAA-MM-DD`.** No front-end, formatar com as funções de `lib/format.ts`, que não passam pelo fuso.
- **Permissão só no servidor.** A tela recebe `can_toggle` e `can.import` prontos.
- **Tela só com tema claro** e só com as cores do padrão Costão (`resources/css/app.css`). Nada de classes `dark:` nem cores fora dos tokens.
- **Testes com o código da regra no nome** (`R-xx`, ver [06-catalogo-e-documentacao.md](06-catalogo-e-documentacao.md)). Planilhas de teste em `tests/Fixtures/cielo/` ou montadas com `makeCieloSheet()`.
- PHP formatado pelo Pint; TypeScript pelo `npm run check:fix`.

## Git

- Mensagens de commit em português, só com título, no formato `tipo: descrição` (`feat`, `fix`, `chore`, `docs`).
- O `.gitignore` bloqueia `*.xlsx` e `*.xls` para que planilhas reais da Cielo nunca entrem no repositório. A única exceção é `tests/Fixtures/cielo/`, com dados fictícios.
- `.env`, `vendor/`, `node_modules/`, `public/build/` e os arquivos gerados pelo Wayfinder ficam fora do Git.

## Segurança

- Login só pelo AD, com StartTLS e o certificado da CA interna conferido. O app não guarda senha de ninguém e não tem login local (ver [07-autenticacao.md](07-autenticacao.md)).
- Nenhum teste fala com o AD de verdade: o `phpunit.xml` deixa `LDAP_URL` vazio e os testes simulam o AD.
- A planilha é lida com os leitores de Excel do PhpSpreadsheet, sem executar fórmulas (uma fórmula como `WEBSERVICE` faria o servidor acessar URLs escolhidas por quem montou o arquivo).
- A exportação grava texto como texto (`StringValueBinder` em `SalesExport`): um valor que começa com `=`, vindo da planilha ou do nome da pessoa, não vira fórmula no Excel de quem abre o arquivo.
- Upload limitado a `.xlsx`/`.xls` e 10 MB; o conteúdo é conferido pelo leitor, não só pela extensão. O botão confere o tamanho antes de enviar, porque acima do limite o PHP descarta o arquivo antes de o Laravel validar.
- Toda resposta leva `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff` e `Referrer-Policy: same-origin` (`app/Http/Middleware/SecurityHeaders.php`). HSTS e CSP entram com o endereço HTTPS de produção (ver [11-docker-e-deploy.md](11-docker-e-deploy.md)).
- O usuário do banco (`cielo`) não é administrador nem cria bancos.
- Toda marcação e desmarcação fica em `reconciliation_events`, e o banco não deixa apagar uma venda que tem esse histórico.

## Checklists de extensão

**Nova coluna da Cielo**

1. Incluir o nome em `CieloSpreadsheetParser::COLUMNS` e, se a coluna tiver limite de tamanho, em `CieloSpreadsheetParser::assertFitsColumns()`.
2. Migration nova em `sales` (conferir a ordem do nome do arquivo, ver [08-modelo-de-dados.md](08-modelo-de-dados.md)).
3. `ParsedSale`, `SalesImporter::newRow()` e `diff()`, `SaleResource`, `types/sales.ts`, tabela, impressão e exportação.
4. Teste com uma planilha que tenha a coluna.

**Nova origem de vendas (ex.: API da Cielo)**

1. ADR em `docs/adr/`.
2. Classe que monta um `SaleBatch`.
3. Chamar `SalesImporter::import($lote, null, null, $descricao, ImportSource::Api)`.

**Nova tela**

1. Rota em `routes/web.php` com nome, controller e página em `resources/js/pages`.
2. `php artisan wayfinder:generate --with-form`.
3. Link na `components/layout/topbar.tsx`, se for menu.
4. Atualizar [09-rotas-e-api.md](09-rotas-e-api.md).
