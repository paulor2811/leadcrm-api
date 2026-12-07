# ADR 0002: Proteção das escritas e dos dados expostos

**Status:** aceito (07/12/2026)

## Contexto

As escritas dependiam de uma comparação que liberava o acesso sem `APP_API_KEY`, gravavam qualquer coluna enviada e devolviam o JSON bruto do CRM. Há clientes consumindo a API, então o formato das respostas não pode mudar.

## Decisão

- Chave não configurada recusa todas as escritas; a comparação usa `hash_equals`.
- `$fillable` no model só com os campos do lead; o sync grava as colunas de controle com `forceFill`.
- `raw_payload` em `$hidden`.

## Alternativas descartadas

- Usar `LeadResource` em todas as respostas: envolveria o retorno de criação e edição em `data` e quebraria os clientes.
- Trocar a chave única por Sanctum: o README define `X-Api-Key`.

## Consequências

- Um ambiente sem `APP_API_KEY` passa a responder 401 nas escritas.
- Quem gravava `status` fora do funil passa a receber 422.
- Coluna nova no model não é gravável pela API até entrar no `$fillable`.

## Limites do controle de acesso

`X-Api-Key` autentica o cliente por um segredo único; não identifica pessoas e não há permissões nem dono do lead. Os `GET` são públicos, como define o README. Se o time precisar saber quem alterou o quê, ou revogar um cliente, o caminho é um token por cliente com Sanctum (já instalado).
