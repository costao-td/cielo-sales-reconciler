# Conferência Cielo

Controle das vendas online da Cielo que a Recepção e o Faturamento do Costão do Santinho lançam à mão no PMS. A equipe importa a planilha da Cielo, marca cada venda conforme lança e vê, por turno, o que já foi lançado e o que falta.

![Tela Última data](docs/screenshots/hoje.png)

## Stack

Laravel 13 · Inertia 3 · React 19 (TypeScript) · Tailwind 4 · PostgreSQL 18 · PhpSpreadsheet · Pest. Detalhes em [docs/02-stack.md](docs/02-stack.md).

## Funcionalidades

- **Importação da planilha "Detalhado de vendas"** (`.xlsx`/`.xls`), pelo botão ou arrastando o arquivo. Pedidos `res…` e `PAY…` são descartados.
- **Mesclagem pelo TID:** uma nova importação nunca apaga o que já foi marcado. Valor diferente para um TID existente gera alerta de divergência, sem sobrescrever.
- **Tela Última data** com a data de venda mais recente, totais em decimal exato, filtros, busca, cópia da célula com um clique e aviso de pendências em datas anteriores.
- **Login pelo Active Directory**, com o mesmo usuário e senha do computador. O perfil vem do grupo de cada pessoa no AD.
- **Conferência por turno:** grava quem lançou, o turno e a hora do servidor. Só o mesmo turno ou um Admin desmarca. Toda marcação fica em auditoria.
- **Todas as datas**, com conferência tardia, mesclagem de planilha revisada e busca em todas as datas.
- **Impressão** A4 só das vendas lançadas e **exportação** para Excel com totais.
- **Atualização automática** entre estações a cada 4 segundos e **saída automática** depois de 30 minutos sem uso.
- **Estrutura para integrações:** o importador aceita lotes de qualquer origem (planilha hoje; API da Cielo no futuro).

![Todas as datas](docs/screenshots/historico.png)

## Rotas

| URL                                      | Tela ou ação                    |
| ---------------------------------------- | ------------------------------- |
| `/hoje`                                  | Vendas da data mais recente     |
| `/historico`                             | Datas e busca em todas as datas |
| `/historico/{AAAA-MM-DD}`                | Uma data do histórico           |
| `POST /importacoes`                      | Importar planilha               |
| `POST`/`DELETE /vendas/{id}/conferencia` | Marcar / desmarcar              |
| `/vendas/exportar/{AAAA-MM-DD}`          | Baixar Excel da data            |

Detalhes em [docs/09-rotas-e-api.md](docs/09-rotas-e-api.md).

## Como rodar

Com Docker (app em `http://localhost:8081`):

```bash
cp .env.example .env        # preencha DB_PASSWORD
make up
make artisan c="key:generate"
make migrate
make test
```

Para entrar, use o seu usuário e a senha do AD, na rede da empresa ou na VPN. O usuário precisa estar num dos grupos `SCC_*`.

Sem Docker: PHP 8.5 com a extensão `ldap`, Composer 2, Node.js 22+, PostgreSQL 18 (banco `cielo_reconciler` e `cielo_reconciler_test`, usuário `cielo`).

```bash
cp .env.example .env        # preencha DB_PASSWORD
composer install
php artisan key:generate
php artisan migrate
npm install && npm run build
php artisan serve
```

Testes: `php artisan test`. Todas as checagens do CI: `composer ci:check`. Passo a passo completo em [docs/04-como-rodar-localmente.md](docs/04-como-rodar-localmente.md).

## Árvore do código

```text
app/Cielo/          regras: leitura da planilha, importação, conferência, histórico, exportação
app/Http/           controllers, SaleResource, middleware do Inertia
app/Models/         Sale, Import, SaleDivergence, ReconciliationEvent, User
app/Policies/       SalePolicy (quem importa, marca e desmarca)
app/Services/       login no Active Directory (bind, perfil pelos grupos)
database/           migrations, factories, seeder
resources/js/       páginas React, componentes do padrão Costão, formatação
resources/css/      tokens visuais e impressão
routes/web.php      rotas do app
tests/              Pest (Feature, Unit) e planilhas fictícias em tests/Fixtures/cielo
docs/               documentação
```

Responsabilidade de cada pasta em [docs/03-estrutura-de-pastas.md](docs/03-estrutura-de-pastas.md).

## Documentação

| Documento                                                        | Conteúdo                                       |
| ---------------------------------------------------------------- | ---------------------------------------------- |
| [01-visao-geral](docs/01-visao-geral.md)                         | Propósito e perfis de uso                      |
| [02-stack](docs/02-stack.md)                                     | Pacotes, versões e papel de cada um            |
| [03-estrutura-de-pastas](docs/03-estrutura-de-pastas.md)         | O que fica em cada pasta                       |
| [04-como-rodar-localmente](docs/04-como-rodar-localmente.md)     | `.env`, comandos e pré-requisitos              |
| [05-arquitetura](docs/05-arquitetura.md)                         | Componentes e fluxos principais                |
| [06-catalogo-e-documentacao](docs/06-catalogo-e-documentacao.md) | Regras de negócio (códigos R-xx)               |
| [07-autenticacao](docs/07-autenticacao.md)                       | Login, sessão, limites e permissões            |
| [08-modelo-de-dados](docs/08-modelo-de-dados.md)                 | Diagrama, tabelas e enums                      |
| [09-rotas-e-api](docs/09-rotas-e-api.md)                         | Páginas, ações e camada de dados               |
| [10-build-convencoes](docs/10-build-convencoes.md)               | Padrões de código, git, segurança e checklists |
| [11-docker-e-deploy](docs/11-docker-e-deploy.md)                 | Docker de desenvolvimento e plano de deploy    |
| [adr/](docs/adr/)                                                | Decisões de arquitetura (ADR)                  |

## Licença

[MIT](LICENSE).
