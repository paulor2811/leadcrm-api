# ADR 0001: CRM central simulado em container separado

**Status:** aceito (07/12/2026)

## Contexto

A aplicação depende da API do CRM central. A URL dela não está disponível neste ambiente, e sem uma resposta paginada de verdade não dá para verificar o comportamento do `leads:sync`.

## Decisão

Subir um serviço `crm-mock` no Docker Compose, em um único script PHP, que segue o contrato do README: autenticação por Bearer token, paginação, erros e 230 leads fictícios e previsíveis.

## Alternativa descartada

`Http::fake` dentro da aplicação quando não houver URL: misturaria código de teste com código de produção.

## Consequências

- Nenhuma linha da aplicação muda; apontar para o CRM real é só alterar o `.env`.
- O simulado reflete o que o README documenta. Diferenças do CRM real (dados incompletos, limite de requisições, lentidão) só aparecem contra ele.
- Os formatos de `/statuses` e `/version` não estão no README e foram supostos.
- Os testes automatizados continuam usando `Http::fake`.
