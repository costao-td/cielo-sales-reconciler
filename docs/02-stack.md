# Stack

Versões instaladas em dezembro de 2026. As faixas aceitas estão em `composer.json` e `package.json`.

## Back-end

| Pacote                    | Versão                              | Papel no projeto                                                                                          |
| ------------------------- | ----------------------------------- | --------------------------------------------------------------------------------------------------------- |
| PHP                       | 8.5 (o `composer.json` aceita ^8.3) | Linguagem do servidor. Extensões usadas: `pdo_pgsql`, `intl`, `zip`, `gd`, `mbstring`, `xml`, `curl`.     |
| laravel/framework         | 13                                  | Framework: rotas, controllers, banco (Eloquent), validação, filas e cache.                                |
| inertiajs/inertia-laravel | 3                                   | Liga os controllers às páginas React sem uma API separada.                                                |
| laravel/fortify           | 1.45                                | Login, sessão, limite de tentativas, recuperação de senha, 2FA e passkeys (login provisório).             |
| laravel/wayfinder         | 0.1                                 | Gera funções TypeScript com as URLs das rotas do Laravel (`resources/js/routes`, `resources/js/actions`). |
| phpoffice/phpspreadsheet  | 5.14                                | Lê a planilha da Cielo no servidor e gera a exportação `.xlsx`.                                           |
| brick/math                | 1.0                                 | Contas com dinheiro em decimal exato (`BigDecimal`), sem `float`.                                         |
| pestphp/pest              | 5.5                                 | Testes automatizados.                                                                                     |
| laravel/pint              | 1.27                                | Formatação do código PHP.                                                                                 |
| larastan/larastan         | 3.9                                 | Análise estática do PHP (nível 7, `phpstan.neon`).                                                        |

## Front-end

| Pacote           | Versão                      | Papel no projeto                                                                  |
| ---------------- | --------------------------- | --------------------------------------------------------------------------------- |
| React            | 19                          | Telas.                                                                            |
| TypeScript       | 5.9                         | Tipos no front-end (o starter kit do Laravel só existe em TypeScript).            |
| @inertiajs/react | 3                           | Páginas Inertia, `usePoll` (atualização automática) e formulários.                |
| Tailwind CSS     | 4 (via `@tailwindcss/vite`) | Estilos, com os tokens do padrão Costão em `resources/css/app.css`.               |
| Vite (vite-plus) | 8                           | Build e servidor de desenvolvimento. O comando `vp` também faz lint e formatação. |
| lucide-react     | 0.475                       | Ícones.                                                                           |
| sonner           | 2                           | Avisos (toasts).                                                                  |
| Radix UI         | vários                      | Componentes acessíveis usados pelas telas de Configurações do starter kit.        |

## Banco de dados

| Item       | Versão | Papel                                                                   |
| ---------- | ------ | ----------------------------------------------------------------------- |
| PostgreSQL | 18     | Banco do app e banco separado para os testes (`cielo_reconciler_test`). |

Sessões, cache, trava de importação e fila usam o próprio PostgreSQL (drivers `database`), sem Redis.

## Ambiente de desenvolvimento

| Item           | Versão                 | Papel                                                                                                            |
| -------------- | ---------------------- | ---------------------------------------------------------------------------------------------------------------- |
| Docker Compose | v2 ou mais novo        | Sobe `app`, `vite` e `postgres` (`docker-compose.yml`, ver [ADR 0003](adr/0003-docker-para-desenvolvimento.md)). |
| Imagem `app`   | `php:8.5-cli-bookworm` | PHP com `pdo_pgsql`, `intl`, `zip`, `gd`, Composer 2 e Node 26.                                                  |
| `postgres`     | `postgres:18-alpine`   | Mesmo PostgreSQL 18 do projeto.                                                                                  |

## Fonte e marca

Montserrat (400, 500, 600), baixada no build pelo `laravel-vite-plugin` e servida pelo próprio app, sem CDN. Logos oficiais em `public/images`, copiados do Reserva de Restaurantes.
