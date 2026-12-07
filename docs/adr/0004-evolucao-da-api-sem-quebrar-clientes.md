# ADR 0004: Evoluir a API sem quebrar os clientes

**Status:** aceito (07/12/2026)

## Contexto

Um dashboard e automações já consomem `/api/leads`. A listagem devolve tudo de uma vez e a criação de leads dependia do CRM estar no ar.

## Decisão

- Paginação só quando `page` ou `per_page` forem enviados; sem eles, a resposta não muda. `total` é sempre o total do filtro.
- Origens do CRM em cache por 1 hora, com a última lista recebida como reserva; se o CRM nunca respondeu, vale a lista do README.
- Formatos de erro e códigos HTTP atuais mantidos.

## Alternativas descartadas

- Paginação obrigatória ou limite silencioso: os clientes passariam a mostrar dados incompletos sem perceber.
- Padronizar os erros agora: quebraria quem lê `message` ou `error`.

## Consequências

- A listagem sem parâmetros continua sem limite. Próximo passo: avisar os clientes, dar prazo e tornar a paginação obrigatória (ou criar `/api/v2`).
- Uma origem nova no CRM pode levar até 1 hora para ser aceita.

## Exceções aceitas

Segurança e integridade prevaleceram sobre aceitar tudo o que era aceito antes: dados inválidos, corpo malformado e rotas sem uso passaram a ser recusados. A lista do que um cliente pode notar está no [relatório](../../RELATORIO.md).
