# Arquitetura

Um app Laravel monolítico. As telas são páginas React servidas pelo Inertia: o controller do Laravel devolve os dados da página e o React desenha. Não há API separada para o front-end.

## Componentes

```mermaid
flowchart LR
    subgraph Navegador
        P[Páginas React<br/>today, history/*]
    end
    subgraph Laravel
        C[Controllers<br/>Today, History, Import,<br/>Reconciliation, SalesExport]
        POL[SalePolicy]
        subgraph app/Cielo
            PARSER[CieloSpreadsheetParser]
            IMP[SalesImporter]
            REC[SaleReconciler]
            DAY[SalesDay / SalesHistory]
            EXP[SalesExport]
        end
    end
    DB[(PostgreSQL)]

    P -- Inertia (HTML/JSON) --> C
    C --> POL
    C --> PARSER --> IMP
    C --> REC
    C --> DAY
    C --> EXP
    IMP --> DB
    REC --> DB
    DAY --> DB
    EXP --> DB
```

As regras ficam em `app/Cielo/`. Os controllers só validam o pedido, conferem a permissão e chamam essas classes.

## Fluxos principais

### Importar planilha

```mermaid
sequenceDiagram
    participant U as Pessoa
    participant T as Tela (React)
    participant I as ImportController
    participant P as CieloSpreadsheetParser
    participant S as SalesImporter
    participant DB as PostgreSQL

    U->>T: escolhe ou arrasta o .xlsx
    T->>I: POST /importacoes (arquivo)
    I->>I: SalePolicy::import, extensão e tamanho
    I->>P: parse(arquivo)
    P-->>I: SaleBatch (vendas, res/PAY descartadas, linhas sem data)
    I->>S: import(lote, pessoa, turno)
    S->>DB: trava "sales-import" + transação
    S->>DB: insere TIDs novos, compara os existentes
    S->>DB: grava divergências (sem alterar a venda)
    S-->>I: ImportResult
    I-->>T: volta para a página com o resumo (flash)
```

A planilha é lida e descartada; só as vendas ficam no banco. Fórmulas do arquivo não são executadas.

### Marcar e desmarcar

`POST` ou `DELETE /vendas/{id}/conferencia` → `SaleReconciler`. A linha da venda é travada (`SELECT … FOR UPDATE`) e a permissão é conferida de novo com a linha travada. Se outra pessoa marcou um instante antes, vale quem marcou primeiro. Cada mudança vira uma linha em `reconciliation_events`.

### Atualização entre estações

A tela Última data e o detalhe de uma data pedem os dados de novo a cada 4 segundos enquanto a aba está visível (`usePoll` do Inertia, R-54). Não há WebSocket.

### Login

`POST /login` chega ao Fortify, que chama o `ActiveDirectoryAuthenticator`: StartTLS, bind com `usuario@dominio` e a senha da pessoa, busca pelo `sAMAccountName` e perfil pelos grupos do AD. O `ActiveDirectoryUserProvisioner` grava a pessoa em `users`, e o Fortify abre a sessão. A senha nunca é conferida no banco. Detalhes em [07-autenticacao.md](07-autenticacao.md).

### Tela Última data

Não há virada às 06:00 nem cópia de dados. "Última data" é a maior data de venda gravada (`MAX(sale_date)`); "Todas as datas" mostra todas.

## Integrações

Ainda não há integração. A estrutura está pronta: o `SalesImporter` recebe um `SaleBatch` de qualquer origem, e cada importação guarda a origem (`imports.source`: `planilha` ou `api`). Um lote sem pessoa logada fica registrado como "Sistema", sem turno. Um cliente da API da Cielo, ou uma API para outros sistemas, precisa de um ADR antes (ver `docs/adr/`).
