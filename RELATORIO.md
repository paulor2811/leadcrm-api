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

## Sincronização com o CRM

### 5. Só a primeira página era importada

- **Problema:** uma única chamada com `per_page=100`, ignorando `meta.last_page`.
- **Local:** `app/Services/CrmApiClient.php`
- **Impacto:** leads além do centésimo nunca chegavam ao time comercial.
- **Risco:** crítico (perda silenciosa de negócio).
- **Recomendação:** percorrer todas as páginas.
- **Justificativa:** é o contrato do CRM descrito no README.
- **Alteração implementada:** sim.
- **Testes:** três páginas geram três leads. No CRM simulado, passou de 100 para 230.
- **Observações:** não foi testado contra o CRM real.

### 6. Falhas silenciosas

- **Problema:** erro do CRM virava lista vazia e sucesso; sem timeout.
- **Local:** `app/Services/CrmApiClient.php`, `app/Console/Commands/SyncLeads.php`
- **Impacto:** o sync podia ficar dias sem importar sem ninguém saber.
- **Risco:** alto.
- **Recomendação:** timeout, novas tentativas só em falha temporária, log e código de saída de erro.
- **Justificativa:** num processo agendado, a falha precisa aparecer.
- **Alteração implementada:** sim. Um lead inválido não interrompe os demais, e o log não leva dados pessoais.
- **Testes:** CRM fora, token inválido (sem repetir), resposta sem lista, erro temporário recuperado e lead inválido no meio.
- **Observações:** o teste que exigia sucesso com o CRM fora foi invertido de propósito. Falta um alerta em produção.

### 7. Lead removido voltava no sync

- **Problema:** remoção física; o sync recriava o registro.
- **Local:** `app/Models/Lead.php`, `app/Console/Commands/SyncLeads.php`
- **Impacto:** a remoção não funcionava na prática.
- **Risco:** médio.
- **Recomendação:** soft delete e sync ignorando removidos.
- **Justificativa:** resolve e preserva o histórico para análise.
- **Alteração implementada:** sim. O e-mail de um lead removido pode ser cadastrado de novo.
- **Testes:** removido não volta, some da API e permanece no banco.
- **Observações:** não atende exclusão pela LGPD (seria anonimização).

### 8. Sem garantia de unicidade nem índices

- **Problema:** `external_id` sem índice; `source` filtrado sem índice; execuções podiam se sobrepor.
- **Local:** `database/migrations`, `app/Console/Kernel.php`
- **Impacto:** possíveis duplicatas e sync cada vez mais lento.
- **Risco:** médio.
- **Recomendação:** índice único, índice em `source` e `withoutOverlapping`.
- **Justificativa:** a garantia fica no banco, não só no código.
- **Alteração implementada:** sim, em migrations novas.
- **Testes:** o banco recusa `external_id` repetido; migrations executadas, revertidas e reaplicadas.
- **Observações:** em produção, conferir duplicatas antes do deploy. O agendamento depende do cron com `schedule:run`. Um lead criado pela API e depois recebido do CRM com o mesmo e-mail vira dois registros.
