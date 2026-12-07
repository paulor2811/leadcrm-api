# ADR 0009: Resiliência e logs

**Status:** aceito (07/12/2026)

## Contexto

O sistema precisa continuar de pé quando o CRM falha ou há muito uso, e deixar rastro do que fez.

## Decisão

- CRM: tempo limite, repetição só em falha temporária, página com erro é pulada, desistência após 3 seguidas. A API não depende dele (origens em cache).
- Erro em um lead não afeta os outros.
- SQLite em modo WAL.
- Logs com o `Log` do Laravel: contexto (`request_id`, `sync_id`), níveis `info`, `warning` e `error`, sem dados pessoais nem segredos.
- Carga medida com k6.

## Alternativas descartadas

- Pacote de observabilidade ou serviço externo: decisão do time, conforme a infraestrutura.
- Circuit breaker: com um sync por hora, desistir após 3 páginas já basta.
- Fila para o sync: pede Redis e um worker (próximo passo).

## Consequências

- Não há alerta automático: alguém precisa olhar o log ou ligar um canal (`slack`, por exemplo).
- Backup do banco precisa considerar o WAL.
