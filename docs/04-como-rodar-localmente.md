# Como rodar localmente

O projeto é desenvolvido no WSL (Ubuntu). Os comandos abaixo rodam na raiz do repositório.

## Pré-requisitos

- PHP 8.5 com as extensões `pdo_pgsql`, `intl`, `zip`, `gd`, `mbstring`, `xml`, `curl`
- Composer 2
- Node.js 22 ou mais novo (no WSL, instalado pelo `nvm`; o `npm` do Windows não serve)
- PostgreSQL 18

Limite de upload do PHP: a planilha aceita até 10 MB. O `php.ini` precisa de `upload_max_filesize` ≥ 10M e `post_max_size` ≥ 12M.

## Banco de dados

Um usuário só para o app, sem poderes de administrador, e dois bancos (o app e os testes):

```bash
sudo -u postgres createuser --pwprompt cielo
sudo -u postgres createdb --owner=cielo cielo_reconciler
sudo -u postgres createdb --owner=cielo cielo_reconciler_test
```

## Primeira vez

```bash
cp .env.example .env
# edite DB_PASSWORD no .env com a senha do usuário cielo
composer install
php artisan key:generate
php artisan migrate
php artisan db:seed        # usuários de teste (só com APP_ENV=local)
npm install
npm run build
```

`composer setup` faz quase tudo isso de uma vez, mas não cria os bancos nem roda o seed.

## Dia a dia

| Tarefa                                 | Comando                                          |
| -------------------------------------- | ------------------------------------------------ |
| Servidor + Vite com recarga automática | `composer dev`                                   |
| Só o servidor (usa o build pronto)     | `php artisan serve --host=127.0.0.1 --port=8000` |
| Testes                                 | `php artisan test`                               |
| Tudo que o CI roda                     | `composer ci:check`                              |
| Formatar PHP                           | `vendor/bin/pint`                                |
| Lint e formatação do front-end         | `npm run check` (ou `npm run check:fix`)         |
| Checar tipos (TS e PHP)                | `npm run types:check` e `composer types:check`   |
| Build do front-end                     | `npm run build`                                  |
| Regerar as rotas do front-end          | `php artisan wayfinder:generate --with-form`     |

Usuários do `db:seed` (senha `password`): `faturamento@example.com`, `recepcao@example.com`, `admin@example.com`, `leitura@example.com`.

Para testar a importação, use as planilhas fictícias de `tests/Fixtures/cielo/`.

## Variáveis do `.env`

| Variável                                            | Valor de desenvolvimento                                               | Observação                                          |
| --------------------------------------------------- | ---------------------------------------------------------------------- | --------------------------------------------------- |
| `APP_NAME`                                          | `"Conferência Cielo"`                                                  | Também vira o título das páginas (`VITE_APP_NAME`). |
| `APP_ENV`                                           | `local`                                                                | O `db:seed` só roda em `local`.                     |
| `APP_KEY`                                           | gerada por `key:generate`                                              | Nunca versionar.                                    |
| `APP_URL`                                           | `http://localhost:8000`                                                |                                                     |
| `APP_LOCALE`                                        | `pt_BR`                                                                | Mensagens de login em `lang/pt_BR/auth.php`.        |
| `DB_CONNECTION` … `DB_PASSWORD`                     | `pgsql`, `127.0.0.1`, `5432`, `cielo_reconciler`, `cielo`, (sua senha) | A senha só fica no `.env`.                          |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | `database`                                                             | Tudo no PostgreSQL.                                 |

O fuso horário (`America/Sao_Paulo`) está fixo em `config/app.php` e na conexão do banco (`config/database.php`), não no `.env`.

Os testes usam as mesmas credenciais do `.env`, trocando só o banco para `cielo_reconciler_test` (`phpunit.xml`).
