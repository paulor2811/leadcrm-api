# Testes de carga

Ferramenta: [k6](https://k6.io), pela imagem oficial. O alvo é um Apache separado (o servidor de desenvolvimento do PHP não serve para medir), com banco descartável de 5.000 leads e o limite por IP elevado.

```bash
docker compose --profile load up -d --build app-load
docker compose --profile load run --rm k6
```

Para mudar o número de usuários simultâneos, defina `VUS` (padrão: 50).

O roteiro ([tests/load/api.js](../tests/load/api.js)) mistura 75% de leituras, 15% de ciclos de criar, editar e remover, e 10% de entradas hostis (JSON quebrado, marcação, corpo gigante, chave errada, método inválido). Falha se houver **qualquer** erro 5xx ou resposta diferente da esperada, ou se o p95 passar de 1 s na leitura ou 2 s na escrita.

## Resultados (07/12/2026, Docker Desktop no Windows, 90 s por rodada)

| Cenário | Requisições | Por segundo | p95 leitura | p95 escrita | Erros 5xx |
|---|---|---|---|---|---|
| 50 usuários, sem WAL | 7.280 | 81 | 1,47 s | 2,73 s | 0 |
| 50 usuários, com WAL | 13.900 | 154 | 0,26 s | 0,61 s | 0 |
| 200 usuários, com WAL | 18.647 | 175 | 1,37 s | 3,86 s | 0 |

**Leitura dos números**

- Até 50 usuários simultâneos, dentro das metas.
- Com 200, passa das metas, mas não quebra: nenhuma resposta errada.
- Em escrita há picos isolados de até 20 s: o SQLite grava um de cada vez. É o primeiro limite do sistema; se o volume de escrita crescer, trocar por MySQL ou PostgreSQL.
- Os números são de uma máquina de desenvolvimento: servem para comparar mudanças, não para prever a produção.
- A listagem completa (sem paginação) fica fora do roteiro; ela foi medida à parte (ponto 30 do [relatório](../RELATORIO.md)).
