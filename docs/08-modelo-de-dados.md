# Modelo de dados

Banco PostgreSQL 18. Valores em dinheiro são `numeric(12,2)` e chegam ao PHP como texto (`"1850.00"`), nunca como `float`. Datas e horas com fuso são `timestamptz`.

```mermaid
erDiagram
    users ||--o{ imports : "importou"
    users ||--o{ sales : "lançou (reconciled_by_id)"
    users ||--o{ reconciliation_events : "marcou/desmarcou"
    imports ||--o{ sales : "trouxe a venda"
    imports ||--o{ sale_divergences : "trouxe o valor diferente"
    sales ||--o{ sale_divergences : ""
    sales ||--o{ reconciliation_events : ""

    users {
        bigint id PK
        string username UK "login do AD (sAMAccountName)"
        string name "do AD"
        string email UK "do AD"
        string role "faturamento | recepcao | admin | user (grupo do AD)"
        string password "aleatória, nunca usada"
    }
    imports {
        bigint id PK
        string source "planilha | api"
        bigint user_id FK "nulo em integrações"
        string user_name "cópia do nome, ou Sistema"
        string shift "nulo em integrações"
        string filename
        int added
        int preserved_done
        int preserved_pending
        int duplicates_in_file
        int ignored_count "res/PAY"
        int invalid_count "sem data"
        int divergent_count
        timestamptz created_at
    }
    sales {
        bigint id PK
        string tid UK
        date sale_date
        time sale_time
        string payment_method
        smallint installments
        string card_brand
        numeric gross_amount "12,2"
        bigint import_id FK
        timestamptz reconciled_at
        bigint reconciled_by_id FK
        string reconciled_by_name
        string reconciled_shift "Faturamento | Recepção | Admin"
    }
    sale_divergences {
        bigint id PK
        bigint sale_id FK
        bigint import_id FK
        string field
        string stored_value
        string incoming_value
    }
    reconciliation_events {
        bigint id PK
        bigint sale_id FK
        bigint user_id FK
        string user_name
        string shift
        string action "reconciled | unreconciled"
        timestamptz created_at
    }
```

## Tabelas

| Tabela                         | Para que serve                                                                                                                                     |
| ------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| `sales`                        | Uma linha por venda. "Última data" e "Todas as datas" são filtros sobre ela, por `sale_date`. `tid` é único: a mesma venda nunca entra duas vezes. |
| `imports`                      | Cada lote importado e o resumo da mesclagem.                                                                                                       |
| `sale_divergences`             | Campo que chegou diferente numa reimportação. A venda não muda; o app só avisa. Uma divergência igual não é gravada duas vezes.                    |
| `reconciliation_events`        | Auditoria: cada marcação e desmarcação. Só recebe inserções.                                                                                       |
| `users`                        | Quem já entrou pelo AD (login em `username`). As sessões ficam em `sessions`.                                                                      |
| `cache`, `cache_locks`, `jobs` | Cache, trava da importação e fila do Laravel.                                                                                                      |

## Regras garantidas pelo banco

- `sales.tid` UNIQUE.
- `users.username` único sem diferenciar maiúsculas (índice em `lower(username)`).
- `sales_reconciliation_consistent` (CHECK): `reconciled_at`, `reconciled_by_name` e `reconciled_shift` ficam todos preenchidos ou todos vazios.
- `sales_reconciled_shift_valid` (CHECK): turno só pode ser Faturamento, Recepção ou Admin.
- `sales.import_id`, `sale_divergences.sale_id` e `reconciliation_events.sale_id` com `restrict`: o banco recusa apagar uma importação que trouxe vendas e uma venda que tem divergência ou histórico de conferência. A auditoria não some junto com a venda.
- Quem lançou e quem importou também ficam gravados por nome, então o histórico continua legível se o usuário for removido.

## Enums (PHP)

| Enum                     | Valores                                    |
| ------------------------ | ------------------------------------------ |
| `App\Enums\Role`         | `faturamento`, `recepcao`, `admin`, `user` |
| `App\Enums\Shift`        | `Faturamento`, `Recepção`, `Admin`         |
| `App\Enums\ImportSource` | `planilha`, `api`                          |

## Atenção às migrations

O fuso do app é `America/Sao_Paulo`. O `make:migration` usa a hora local no nome do arquivo, e as primeiras migrations foram criadas quando o app ainda estava em UTC. Confira se a migration nova fica depois das existentes na ordem alfabética; se não, renomeie o horário do arquivo.
