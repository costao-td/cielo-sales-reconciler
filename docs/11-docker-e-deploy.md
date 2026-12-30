# Docker e deploy

## Docker (só desenvolvimento)

`docker-compose.yml` e a pasta `docker/` montam o ambiente local: `app` (PHP 8.5 com `php artisan serve`), `vite` (mesma imagem, `npm run dev`) e `postgres` (PostgreSQL 18). Uso e portas em [04-como-rodar-localmente.md](04-como-rodar-localmente.md). Decisão registrada em [adr/0003](adr/0003-docker-para-desenvolvimento.md).

| Arquivo                                            | Papel                                                                               |
| -------------------------------------------------- | ----------------------------------------------------------------------------------- |
| `docker/app/Dockerfile`                            | PHP 8.5 CLI, extensões `pdo_pgsql`, `intl`, `zip`, `gd`, `ldap`, Composer e Node 26 |
| `docker/certs/costao-hercules-ca.crt`              | Certificado público da CA interna; o compose aponta `LDAPTLS_CACERT` para ele       |
| `docker/app/php.ini`                               | Limite de upload (10M/12M), memória e fuso                                          |
| `docker/postgres/init/01-create-test-database.sql` | Cria `cielo_reconciler_test` na primeira subida do volume                           |
| `Makefile`                                         | Atalhos (`make up`, `make test`, `make pint`…)                                      |

Esse compose não é usado em produção.

## Deploy

O deploy ainda não foi feito e o ambiente de produção ainda vai ser definido. As seções abaixo registram o plano inicial e o que precisa ser conferido.

### Plano

- Máquina virtual Linux da própria empresa, na rede interna.
- Nginx servindo só a pasta `public/` e repassando o PHP para o PHP-FPM.
- PostgreSQL 18 na mesma VM ou num servidor de banco da TI (a definir). A versão deve ser a mesma do desenvolvimento.
- HTTPS com o certificado interno que a TI já tem.

### Passos de um deploy

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

O build do front-end baixa a fonte Montserrat da internet. Se a VM não tiver acesso à internet, gere o build em outra máquina e copie a pasta `public/build`.

### Variáveis de produção

Além das de [04-como-rodar-localmente.md](04-como-rodar-localmente.md):

| Variável                | Valor                  |
| ----------------------- | ---------------------- |
| `APP_ENV`               | `production`           |
| `APP_DEBUG`             | `false`                |
| `APP_URL`               | endereço HTTPS interno |
| `SESSION_SECURE_COOKIE` | `true`                 |
| `LOG_LEVEL`             | `warning` ou `error`   |

### Pontos de atenção

- **Upload:** `upload_max_filesize` ≥ 10M e `post_max_size` ≥ 12M no PHP-FPM; `client_max_body_size 12m` no Nginx.
- **Extensões do PHP:** `pdo_pgsql`, `intl`, `zip`, `gd`, `mbstring`, `xml`, `curl` e `ldap`.
- **Active Directory:** a VM precisa alcançar o controlador de domínio na porta 389, pelo nome DNS. Para o PHP-FPM confiar no certificado do AD mesmo com `clear_env = yes`, faça como o TD Academy: copie `docker/certs/costao-hercules-ca.crt` para `/usr/local/share/ca-certificates/`, rode `update-ca-certificates` e aponte `TLS_CACERT /etc/ssl/certs/ca-certificates.crt` no `/etc/ldap/ldap.conf`. As variáveis `LDAP_*` estão em [04-como-rodar-localmente.md](04-como-rodar-localmente.md).
- **Fuso:** o app e a conexão do banco usam `America/Sao_Paulo`; o relógio da VM deve estar sincronizado (NTP).
- **Cabeçalhos de segurança:** o app já envia `X-Frame-Options`, `X-Content-Type-Options` e `Referrer-Policy`. Com o HTTPS no ar, faltam o `Strict-Transport-Security` (HSTS) e uma CSP testada com o build de produção.
- **Proxy:** se houver proxy reverso na frente do Nginx, configurar os proxies confiáveis do Laravel; sem isso, o IP do visitante e o HTTPS não são reconhecidos.
- **Filas e agendador:** o app não usa fila nem tarefas agendadas por enquanto.
- **Permissões de pasta:** `storage/` e `bootstrap/cache/` graváveis pelo usuário do PHP-FPM.
- **Backup** do PostgreSQL: a tabela `sales` é o único registro das conferências.

## CI

`.github/workflows/tests.yml` sobe um PostgreSQL 18, cria o banco de testes e roda `composer setup` e `composer ci:check`. Esse fluxo ainda não rodou no GitHub.
