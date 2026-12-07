# PRD 0001: Revisão técnica do LeadCRM

## Problema

O time comercial depende da API para não perder leads. Hoje ela importa parte da base, falha em silêncio, devolve resultados errados na busca e tem brechas na escrita.

## Objetivo

Tornar a aplicação confiável e segura **sem quebrar os clientes atuais** (dashboard e automações) e sem contrariar o README.

## Escopo e critérios de aceite

### 1. Segurança (obrigatório)
- Sem `APP_API_KEY` configurada, nenhuma escrita é aceita.
- Só os campos do lead podem ser gravados pela API.
- `status` fora do funil é recusado.
- Nenhuma resposta expõe `raw_payload`.

### 2. Sincronização (obrigatório)
- Todas as páginas do CRM são importadas.
- Falha do CRM gera log e código de saída de erro.
- Rodar o sync duas vezes não duplica leads.
- Lead removido não volta.

### 3. Regras e API (se couber no prazo)
- Busca respeita os demais filtros.
- Lead `WON`/`LOST` pode ter dados editados, mas não o status.
- Criar lead não depende de o CRM estar no ar.
- Paginação opcional, sem mudar a resposta atual.

### 4. Endurecimento
- Marcação, fórmulas, caracteres invisíveis e JSON inválido são recusados.
- Nada do CRM é gravado sem tratamento.
- Toda resposta da API é JSON, com cabeçalhos de segurança.
- Requisições simultâneas não duplicam e-mail nem reabrem lead finalizado.
- Uma edição que falha não fica gravada pela metade.

### 5. Desempenho
- Nenhuma rota faz consultas proporcionais ao número de leads.
- O sync busca os leads existentes por lote.
- A listagem completa não estoura a memória com a base grande.

### 6. Resiliência
- Falha do CRM não derruba a API nem impede as demais páginas.
- Cada requisição e cada sync podem ser seguidos pelo log, sem dados pessoais.
- Nenhum erro 5xx no teste de carga.

## Fora do escopo

- Atualizar o Laravel e o Symfony ([ADR 0007](../adr/0007-dependencias-vulneraveis.md)).
- Usuários e permissões (o README define uma chave para as escritas).
- Exigir chave nos `GET` (o README define o contrário).
- Interface de usuário.

## Linha de base (código original, 07/12/2026)

| Verificação | Resultado |
|---|---|
| `composer test` | 20 testes passando |
| `composer analyse` | 14 erros |
| `composer lint` | 10 arquivos fora do padrão |
| `composer audit` | 51 alertas em 8 pacotes; 2 pacotes abandonados |
| `leads:sync` (230 leads no CRM simulado) | importa só 100 |
| `?status=NEW&search=Silva` | devolve leads de outros status |
| `GET /api/leads` | expõe `raw_payload` |
| Editar só `notes` de lead `WON` | recusado com 400 |

## Resultado

Os critérios das seis frentes foram atendidos e estão cobertos por testes: 99 passando, `analyse` e `lint` sem apontamentos, 230 leads importados. Os 51 alertas de dependências seguem abertos (ponto 18 do [relatório](../../RELATORIO.md)).
