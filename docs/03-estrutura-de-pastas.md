# Estrutura de pastas

Só o que é do projeto. Pastas padrão do Laravel sem mudança (`config/`, `storage/`, `bootstrap/`) não estão detalhadas.

```text
app/
├── Cielo/                         # Regras do negócio, sem depender de tela
│   ├── CieloSpreadsheetParser.php # Lê a planilha da Cielo e devolve um SaleBatch
│   ├── CellValue.php              # Converte data, hora, parcelas e texto das células
│   ├── BrazilianMoney.php         # "1.234,56" → "1234.56" (decimal em texto)
│   ├── ParsedSale.php             # Uma venda lida (7 colunas da Cielo)
│   ├── SaleBatch.php              # Lote de vendas de qualquer origem (planilha ou integração)
│   ├── SalesImporter.php          # Junta o lote no banco pelo TID e registra divergências
│   ├── ImportResult.php           # Resumo devolvido depois de importar
│   ├── InvalidSpreadsheetException.php
│   ├── SaleReconciler.php         # Marcar / desmarcar venda, com trava de linha e auditoria
│   ├── SalesDay.php               # Vendas e totais de uma data (Última data e detalhe de uma data)
│   ├── SalesHistory.php           # Lista de datas e busca em todas as datas
│   ├── SalesExport.php            # Planilha .xlsx de uma data
│   └── BusinessDay.php            # Dia operacional (06:00 às 05:59)
├── Enums/                         # Role (perfil), Shift (turno), ImportSource (origem do lote)
├── Http/
│   ├── Controllers/               # Today, History, Import, Reconciliation, SalesExport, Settings/Profile
│   ├── Middleware/HandleInertiaRequests.php  # Dados compartilhados com todas as páginas
│   ├── Middleware/SecurityHeaders.php        # Cabeçalhos de segurança em toda resposta
│   └── Resources/SaleResource.php # Formato da venda enviado para a tela
├── Models/                        # Sale, Import, SaleDivergence, ReconciliationEvent, User
├── Policies/SalePolicy.php        # Quem importa, marca e desmarca
├── Providers/FortifyServiceProvider.php  # Liga o login do Fortify ao AD e limita as tentativas
└── Services/ActiveDirectory/      # Login no AD: bind, perfil pelos grupos e cadastro em users

config/ldap.php                    # Endereço do AD, StartTLS e grupos de cada perfil

database/
├── migrations/                    # Tabelas (ver 08-modelo-de-dados.md)
├── factories/                     # Dados falsos para testes
└── seeders/DatabaseSeeder.php     # Vazio: sem usuários de teste, o login é pelo AD

resources/
├── css/app.css                    # Tokens do padrão Costão e regras de impressão
├── js/
│   ├── pages/                     # today.tsx, history/index.tsx, history/show.tsx, auth/*, settings/*
│   ├── components/
│   │   ├── layout/topbar.tsx      # Barra superior navy
│   │   ├── costao/                # Botão, painel, status, alerta e campos do padrão Costão
│   │   ├── sales/                 # Tabela, cartões, importação, resumo, impressão, exportação
│   │   └── ui/                    # Componentes do starter kit (botão, separador, tooltip, avisos)
│   ├── layouts/                   # app-layout (topbar), auth (login dividido), settings
│   ├── hooks/                     # use-idle-logout.ts (saída automática, R-68) e hooks do starter kit
│   ├── lib/                       # format.ts (moeda, datas), clipboard.ts (copiar sem HTTPS)
│   ├── types/                     # Tipos das props (sales.ts, auth.ts…)
│   ├── routes/, actions/          # Gerados pelo Wayfinder (não editar, fora do Git)
│   └── app.tsx                    # Entrada do Inertia
└── views/app.blade.php            # HTML base

routes/web.php                     # Rotas do app (ver 09-rotas-e-api.md)
routes/settings.php                # Configurações › Perfil (só leitura)

docker/
├── app/Dockerfile                 # Imagem de desenvolvimento: PHP 8.5 (com ldap), Composer e Node 26
├── app/php.ini                    # Upload, memória e fuso
├── certs/costao-hercules-ca.crt   # Certificado público da CA interna (StartTLS do AD)
└── postgres/init/                 # Cria o banco de testes na primeira subida
docker-compose.yml                 # app + vite + postgres (só desenvolvimento)
Makefile                           # Atalhos do Docker (make help)

tests/
├── Feature/Cielo/                 # Importação, conferência, Última data, Todas as datas, exportação
├── Feature/Auth, Feature/Settings # Login pelo AD (com o AD simulado), limites e perfil
├── Feature/SecurityHeadersTest.php # Cabeçalhos de segurança
├── Unit/Cielo/                    # Leitura de planilha, moeda, datas, dia operacional
├── Unit/Auth/                     # Perfil pelos grupos do AD e escape do login
├── Fixtures/cielo/                # Planilhas fictícias da Cielo (únicas .xlsx permitidas no Git)
└── Pest.php                       # Helpers: cieloFixture(), makeCieloSheet()

public/images/                     # Logos e favicon do Costão
docs/                              # Esta documentação; docs/screenshots usadas no README
.github/workflows/tests.yml        # CI: PostgreSQL + composer ci:check
```
