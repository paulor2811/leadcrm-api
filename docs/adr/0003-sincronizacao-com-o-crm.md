# ADR 0003: Sincronização confiável com o CRM

**Status:** aceito (07/12/2026)

## Contexto

O sync roda de hora em hora sem ninguém olhando. Ele importava só a primeira página, terminava com sucesso quando o CRM falhava e recriava leads removidos.

## Decisão

- Percorrer todas as páginas, processando uma por vez.
- Timeout de 10 s e até 3 tentativas, só para falha de conexão ou erro 5xx.
- Falha gera log e código de saída 1. Um lead inválido é registrado (só o id) e os demais seguem.
- Sem transação única: a importação é idempotente pelo `external_id`, então a próxima execução completa o que faltou.
- Soft delete; o sync ignora leads removidos.
- Índice único em `external_id` e `withoutOverlapping` no agendamento.

## Alternativas descartadas

- Transação englobando tudo: uma falha na última página descartaria o trabalho inteiro e seguraria o SQLite travado.
- Um job por página em fila: complexidade sem necessidade neste volume.

## Consequências

- Um teste existente exigia sucesso com o CRM fora; ele foi invertido de propósito.
- O código de saída só é útil se alguém o monitorar (alerta ainda não existe).
- Soft delete não atende um pedido de exclusão pela LGPD; para isso será preciso anonimizar.
- A migration do índice para com uma mensagem se já houver `external_id` duplicado.
