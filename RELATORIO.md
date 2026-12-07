# Relatório da revisão técnica

## Segurança

### 1. Escritas liberadas sem chave configurada

- **Problema:** `header != config` é falso quando os dois são nulos.
- **Local:** `app/Http/Middleware/CheckApiKey.php`
- **Impacto:** com o `.env` incompleto, qualquer pessoa cria, edita e apaga leads.
- **Risco:** crítico.
- **Recomendação:** falhar fechado e comparar segredos com `hash_equals`.
- **Justificativa:** um erro de configuração não pode abrir o acesso.
- **Alteração implementada:** sim.
- **Testes:** chave nula e vazia recusam a escrita; chave errada recusa.
- **Observações:** é uma chave única para todos os clientes. Uma chave por cliente permitiria revogar e auditar.

### 2. Atribuição em massa

- **Problema:** `$guarded = []` somado a `$request->all()`.
- **Local:** `app/Models/Lead.php`, `app/Http/Controllers/LeadController.php`
- **Impacto:** dava para forjar `external_id` (o sync passaria a sobrescrever o lead errado), datas e `raw_payload`.
- **Risco:** alto.
- **Recomendação:** gravar só dados validados e declarar `$fillable`.
- **Justificativa:** duas barreiras simples, nativas do Laravel.
- **Alteração implementada:** sim. O sync passou a usar `forceFill` para as colunas de controle.
- **Testes:** colunas internas enviadas no `POST` e no `PUT` são ignoradas.
- **Observações:** nenhuma.

### 3. Status sem validação na criação

- **Problema:** a regra era `nullable|string`.
- **Local:** `app/Http/Requests/StoreLeadRequest.php`
- **Impacto:** leads com status inexistente somem dos filtros e do resumo.
- **Risco:** médio.
- **Recomendação:** aceitar só os status do funil e assumir `NEW`.
- **Justificativa:** é o que o README define.
- **Alteração implementada:** sim. `source` e `status` também exigem `string`, por causa do alerta de comparação frouxa no `Rule::in` do Laravel 9.
- **Testes:** status inválido dá 422; omitido ou vazio vira `NEW`.
- **Observações:** registros inválidos já gravados não foram corrigidos; vale consultar a base de produção.

### 4. JSON bruto do CRM nas respostas

- **Problema:** listagem, criação e edição devolviam o model com `raw_payload`.
- **Local:** `app/Models/Lead.php`
- **Impacto:** qualquer dado novo enviado pelo CRM sairia na API.
- **Risco:** médio.
- **Recomendação:** ocultar a coluna.
- **Justificativa:** `$hidden` resolve sem mudar o formato das respostas.
- **Alteração implementada:** sim.
- **Testes:** `raw_payload` ausente na listagem, no detalhe e na edição.
- **Observações:** `synced_at` continua saindo na listagem, para não remover campo que algum cliente possa usar.
