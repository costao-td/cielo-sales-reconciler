# Visão geral

## Para que serve

A Conferência Cielo controla as vendas online da Cielo (e-commerce e link de pagamento) que a Recepção e o Faturamento do Costão do Santinho lançam à mão no PMS. Nenhuma integração lança essas vendas sozinha, então a equipe precisa saber, a cada turno, o que já foi lançado e o que falta.

O fluxo do dia:

1. Alguém baixa no portal da Cielo a planilha "Detalhado de vendas" (`.xlsx` ou `.xls`) e importa no app.
2. O app descarta os pedidos gerados por integrações (`res…` e `PAY…`) e junta as vendas pelo TID: o que já existia continua como estava, o que é novo entra como pendente.
3. Cada pessoa lança a venda no PMS e marca a caixa no app. O app grava quem marcou, o turno e a hora.
4. Na troca de turno, uma nova importação traz as vendas mais recentes sem apagar o que o turno anterior já marcou.

A tela **Última data** mostra a data de venda mais recente. Todas as datas, inclusive as anteriores, ficam em **Todas as datas**, onde ainda dá para conferir pendências, mesclar uma planilha revisada, buscar em todas as datas, imprimir as lançadas e exportar para Excel.

O app não consulta o PMS: ele não confere se a venda foi mesmo lançada, só registra quem disse que lançou.

## Perfis de uso

| Perfil      | Quem é                | O que pode fazer                                                              |
| ----------- | --------------------- | ----------------------------------------------------------------------------- |
| Faturamento | Equipe do Faturamento | Importar planilha, marcar vendas. Desmarca só o que o Faturamento lançou.     |
| Recepção    | Equipe da Recepção    | Importar planilha, marcar vendas. Desmarca só o que a Recepção lançou.        |
| Admin       | Supervisão / TI       | Tudo. Desmarca venda de qualquer turno. O que marca fica com o turno "Admin". |
| User        | Gerência, consulta    | Só leitura: vê tudo, não altera nada.                                         |

Os perfis vão vir dos grupos do Active Directory. Até o login pelo AD ficar pronto, o perfil fica gravado no cadastro do usuário (ver [07-autenticacao.md](07-autenticacao.md)).

As regras completas, com os códigos `R-xx` usados nos testes, estão em [06-catalogo-e-documentacao.md](06-catalogo-e-documentacao.md).
