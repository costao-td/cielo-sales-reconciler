# Regras de negócio

Levantamento feito a partir do app Python da `main` (commit `5588ba1`). Os arquivos antigos foram apagados desta branch; para ler um deles: `git show 5588ba1:backend/storage.py`. Cada requisito cita a origem no código antigo. Os códigos (`R-xx`) serão usados nos nomes dos testes Pest.

Legenda de status:

- **Manter**: o app novo deve se comportar igual.
- **Mudar**: o comportamento muda por decisão já tomada (login AD, PostgreSQL, Laravel).
- **Remover**: deixa de existir; o motivo está ao lado.
- **Decidir**: depende de resposta do Gabriel (seção "Perguntas abertas").

---

## 1. Leitura da planilha Cielo

Origem: `5588ba1:js/excel.js`, `5588ba1:js/utils.js`, `5588ba1:backend/storage.py#L36`.

| Código | Requisito                                                                                                                                                                                                                                                                                                             | Status |
| ------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------ |
| R-01   | Aceitar `.xlsx` e `.xls`. Ler apenas a primeira aba.                                                                                                                                                                                                                                                                  | Manter |
| R-02   | Localizar a linha de cabeçalho pela célula exata "Número do pedido", ignorando acentos, maiúsculas e espaços repetidos. Se houver mais de uma linha com esse texto, preferir a que também tem "TID" ou "Valor bruto". Sem cabeçalho → erro "Cabeçalho 'Número do pedido' não encontrado". (`5588ba1:js/excel.js#L82`) | Manter |
| R-03   | Extrair só 7 colunas, nesta ordem: Data da venda, Hora da venda (alias "Hora"), Forma de pagamento, Quantidade total de parcelas (alias "Parcelas"), Bandeira, Valor bruto, TID. Funciona nos dois layouts da Cielo (28 colunas "Hoje" e 46 colunas "Histórico").                                                     | Manter |
| R-04   | Ignorar linhas totalmente vazias.                                                                                                                                                                                                                                                                                     | Manter |
| R-05   | Descartar linhas cujo "Número do pedido" começa com `res` ou `PAY` (sensível a maiúsculas), e contar quantas foram descartadas. (`5588ba1:js/excel.js#L147`)                                                                                                                                                          | Manter |
| R-06   | Linha sem TID recebe um identificador estável `SEM_TID_<hash>_<n>`, calculado a partir do conteúdo das células. (`5588ba1:js/excel.js#L161`)                                                                                                                                                                          | Manter |
| R-07   | Converter data serial do Excel (25000–90000) para `DD/MM/AAAA` e hora fracionária (0–1) para `HH:MM`. Aceitar data em `DD/MM/AAAA`, `AAAA-MM-DD` ou serial.                                                                                                                                                           | Manter |
| R-08   | Ler valores em formato BR e US: `1.234,56`, `R$ 12.345,67`, `1.234.567,89`, `420,00`, `R$ 15,188.37`, `1.234` (milhar), número nativo; vazio = 0. Arredondar para 2 casas. (teste `test_br_currency_with_thousands`)                                                                                                  | Manter |
| R-09   | A leitura passa a ser feita **no servidor** (PhpSpreadsheet). O navegador só envia o arquivo. Motivo: o servidor não pode confiar em linhas já "processadas" pelo navegador. Fórmulas do arquivo não são executadas.                                                                                                  | Mudar  |
| R-09a  | "Data da venda" e "Valor bruto" são colunas obrigatórias (sem elas, erro). Linha sem data válida (ex.: linha de totais, que o app antigo jogava na data ativa) ou com data futura é descartada e contada no resumo. Valor maior que a coluna do banco (ex.: TID com mais de 64 caracteres) recusa o arquivo.          | Mudar  |

## 2. Dia operacional e tela "Última data"

Origem: `5588ba1:backend/storage.py#L117`, `5588ba1:backend/storage.py#L599`, `5588ba1:backend/storage.py#L756`.

| Código | Requisito                                                                                                                                                                                                                               | Status                  |
| ------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------- |
| R-10   | Dia operacional vai das 06:00 às 05:59 do dia seguinte. Ex.: 15/12 00:30 ainda é o dia 14/12. (teste `test_business_day_rollover_at_6am`)                                                                                               | Manter                  |
| R-11   | A tela "Última data" mostra **uma única data de venda Cielo**: a mais recente entre todas as vendas gravadas (`MAX(sale_date)`). Não existe cópia entre "Última data" e "Todas as datas": é uma tabela só, e "Última data" é um filtro. | Mudar (decisão 1)       |
| R-12   | Ao importar uma planilha com várias datas, cada venda é gravada com a sua data. A mais nova aparece em "Última data"; as demais ficam em "Todas as datas". O resumo lista essas outras datas.                                           | Manter (resultado)      |
| R-13   | Se "Última data" já tem a data X e chega uma planilha só com datas mais antigas, "Última data" não muda.                                                                                                                                | Manter (resultado)      |
| R-14   | Se chega uma data mais nova que X, "Última data" passa a mostrar a data nova e o resumo informa a data anterior (`archived_previous_date`). (`5588ba1:backend/storage.py#L815`)                                                         | Manter (resultado)      |
| R-15   | ~~Às 06:00 a tela do dia é arquivada e esvaziada.~~ Sai: não há virada por horário nem agendador.                                                                                                                                       | Remover (decisão 1)     |
| R-15a  | "Última data" mostra um aviso com a quantidade de vendas pendentes em datas anteriores, com link para a mais antiga delas.                                                                                                              | Mudar (novo, decisão 1) |
| R-15b  | A data em destaque no topo ("Vendas Cielo de DD/MM/AAAA") deixa claro qual data está na tela.                                                                                                                                           | Manter                  |

## 3. Importação e mesclagem por TID

Origem: `5588ba1:backend/storage.py#L756`, `5588ba1:backend/storage.py#L323`, teste `test_handoff_merge_6am_cielo_date_archiving_and_editable_history`.

| Código | Requisito                                                                                                                                                                                                                           | Status                  |
| ------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------- |
| R-20   | TID que já existe **nunca é alterado** por uma nova importação: mantém status, turno, quem lançou, horário e o valor original (o teste reimporta TID-001 com 9999,99 e o valor antigo fica).                                        | Manter                  |
| R-20a  | Se a reimportação trouxer valor (ou outro campo da Cielo) diferente para um TID existente, o app **não sobrescreve** e mostra um **alerta de divergência** no resumo da importação e na linha da venda (valor antigo × valor novo). | Mudar (novo, decisão 5) |
| R-21   | TID novo entra como Pendente.                                                                                                                                                                                                       | Manter                  |
| R-22   | TID repetido dentro do mesmo arquivo conta como `duplicates_in_file` e só a primeira ocorrência vale.                                                                                                                               | Manter                  |
| R-23   | TID que já foi lançado em outra data entra em "Última data" já como Lançado, copiando turno, quem e quando. (`5588ba1:backend/storage.py#L942`)                                                                                     | Manter                  |
| R-24   | Cada importação gera um resumo: adicionadas, preservadas (lançadas / pendentes), duplicadas no arquivo, descartadas `res`/`PAY`, total depois, arquivo, turno, horário, outras datas da planilha.                                   | Manter                  |
| R-25   | Registrar o log de importações do dia (arquivo, turno, horário, contagens). A tela mostra a última e o total.                                                                                                                       | Manter                  |
| R-26   | Linhas da última importação ainda pendentes aparecem com o selo "Pendente · Novo" quando o dia já teve mais de uma importação. (`5588ba1:js/app.js#L628`)                                                                           | Manter                  |
| R-27   | O app antigo guarda as colunas como lista JSON com cabeçalhos variáveis e "alinha" colunas novas. No app novo as 7 colunas viram **colunas tipadas** na tabela (`sale_date date`, `sale_time time`, `amount numeric(12,2)` etc.).   | Mudar                   |

## 4. Conferência (marcar como lançado)

Origem: `5588ba1:backend/storage.py#L1092`, `5588ba1:backend/auth.py#L481`.

| Código | Requisito                                                                                                                                                                                                       | Status                                       |
| ------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------- |
| R-30   | Marcar como Lançado grava turno, quem lançou e o horário **do servidor**. Voltar para Pendente limpa os três.                                                                                                   | Manter                                       |
| R-31   | A trava é **por turno**: uma venda lançada pela Recepção só pode ser desmarcada por alguém da Recepção ou por Admin (o mesmo para Faturamento). Tentativa de outro turno → 403 e cadeado na tela.               | Manter (decisão 3; Supervisor sai, ver R-61) |
| R-32   | O mesmo vale para vendas das datas anteriores (conferência tardia de pendências).                                                                                                                               | Manter                                       |
| R-33   | O grupo **User** é somente leitura: vê tudo e não altera nada (403 em qualquer escrita).                                                                                                                        | Manter (decisão 4)                           |
| R-34   | O turno gravado na conferência é o turno fixo da pessoa, vindo do grupo AD. A pessoa não escolhe turno na tela.                                                                                                 | Mudar (decisão 2)                            |
| R-35   | Quando um Admin marca uma venda, o turno gravado é **"Admin"**. Pela trava por turno (R-31), só Admin desmarca essa venda. Os cartões de resumo mostram a contagem Admin ao lado de Faturamento e Recepção.     | Mudar (decisão 4)                            |
| R-36   | Em toda a interface (selo da linha, impressão, exportação, busca), **quem aparece é o nome da pessoa** que marcou, nunca o grupo. O turno fica gravado à parte, em coluna própria na impressão e na exportação. | Mudar (decisão 6)                            |

## 5. Todas as datas

Origem: `5588ba1:backend/storage.py` (seção "HISTÓRICO PERMANENTE"), `5588ba1:backend/storage.py#L1417`.

| Código | Requisito                                                                                                                                                                                                                      | Status |
| ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------ |
| R-40   | Histórico permanente por data de venda Cielo, sem limite de retenção.                                                                                                                                                          | Manter |
| R-41   | Lista de datas com: total de vendas, lançadas, pendentes, total bruto, total lançado, total pendente, lançadas por turno (Faturamento, Recepção e Admin) e data da última atualização. Filtro por mês.                         | Manter |
| R-42   | Detalhe de uma data é editável: conferir pendências e mesclar uma planilha revisada (mesmas regras R-20 a R-22).                                                                                                               | Manter |
| R-43   | Busca global em todas as datas por texto (data, TID, status, turno, quem lançou, qualquer célula), com filtros de status e turno. Retorna até 200 linhas (máx. 500), avisa quando truncou, e soma valor, lançadas e pendentes. | Manter |
| R-44   | Na busca, `%` e `_` são texto literal (não curinga). (teste `test_sql_search_history_and_legacy_backfill`)                                                                                                                     | Manter |

## 6. Telas e interação

Origem: `5588ba1:js/app.js`, `5588ba1:index.html`, `5588ba1:css/styles.css`.

| Código | Requisito                                                                                                                                                                                                                                | Status                                           |
| ------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------ |
| R-50   | Cartões de resumo: Total bruto (qtde e valor), Lançado (qtde, %, barra de progresso, divisão Faturamento/Recepção), Pendente (qtde e valor), descartadas `res`/`PAY`.                                                                    | Manter                                           |
| R-51   | Filtros Todas / Pendentes / Lançadas com contadores, e busca local na tabela.                                                                                                                                                            | Manter                                           |
| R-52   | Clique numa célula copia o valor. O valor bruto é copiado como `1234,56` (sem milhar). Precisa funcionar sem HTTPS (fallback `execCommand`).                                                                                             | Manter                                           |
| R-53   | Arrastar e soltar a planilha em qualquer lugar da janela (em "Última data" e no detalhe de uma data).                                                                                                                                    | Manter                                           |
| R-54   | Atualização automática entre estações a cada 4 s, só quando a aba está visível, enviando apenas a versão (resposta mínima quando nada mudou). (`5588ba1:js/app.js#L7`)                                                                   | Manter (Inertia `usePoll` ou endpoint de versão) |
| R-55   | ~~Tema claro e escuro, respeitando a preferência do sistema.~~ Só tema claro, com as cores do padrão Costão; impressão sempre em fundo branco.                                                                                           | Mudar (decisão 9)                                |
| R-56   | Impressão A4 paisagem **só das vendas lançadas**, mesmo com filtro ativo, com total e coluna de turno/quem/hora. (`5588ba1:js/app.js#L1127`)                                                                                             | Manter                                           |
| R-57   | Exportar `.xlsx` com as colunas + Status, Turno, Lançado por, Lançado em; formato `#,##0.00`; linhas finais TOTAL GERAL, TOTAL LANÇADO (n), TOTAL PENDENTE (n); nome `Relatorio_Vendas_<data>_<HHMM>.xlsx`. (`5588ba1:js/excel.js#L240`) | Manter                                           |
| R-58   | Interface em pt-BR, moeda `R$ 1.234,56`, datas `DD/MM/AAAA`.                                                                                                                                                                             | Manter                                           |

## 7. Acesso e segurança

Origem: `5588ba1:backend/auth.py`, `5588ba1:server.py`.

| Código | Requisito                                                                                                                                                                                                                           | Status                 |
| ------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------- |
| R-60   | Login individual no AD com StartTLS e bind da própria pessoa (`usuario@costao.com.br`), sem conta de serviço, como no TD Academy. Substitui IP de estação + PIN compartilhado.                                                      | Mudar                  |
| R-61   | Perfis vêm de grupos do AD: **Faturamento**, **Recepção**, **Admin** e **User**. Cada pessoa pertence a um único turno; ninguém trabalha nos dois. Pessoa sem nenhum desses grupos não entra. O perfil Supervisor deixa de existir. | Mudar (decisões 2 e 4) |
| R-61a  | Pessoa que aparecer ao mesmo tempo em Faturamento e Recepção (erro de cadastro no AD) é **barrada** no login, com mensagem para procurar a TI.                                                                                      | Mudar (decisão 4)      |
| R-62   | "Lançado por" grava o nome da pessoa logada (vindo do AD), não o apelido da estação nem o grupo. Ver R-36.                                                                                                                          | Mudar (decisão 6)      |
| R-62a  | Nome e e-mail vêm do AD a cada login, e a pessoa não pode editá-los em Configurações › Perfil (senão poderia lançar com o nome de outra pessoa).                                                                                    | Mudar                  |
| R-63   | Bloqueio progressivo de login após tentativas erradas (antigo: 5 erros → 30 s). Usar o rate limiter do Laravel/Fortify.                                                                                                             | Mudar                  |
| R-64   | Sem configuração de acesso, o app **nega** acesso (antes ficava aberto).                                                                                                                                                            | Mudar                  |
| R-65   | Sessão em cookie HttpOnly + SameSite, proteção CSRF, HTTPS com o certificado interno da TI e cabeçalhos de segurança (`X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`).                                              | Mudar                  |
| R-66   | Só a pasta `public/` fica exposta pelo Nginx.                                                                                                                                                                                       | Mudar                  |
| R-67   | Registro de auditoria de cada conferência e importação (quem, quando, de → para).                                                                                                                                                   | Mudar (novo)           |
| R-68   | Sem mouse nem teclado por 30 minutos em qualquer aba do app, a sessão é encerrada e a tela volta para o login. As estações são compartilhadas. A atualização automática não conta como uso.                                         | Mudar (novo)           |

## 8. O que sai

| Item antigo                                                                    | Motivo                                         |
| ------------------------------------------------------------------------------ | ---------------------------------------------- |
| Modo offline com `localStorage` (abrir `index.html` direto)                    | O app passa a depender do servidor e do banco. |
| Cadastro de estações por IP, PINs, tokens HMAC, `shift_config.json`            | Substituídos pelo login AD (R-60).             |
| Gzip, ETag, cache de vendor, lista de arquivos estáticos permitidos            | Ficam a cargo do Nginx e do Vite.              |
| `--trust-proxy` e leitura de `X-Forwarded-For`                                 | Vira configuração `TrustProxies` do Laravel.   |
| Ajustes do SQLite (WAL, `synchronous=FULL`) e migração da coluna `search_text` | O banco agora é PostgreSQL.                    |
| Scripts de serviço do Windows (`deploy/windows`)                               | Hospedagem em VM Linux.                        |

## 9. Migração de dados

| Código | Requisito                                                                                                                                             | Status              |
| ------ | ----------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------- |
| R-80   | ~~Importar o histórico do `data/cielo.db` antigo.~~ Sai: o app novo começa do zero; só as planilhas de exemplo de `tests/Fixtures/cielo/` são usadas. | Remover (decisão 8) |

---

## Decisões tomadas

| #   | Assunto                                     | Decisão                                                                                                                                                                                                                           |
| --- | ------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | Virada das 06:00                            | Sai. "Última data" = data Cielo mais recente, com aviso de pendências em datas anteriores. (R-11, R-15, R-15a)                                                                                                                    |
| 2   | Turno de cada pessoa                        | Fixo, vem do grupo AD. Ninguém trabalha nos dois turnos. (R-34, R-61, R-61a)                                                                                                                                                      |
| 3   | Trava de quem lançou                        | Por turno. (R-31)                                                                                                                                                                                                                 |
| 4   | Grupos do AD                                | Faturamento, Recepção, Admin e User. User = somente leitura. Admin marca com turno "Admin". Quem está nos dois turnos é barrado. (R-33, R-35, R-61, R-61a)                                                                        |
| 5   | Valor diferente na reimportação             | Não sobrescreve e mostra alerta de divergência. (R-20a)                                                                                                                                                                           |
| 6   | Quem aparece na marcação                    | Sempre o nome da pessoa, nunca o grupo. (R-36, R-62)                                                                                                                                                                              |
| 7   | Integrações (API da Cielo, outros sistemas) | Ainda não há produto Cielo nem consumidor definidos. Só a estrutura: o importador recebe um `SaleBatch` de qualquer origem; `imports.source` = planilha ou api; importação automática sem pessoa (usuário "Sistema") e sem turno. |
| 8   | Histórico do app antigo                     | Não será migrado. O app novo começa do zero. (R-80)                                                                                                                                                                               |
| 9   | Tema escuro                                 | Sai. O app usa só o tema claro do padrão Costão. (R-55)                                                                                                                                                                           |

## Perguntas abertas

Nenhuma. A pergunta 7 (nome dos grupos no AD) foi respondida: `SCC_ADMIN`, `SCC_FATURAMENTO`, `SCC_RECEPCAO` e `SCC_USERS` (ver [07-autenticacao.md](07-autenticacao.md)).
