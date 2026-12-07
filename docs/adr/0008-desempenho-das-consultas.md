# ADR 0008: Desempenho das consultas

**Status:** aceito (07/12/2026)

## Contexto

O sync buscava lead por lead, a listagem completa carregava a base inteira em memória e ordenação e e-mail não tinham índice.

## Decisão

- Sync em lotes de 100: uma busca e uma transação por lote.
- Listagem completa acima de 1.000 leads escrita em streaming, no mesmo formato.
- Índices em `created_at` e `lower(email)`.

## Alternativas descartadas

- Limitar ou obrigar paginação: quebraria os clientes.
- Aumentar o `memory_limit`: só adia o erro.
- `upsert` em lote no sync: ignoraria as regras do model (texto de busca, lead removido, status do comercial).

## Consequências

- Uma falha no meio de uma resposta em streaming chega ao cliente como JSON incompleto, já com status 200.
- Uma queda do processo desfaz no máximo o lote em andamento; o próximo sync completa.
