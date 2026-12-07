# LeadCRM

API de leads em Laravel 9 (PHP 8.2) com SQLite.

## Fonte da verdade

**Leia o [README.md](README.md) antes de qualquer mudança e nunca vá contra ele.** Ele define o contrato da API, o funil, as origens, os campos e a API do CRM central. Resumo:

- Funil: `NEW → CONTACTED → QUALIFIED → PROPOSAL → WON` ou `LOST`.
- Origens: `WEBSITE`, `INSTAGRAM`, `FACEBOOK`, `WHATSAPP`, `REFERRAL`, `OTHER` (cadastradas no CRM central).
- `name`, `email` e `source` obrigatórios; `phone`, `company` e `notes` opcionais; `status` assume `NEW`.
- `GET` não exige chave; `POST`, `PUT` e `DELETE` exigem `X-Api-Key`.
- Filtros `status`, `source` e `search` podem ser combinados.
- O CRM central é somente leitura, paginado (máximo 100 por página) e usa `Authorization: Bearer`.
- Depois da importação, `status` e `notes` pertencem ao time comercial.

O README não deve ser editado. Documentação complementar fica em `docs/`.

## Comandos

Tudo roda em Docker ([docs/ambiente.md](docs/ambiente.md)):

```bash
docker compose up -d
docker compose exec app php artisan leads:sync
docker compose exec app composer test
docker compose exec app composer analyse
docker compose exec app composer lint
docker compose exec app composer audit
```

## Como trabalhar

- **Teste primeiro**, para casos reais. Sem teste que não protege nada.
- **Compatibilidade:** há clientes consumindo `/api/leads`. Só mudanças aditivas no contrato.
- **Simplicidade:** o que o Laravel já oferece (Form Request, Resource, injeção de dependência), sem camadas extras.
- **Comentários** em português, só para explicar o porquê ou uma regra de negócio.
- **Segurança:** revisar cada mudança (validação de entrada, atribuição em massa, exposição de dados). Nunca versionar `.env`, tokens ou dados reais.
- **Banco:** não editar migrations existentes; criar novas.
- **Decisões** relevantes viram ADR em `docs/adr/`; escopo em `docs/prd/`.

## Git

- `main`, `staging` e `develop`. Cada trabalho em `feature/...`, entrando na `develop`.
- Conventional Commits em português, um assunto por commit.
