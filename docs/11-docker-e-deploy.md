# Docker e deploy

O projeto não usa Docker. O deploy ainda não foi feito; esta página registra o plano e o que precisa ser conferido.

## Plano

- Máquina virtual Linux da própria empresa, na rede interna.
- Nginx servindo só a pasta `public/` e repassando o PHP para o PHP-FPM.
- PostgreSQL 18 na mesma VM ou num servidor de banco da TI (a definir). A versão deve ser a mesma do desenvolvimento.
- HTTPS com o certificado interno que a TI já tem.

## Passos de um deploy

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

O build do front-end baixa a fonte Montserrat da internet. Se a VM não tiver acesso à internet, gere o build em outra máquina e copie a pasta `public/build`.

## Variáveis de produção

Além das de [04-como-rodar-localmente.md](04-como-rodar-localmente.md):

| Variável                | Valor                  |
| ----------------------- | ---------------------- |
| `APP_ENV`               | `production`           |
| `APP_DEBUG`             | `false`                |
| `APP_URL`               | endereço HTTPS interno |
| `SESSION_SECURE_COOKIE` | `true`                 |
| `LOG_LEVEL`             | `warning` ou `error`   |

## Pontos de atenção

- **Upload:** `upload_max_filesize` ≥ 10M e `post_max_size` ≥ 12M no PHP-FPM; `client_max_body_size 12m` no Nginx.
- **Extensões do PHP:** `pdo_pgsql`, `intl`, `zip`, `gd`, `mbstring`, `xml`, `curl` (e `ldap` quando o login pelo AD entrar).
- **Fuso:** o app e a conexão do banco usam `America/Sao_Paulo`; o relógio da VM deve estar sincronizado (NTP).
- **Proxy:** se houver proxy reverso na frente do Nginx, configurar os proxies confiáveis do Laravel; sem isso, o IP do visitante e o HTTPS não são reconhecidos.
- **Filas e agendador:** o app não usa fila nem tarefas agendadas por enquanto.
- **Permissões de pasta:** `storage/` e `bootstrap/cache/` graváveis pelo usuário do PHP-FPM.
- **Backup** do PostgreSQL: a tabela `sales` é o único registro das conferências.

## CI

`.github/workflows/tests.yml` sobe um PostgreSQL 18, cria o banco de testes e roda `composer setup` e `composer ci:check`. Esse fluxo ainda não rodou no GitHub.
