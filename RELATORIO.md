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

## Regras de negócio e API

### 9. A busca anulava os filtros

- **Problema:** `orWhere` sem agrupamento.
- **Local:** `app/Http/Controllers/LeadController.php`
- **Impacto:** `?status=QUALIFIED&search=silva` trazia leads de qualquer status.
- **Risco:** alto (o vendedor decide sobre dados errados).
- **Recomendação:** agrupar a busca.
- **Justificativa:** o README diz que os filtros podem ser combinados.
- **Alteração implementada:** sim. `search` enviado como lista agora dá 422 em vez de erro 500.
- **Testes:** combinação dos três filtros; busca inválida.
- **Observações:** `LIKE '%termo%'` não usa índice; com base grande, avaliar busca full-text.

### 10. Lead finalizado não aceitava edição

- **Problema:** sem `status` no pedido, a comparação `null != 'WON'` bloqueava tudo.
- **Local:** `app/Http/Controllers/LeadController.php`
- **Impacto:** não era possível anotar nada em lead ganho ou perdido.
- **Risco:** médio.
- **Recomendação:** bloquear apenas a mudança de status.
- **Justificativa:** é o que a regra pretende.
- **Alteração implementada:** sim.
- **Testes:** edita observação, reenvia o mesmo status, recusa status diferente.
- **Observações:** o código de erro 400 foi mantido (422 seria o usual).

### 11. Reenviar o próprio e-mail dava erro

- **Problema:** a regra `unique` não ignorava o próprio lead.
- **Local:** `app/Http/Controllers/LeadController.php`
- **Impacto:** clientes que enviam o lead completo recebiam 422.
- **Risco:** médio.
- **Recomendação:** `ignore($lead->id)`.
- **Justificativa:** correção direta.
- **Alteração implementada:** sim.
- **Testes:** próprio e-mail aceito, e-mail de outro recusado.
- **Observações:** a unicidade continua só na validação, sem índice no banco, porque a base atual pode ter e-mails repetidos.

### 12. Criar lead dependia do CRM

- **Problema:** cada criação consultava `/sources`; com o CRM fora, tudo era recusado. A edição aceitava qualquer origem.
- **Local:** `app/Services/CrmApiClient.php`, `app/Http/Requests/StoreLeadRequest.php`
- **Impacto:** a indisponibilidade de outro sistema parava o cadastro.
- **Risco:** alto.
- **Recomendação:** cache com reserva e validar a origem também na edição.
- **Justificativa:** origens mudam pouco.
- **Alteração implementada:** sim.
- **Testes:** CRM fora, cache, última lista conhecida, origem atual preservada.
- **Observações:** origem nova leva até 1 hora para valer.

### 13. Listagem sem paginação

- **Problema:** todos os leads numa única resposta.
- **Local:** `app/Http/Controllers/LeadController.php`
- **Impacto:** memória e tempo crescem com a base; proxies podem recusar a resposta.
- **Risco:** médio, crescente.
- **Recomendação:** paginar.
- **Justificativa:** feito de forma opcional para não quebrar o dashboard e as automações.
- **Alteração implementada:** sim (`page`, `per_page` até 100).
- **Testes:** resposta antiga inalterada, `total` geral preservado, limites.
- **Observações:** enquanto for opcional, o problema continua para quem não paginar.

### 14. Resumo com seis consultas

- **Problema:** um `COUNT` por status a cada listagem.
- **Local:** `app/Http/Controllers/LeadController.php`
- **Impacto:** consultas desnecessárias.
- **Risco:** baixo.
- **Recomendação:** uma consulta com `GROUP BY`.
- **Justificativa:** mesmo resultado, menos trabalho.
- **Alteração implementada:** sim.
- **Testes:** contagem correta com uma consulta.
- **Observações:** nenhuma.

### 15. Respostas de erro sem padrão (mantido)

- **Problema:** mistura de `message` e `error`, português e inglês, 400 para regra de negócio.
- **Local:** `app/Http/Controllers/LeadController.php`
- **Impacto:** cada cliente precisa tratar formatos diferentes.
- **Risco:** baixo.
- **Recomendação:** padronizar numa próxima versão da API.
- **Justificativa:** eu manteria por ora: mudar quebra quem já trata o formato atual.
- **Alteração implementada:** não.
- **Testes:** não se aplica.
- **Observações:** combinar com os times que consomem a API.
