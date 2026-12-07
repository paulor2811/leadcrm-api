# ADR 0006: Concorrência e transações

**Status:** aceito (07/12/2026)

## Contexto

A unicidade do e-mail e a trava do lead finalizado eram conferidas antes de gravar. Duas requisições simultâneas passavam pela conferência.

## Decisão

- **E-mail:** índice único em `lower(email)` para leads criados pela API; a violação responde 422.
- **Lead finalizado:** a condição vai no próprio `UPDATE`.
- **Transação** só na edição, que grava em dois passos. As outras escritas são um comando só.

## Alternativas descartadas

- Índice único para todos os leads: um e-mail repetido no CRM faria o lead ser perdido.
- `lockForUpdate`: o SQLite não tem trava de linha.
- Uma transação para o sync inteiro: um lead com problema desfaria todos.

## Consequências

- A migration falha se já houver e-mails repetidos entre os leads da API (consulta no ponto 27 do [relatório](../../RELATORIO.md)).
- Em edições simultâneas dos demais campos, vale a última.
- O sync usa uma transação por lote, só para agrupar gravações ([ADR 0008](0008-desempenho-das-consultas.md)).
