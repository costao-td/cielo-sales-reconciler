# Rotas e API

Todas as rotas do app exigem login (`auth`). Não há API pública: as telas falam com o Laravel pelo Inertia.

## Páginas

| Método | URL                 | Nome            | Controller                | Página React              |
| ------ | ------------------- | --------------- | ------------------------- | ------------------------- |
| GET    | `/`                 | `home`          | redireciona para `/hoje`  |                           |
| GET    | `/hoje`             | `today`         | `TodayController`         | `pages/today.tsx`         |
| GET    | `/historico`        | `history.index` | `HistoryController@index` | `pages/history/index.tsx` |
| GET    | `/historico/{date}` | `history.show`  | `HistoryController@show`  | `pages/history/show.tsx`  |

`/historico` aceita os filtros `q` (texto, até 100 caracteres), `status` (`pendente` ou `lancado`) e `shift` (`Faturamento`, `Recepção`, `Admin`). Com algum filtro, a página também traz o resultado da busca (até 200 vendas).

`{date}` é `AAAA-MM-DD`. Data inválida ou sem vendas responde 404.

## Ações

| Método | URL                          | Nome                           | O que faz                                                                                                      | Quem pode            |
| ------ | ---------------------------- | ------------------------------ | -------------------------------------------------------------------------------------------------------------- | -------------------- |
| POST   | `/importacoes`               | `imports.store`                | Recebe `file` (`.xlsx`/`.xls`, até 10 MB) e volta para a página de origem com o resumo em `flash.importResult` | quem não é User      |
| POST   | `/vendas/{sale}/conferencia` | `sales.reconciliation.store`   | Marca como lançada                                                                                             | quem não é User      |
| DELETE | `/vendas/{sale}/conferencia` | `sales.reconciliation.destroy` | Desmarca                                                                                                       | mesmo turno ou Admin |
| GET    | `/vendas/exportar/{date}`    | `sales.export`                 | Baixa `Relatorio_Vendas_<data>_<HHMM>.xlsx`                                                                    | todos                |

## Dados enviados para as páginas

| Página          | Props                                                                                          |
| --------------- | ---------------------------------------------------------------------------------------------- |
| Última data     | `activeDate`, `sales`, `totals`, `pendingBefore`, `latestImport`, `importsToday`, `can.import` |
| Todas as datas  | `days`, `activeDate`, `filters`, `search`, `searchLimit`                                       |
| Detalhe da data | `date`, `activeDate`, `sales`, `totals`, `can.import`                                          |

Cada venda vem no formato de `app/Http/Resources/SaleResource.php`, com `can_toggle` já calculado pela `SalePolicy`. Os tipos do front-end estão em `resources/js/types/sales.ts`.

## Camada de dados

| Classe           | Usada por                                                                    |
| ---------------- | ---------------------------------------------------------------------------- |
| `SalesDay`       | Última data e detalhe da data (vendas e totais em decimal exato)             |
| `SalesHistory`   | Lista de datas e busca (`ILIKE` do PostgreSQL, curingas `%` e `_` escapados) |
| `SalesImporter`  | `POST /importacoes`                                                          |
| `SaleReconciler` | marcar e desmarcar                                                           |
| `SalesExport`    | exportação `.xlsx`                                                           |

No front-end, as URLs vêm das funções geradas pelo Wayfinder (`@/routes/...`). Depois de mudar uma rota, rode `php artisan wayfinder:generate --with-form`.

## Login e Configurações

| Método | URL                 | Nome           | O que faz                                                 |
| ------ | ------------------- | -------------- | --------------------------------------------------------- |
| GET    | `/login`            | `login`        | Tela de login (`routes/web.php`, página `auth/login.tsx`) |
| POST   | `/login`            | `login.store`  | Fortify: confere usuário e senha no AD e abre a sessão    |
| POST   | `/logout`           | `logout`       | Encerra a sessão                                          |
| GET    | `/settings/profile` | `profile.edit` | Perfil com os dados do AD, só leitura (R-62a)             |

Não existem cadastro, recuperação ou troca de senha, verificação de e-mail, dois fatores, passkeys, nem edição ou exclusão do perfil (ver [07-autenticacao.md](07-autenticacao.md)). O Fortify ainda registra `POST /user/confirm-password` e `GET /user/confirmed-password-status`, mas nenhuma tela usa. A lista completa sai de `php artisan route:list`.
