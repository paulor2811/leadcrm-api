# ADR 0005: Tratamento dos dados de entrada

**Status:** aceito (07/12/2026)

## Contexto

Os dados chegam da API e do CRM e são exibidos por clientes que não controlamos.

## Decisão

1. **Normalizar** (UTF-8, Unicode NFC, sem caracteres de controle ou invisíveis, espaços ajustados).
2. **Validar** o formato de cada campo, com as mesmas regras na criação, na edição e no sync (`LeadRules`).
3. Na API, **recusar** o inválido (422). No sync, recusar só sem `id`, nome ou e-mail; o resto é ajustado.
4. **Não codificar HTML na gravação.** O escape depende de onde o dado é exibido e é responsabilidade de quem exibe.

## Alternativas descartadas

- Gravar com entidades HTML: corrompe o dado (`&amp;` em CSV, e-mail e integrações) e causa escape duplo.
- Biblioteca de limpeza de HTML: serve para campos que aceitam HTML, e nenhum aceita.
- Recusar o lead inteiro do CRM por um campo secundário: perderia o contato.

## Consequências

- Nome e empresa não aceitam `<` e `>`.
- A proteção contra XSS só é completa com o escape no dashboard.

## Referências

- [OWASP: Cross Site Scripting Prevention](https://cheatsheetseries.owasp.org/cheatsheets/Cross_Site_Scripting_Prevention_Cheat_Sheet.html)
- [OWASP: REST Security](https://cheatsheetseries.owasp.org/cheatsheets/REST_Security_Cheat_Sheet.html)
- [OWASP: HTTP Headers](https://cheatsheetseries.owasp.org/cheatsheets/HTTP_Headers_Cheat_Sheet.html)
