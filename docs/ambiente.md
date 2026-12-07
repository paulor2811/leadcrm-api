# Como rodar com Docker

Só é preciso ter o Docker instalado.

```bash
docker compose up -d --build
```

Na primeira vez, o container instala as dependências, cria o `.env` a partir de [`docker/env.example`](../docker/env.example), roda as migrations e sobe a API em <http://localhost:8000>. Acompanhe com `docker compose logs -f app`.

```bash
docker compose exec app php artisan leads:sync   # importa os leads
docker compose exec app composer test
docker compose down
```

## CRM central

Por padrão, a aplicação usa um **CRM simulado** (serviço `crm-mock`), que segue o contrato descrito no README, com 230 leads fictícios. Ver [ADR 0001](adr/0001-crm-simulado.md).

Para usar o CRM real, altere `CRM_API_URL` e `CRM_API_TOKEN` no `.env`.

## Observação

Este ambiente é só para desenvolvimento: usa o servidor embutido do PHP. O `APP_DEBUG` vem desligado; ligue no `.env` só enquanto investiga um erro (os detalhes também ficam em `storage/logs`).

## Carga e logs

- Teste de carga: [testes-de-carga.md](testes-de-carga.md).
- Logs em `storage/logs/`. Para acompanhar: `docker compose exec app sh -c 'tail -f storage/logs/laravel*.log'`.
