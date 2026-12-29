# Como rodar localmente

O projeto é desenvolvido no WSL (Ubuntu). Os comandos abaixo rodam na raiz do repositório.

## Com Docker

Pré-requisitos: Docker com o Compose no WSL e `make`.

`docker-compose.yml` sobe três containers. Eles usam o `.env` do projeto para nome do banco, usuário e senha.

| Serviço    | O que roda                                         | Endereço no seu computador |
| ---------- | -------------------------------------------------- | -------------------------- |
| `app`      | `php artisan serve` (PHP 8.5, imagem `docker/app`) | `http://localhost:8081`    |
| `vite`     | `npm run dev` na mesma imagem                      | `http://localhost:5174`    |
| `postgres` | PostgreSQL 18 com o banco do app e o de testes     | `127.0.0.1:5436`           |

As portas mudam com `APP_PORT`, `VITE_PORT` e `FORWARD_DB_PORT` no `.env`. Dentro dos containers, `DB_HOST` e `DB_PORT` vêm do compose (`postgres:5432`); os valores do `.env` só valem sem Docker. Não defina `DB_DATABASE` no compose: o `phpunit.xml` precisa trocá-lo pelo banco de testes.

Primeira vez:

```bash
cp .env.example .env       # preencha DB_PASSWORD e as variáveis LDAP_* (ver abaixo)
make up
make install               # só se vendor/ ou node_modules/ não existirem
make artisan c="key:generate"
make migrate
```

O banco de testes `cielo_reconciler_test` é criado por `docker/postgres/init/` na primeira subida do volume.

Para entrar, use o seu usuário e a senha do AD. O computador precisa estar na rede da empresa ou na VPN, e o seu usuário, num dos grupos `SCC_*` ([07-autenticacao.md](07-autenticacao.md)). O container `app` já confia na CA interna (`LDAPTLS_CACERT` no compose). Não há usuários de teste.

| Tarefa                   | Comando                       |
| ------------------------ | ----------------------------- |
| Subir / parar            | `make up` / `make down`       |
| Testes                   | `make test`                   |
| Formatar PHP             | `make pint`                   |
| Conferir formato do PHP  | `make pint-test`              |
| Lint, formato e tipos JS | `make check`                  |
| Comando artisan          | `make artisan c="route:list"` |
| Terminal no container    | `make shell`                  |
| Todos os atalhos         | `make help`                   |

Se o `docker compose build` falhar com `500 Internal Server Error ... driver not connecting`, o BuildKit do Docker Desktop está fora do ar. Reinicie o Docker Desktop ou gere a imagem com o builder clássico: `DOCKER_BUILDKIT=0 docker build -t cielo-sales-reconciler-dev docker/app`.

## Sem Docker

### Pré-requisitos

- PHP 8.5 com as extensões `pdo_pgsql`, `intl`, `zip`, `gd`, `mbstring`, `xml`, `curl` e `ldap` (no Ubuntu, pacote `php8.5-ldap`; sem ela, o `composer install` recusa)
- Composer 2
- Node.js 22 ou mais novo (no WSL, instalado pelo `nvm`; o `npm` do Windows não serve)
- PostgreSQL 18

Limite de upload do PHP: a planilha aceita até 10 MB. O `php.ini` precisa de `upload_max_filesize` ≥ 10M e `post_max_size` ≥ 12M.

### Banco de dados

Um usuário só para o app, sem poderes de administrador, e dois bancos (o app e os testes):

```bash
sudo -u postgres createuser --pwprompt cielo
sudo -u postgres createdb --owner=cielo cielo_reconciler
sudo -u postgres createdb --owner=cielo cielo_reconciler_test
```

### Primeira vez

```bash
cp .env.example .env
# edite DB_PASSWORD no .env com a senha do usuário cielo
composer install
php artisan key:generate
php artisan migrate
npm install
npm run build
```

`composer setup` faz quase tudo isso de uma vez, mas não cria os bancos.

Sem Docker, o PHP precisa da CA interna para o StartTLS do AD. Antes de subir o servidor, rode `export LDAPTLS_CACERT=$PWD/docker/certs/costao-hercules-ca.crt` no mesmo terminal.

### Dia a dia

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

Para testar a importação, use as planilhas fictícias de `tests/Fixtures/cielo/`.

## Variáveis do `.env`

| Variável                                            | Valor de desenvolvimento                                               | Observação                                          |
| --------------------------------------------------- | ---------------------------------------------------------------------- | --------------------------------------------------- |
| `APP_NAME`                                          | `"Conferência Cielo"`                                                  | Também vira o título das páginas (`VITE_APP_NAME`). |
| `APP_ENV`                                           | `local`                                                                |                                                     |
| `APP_KEY`                                           | gerada por `key:generate`                                              | Nunca versionar.                                    |
| `APP_URL`                                           | `http://localhost:8000`                                                |                                                     |
| `APP_LOCALE`                                        | `pt_BR`                                                                | Mensagens do Laravel em `lang/pt_BR/`.              |
| `DB_CONNECTION` … `DB_PASSWORD`                     | `pgsql`, `127.0.0.1`, `5432`, `cielo_reconciler`, `cielo`, (sua senha) | A senha só fica no `.env`.                          |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | `database`                                                             | Tudo no PostgreSQL.                                 |

### Active Directory

As mesmas variáveis do TD Academy, lidas por `config/ldap.php`:

| Variável                  | Valor                                      | Observação                                                     |
| ------------------------- | ------------------------------------------ | -------------------------------------------------------------- |
| `LDAP_URL`                | `ldap://` + nome do controlador de domínio | Use o nome DNS, não o IP: o certificado é emitido para o nome. |
| `LDAP_BASE_DN`            | o DN do domínio (`DC=...`)                 | Onde começa a busca pela pessoa.                               |
| `LDAP_DOMAIN`             | o domínio do e-mail                        | O login `joao` vira `joao@<domínio>` no bind.                  |
| `LDAP_START_TLS`          | `true`                                     | Criptografa a conexão antes de mandar a senha.                 |
| `LDAP_TIMEOUT`            | `5`                                        | Segundos para conectar e buscar.                               |
| `LDAP_ADMIN_GROUPS`       | `SCC_ADMIN`                                | Perfil Admin.                                                  |
| `LDAP_FATURAMENTO_GROUPS` | `SCC_FATURAMENTO`                          | Perfil Faturamento.                                            |
| `LDAP_RECEPCAO_GROUPS`    | `SCC_RECEPCAO`                             | Perfil Recepção.                                               |
| `LDAP_USER_GROUPS`        | `SCC_USERS`                                | Perfil User (somente leitura).                                 |

As variáveis de grupo levam o CN dos grupos do AD, separados por vírgula. Os valores da tabela já são o padrão de `config/ldap.php`, então só precisam ir para o `.env` se a TI mudar os nomes.

Os testes não usam essas variáveis: o `phpunit.xml` deixa `LDAP_URL` vazio e os testes simulam o AD.

O fuso horário (`America/Sao_Paulo`) está fixo em `config/app.php` e na conexão do banco (`config/database.php`), não no `.env`.

Os testes usam as mesmas credenciais do `.env`, trocando só o banco para `cielo_reconciler_test` (`phpunit.xml`).
