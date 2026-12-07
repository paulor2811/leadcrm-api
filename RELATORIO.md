# Relatório da revisão técnica

## Resumo

A prioridade foi: **segurança**, depois **não perder leads**, depois **regras de negócio**. Tudo sem quebrar quem já consome a API e sem contrariar o README.

| Verificação | Código recebido | Depois |
|---|---|---|
| Testes | 20 | 99 |
| `composer analyse` | 14 erros | 0 |
| `composer lint` | 10 arquivos | 0 |
| Leads importados (230 no CRM simulado) | 100 | 230 |
| `composer audit` | 51 alertas | 51 alertas (ver ponto 18) |

Como rodar: [docs/ambiente.md](docs/ambiente.md). Decisões: [docs/adr](docs/adr). Escopo: [docs/prd](docs/prd/0001-revisao-tecnica.md).

**Antes de publicar em produção:** rodar as sete migrations novas (conferindo `external_id` e e-mail duplicados, pontos 8 e 27), usar `APP_DEBUG=false`, restringir `CORS_ALLOWED_ORIGINS`, garantir `APP_API_KEY` configurada, permissão de escrita do servidor web em `storage/` e no banco e confirmar que o cron executa `schedule:run`.

Além dos testes, a API em execução foi atacada manualmente, e o código foi conferido contra as listas da OWASP para [Laravel](https://cheatsheetseries.owasp.org/cheatsheets/Laravel_Cheat_Sheet.html) e [APIs](https://owasp.org/API-Security/editions/2023/en/0x11-t10/).

O CRM real não estava acessível: a sincronização foi validada contra um CRM simulado a partir do README ([ADR 0001](docs/adr/0001-crm-simulado.md)).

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

## Limpeza e plataforma

### 16. Telefone não informado virava texto vazio

- **Problema:** o mutator convertia `null` em `""`.
- **Local:** `app/Models/Lead.php`
- **Impacto:** "sem telefone" aparecia de duas formas; aviso de função obsoleta no PHP 8.1+.
- **Risco:** baixo.
- **Recomendação:** manter `null`.
- **Justificativa:** consultas e relatórios ficam coerentes.
- **Alteração implementada:** sim.
- **Testes:** telefone ausente continua nulo.
- **Observações:** os registros já gravados com `""` (telefone, empresa e observações) viram `null` por uma migration, sem alterar `updated_at`.

### 17. Pacote de CORS abandonado e rota de exemplo

- **Problema:** `fruitcake/laravel-cors` sem manutenção e rota `/api/user` do esqueleto, sem uso.
- **Local:** `app/Http/Kernel.php`, `routes/api.php`
- **Impacto:** dependência e superfície desnecessárias.
- **Risco:** baixo.
- **Recomendação:** usar o middleware do próprio Laravel e remover a rota.
- **Justificativa:** mesma configuração, menos código de terceiros.
- **Alteração implementada:** sim.
- **Testes:** suíte completa; cabeçalho `Access-Control-Allow-Origin` conferido.
- **Observações:** o CORS continua liberado para qualquer origem. Restringir depende de saber o endereço do dashboard. Se alguém usava `/api/user`, ela deixa de existir.

### 18. Dependências com alertas e Laravel 9 sem suporte

- **Problema:** 51 alertas em 8 pacotes; o Laravel 9 não recebe mais correções.
- **Local:** `composer.json`, `composer.lock`
- **Impacto:** vulnerabilidades conhecidas sem correção.
- **Risco:** alto.
- **Recomendação:** em duas etapas. (1) `composer update "symfony/*" --with-dependencies` com PHP 8.2: medido numa cópia, os alertas caem de **51 para 29**, todos do `laravel/framework`. (2) Atualizar o Laravel para uma versão com suporte, um salto por vez, apoiado nos testes.
- **Justificativa:** não apliquei a etapa 1 porque ela passa a exigir PHP 8.2 (o `composer.json` aceita 8.0), e não sei a versão de produção.
- **Alteração implementada:** não. Decisão: o Symfony **não** foi atualizado nesta entrega; fica como o primeiro passo seguinte, depois de confirmada a versão do PHP em produção.
- **Testes:** não se aplica. A etapa 1 foi medida, não testada com a suíte.
- **Observações:** o `nunomaduro/larastan` foi renomeado para `larastan/larastan`. Dos alertas do `laravel/framework`, o código já contorna os que tocam esta API: `Rule::in` frouxo (regra `string` antes), CRLF e lentidão na regra de e-mail (recusa espaços e limita o tamanho antes) e atribuição em massa (só `validated()`). Os de Blade, URL assinada, upload e PostgreSQL são de recursos que a aplicação não usa. O de negação de serviço por JSON **não** está contornado. No Symfony há um alerta alto de lentidão ao ler cabeçalhos (`http-foundation`), que só a etapa 1 resolve.

### 19. Leitura dos leads sem autenticação (mantido)

- **Problema:** os `GET` expõem nome, e-mail e telefone a quem alcançar a API.
- **Local:** `routes/api.php`
- **Impacto:** exposição de dados pessoais (LGPD).
- **Risco:** alto, se a API for acessível fora da rede interna.
- **Recomendação:** exigir autenticação também na leitura, ou garantir o isolamento por rede.
- **Justificativa:** mantive porque o README define leitura sem chave e há clientes dependendo disso.
- **Alteração implementada:** não.
- **Testes:** não se aplica.
- **Observações:** é a primeira pergunta que eu levaria ao time. Com o CORS liberado (padrão mantido), qualquer site aberto no navegador de alguém da rede interna consegue ler os leads: configurar `CORS_ALLOWED_ORIGINS` é o mais urgente. A escrita usa uma chave única, sem dono por lead: quem tem a chave altera qualquer lead.

### 20. Outros pontos observados (não alterados)

- **Não há usuários nem permissões.** `X-Api-Key` é um segredo único compartilhado: prova que o cliente conhece a chave, não quem ele é. Quem a tem cria, edita e apaga qualquer lead; não há como revogar um cliente só nem saber quem alterou o quê. O Sanctum está instalado, mas não é usado: seria o caminho para um token por cliente, com permissões.
- As rotas `_ignition/*` vêm do pacote de desenvolvimento: respondem 404 com `APP_DEBUG=false` e não são instaladas com `composer install --no-dev`. Publicar sempre assim.
- Não há histórico de mudanças de status, útil para analisar o funil.
- O funil não impede saltos (de `NEW` direto para `WON`). Eu manteria até o time definir a regra.
- O limite de 60 requisições por minuto é por IP; atrás de um proxy sem `TrustProxies` configurado, todos os clientes dividiriam o mesmo limite.
- O `.env.example` vem com `APP_DEBUG=true`; em produção precisa ser `false`.

## Endurecimento da entrada, do sync e das respostas

Segunda passada, atacando a API em execução. Detalhes no [ADR 0005](docs/adr/0005-entrada-de-dados.md).

### 21. Texto com marcação, fórmulas e caracteres invisíveis era gravado

- **Problema:** `<script>`, `<img onerror>`, `=HYPERLINK(...)`, byte nulo e inversão de direção do texto eram aceitos em nome, empresa e observações. A edição não tinha limite de tamanho (2 MB em `notes`).
- **Local:** `app/Support/`, `app/Http/Requests/`
- **Impacto:** XSS armazenado em qualquer tela que exiba o lead sem escapar, fórmula executada ao abrir uma exportação em planilha, lixo na base.
- **Risco:** alto.
- **Recomendação:** normalizar o texto, depois recusar o que não é dado de lead; mesmas regras na criação e na edição.
- **Justificativa:** a defesa principal contra XSS é o **escape na saída**, feito por quem exibe os dados (OWASP). Filtrar a entrada é uma segunda camada e não a substitui.
- **Alteração implementada:** sim. Remove caracteres de controle e invisíveis; nome e empresa não aceitam `<`, `>` nem início de fórmula; `notes` não aceita marcação (mas aceita "< 5 mil" e "<3"), até 5.000 caracteres.
- **Testes:** `LeadInputTest` (ataques na criação e na edição, e textos legítimos com acento, apóstrofo e `&`).
- **Observações:** o dashboard continua precisando escapar a saída. Leads já gravados não são reescritos.

### 22. E-mail e telefone sem formato confiável

- **Problema:** `telefone: "abc"` apagava o telefone em silêncio; o mesmo e-mail entrava duas vezes mudando maiúsculas; `a@b` era aceito.
- **Local:** `app/Support/LeadRules.php`, `app/Http/Requests/LeadRequest.php`
- **Impacto:** perda de contato e leads duplicados.
- **Risco:** médio.
- **Recomendação:** validar formato e comparar e-mail sem diferenciar maiúsculas.
- **Justificativa:** o dado de contato é o que o comercial usa.
- **Alteração implementada:** sim. Telefone com 8 a 15 dígitos; e-mail até 254 caracteres e único sem diferenciar maiúsculas.
- **Testes:** `LeadInputTest`.
- **Observações:** não há índice único no banco: duas requisições simultâneas ainda podem duplicar.

### 23. Datas do CRM saíam com 3 horas de erro

- **Problema:** o CRM envia UTC e a aplicação usa `America/Sao_Paulo`; a hora era gravada sem conversão.
- **Local:** `app/Services/CrmLeadSanitizer.php`
- **Impacto:** ordenação e relatórios por data errados.
- **Risco:** alto.
- **Recomendação:** converter para o fuso da aplicação ao importar.
- **Justificativa:** o instante precisa ser o mesmo que o CRM informou.
- **Alteração implementada:** sim.
- **Testes:** `CrmDataTest`.
- **Observações:** o próximo sync corrige os leads já importados (o `updated_at` deles muda uma vez). Não vi isso na primeira revisão.

### 24. O sync gravava qualquer coisa que o CRM mandasse

- **Problema:** sem `id`, o item sobrescrevia um lead cadastrado pela API; aceitava `id` "abc", nome vazio, status fora do funil e data "tomorrow". Página vazia com `last_page` alto gerava centenas de chamadas. `updated_at` mudava a cada sincronização.
- **Local:** `app/Services/CrmLeadSanitizer.php`, `app/Console/Commands/SyncLeads.php`, `app/Services/CrmApiClient.php`
- **Impacto:** perda e corrupção de dados.
- **Risco:** alto.
- **Recomendação:** tratar o CRM como fonte externa.
- **Justificativa:** recusar o lead só quando falta o essencial; ajustar o resto, para não perder o contato.
- **Alteração implementada:** sim. Sem `id`, nome ou e-mail válidos o lead é recusado, registrado no log e o comando termina com erro; os demais campos são limpos, cortados ou recebem o padrão.
- **Testes:** `CrmDataTest`.
- **Observações:** `raw_payload` guarda o original, para conferência, e não sai em nenhuma resposta.

### 25. Respostas HTTP e superfície exposta

- **Problema:** sem cabeçalhos de segurança; JSON quebrado no `PUT` respondia 200 sem salvar; erros devolviam HTML, redirecionamento ou o nome da classe; `/` e `/sanctum/csrf-cookie` emitiam cookies sem uso; CORS liberado para qualquer site, sem opção de restringir.
- **Local:** `app/Http/Middleware/`, `app/Exceptions/Handler.php`, `routes/`, `config/`
- **Impacto:** comportamento imprevisível e informação útil a um atacante.
- **Risco:** médio (alto no caso do CORS, ver ponto 19).
- **Recomendação:** responder sempre JSON, recusar o que está malformado e expor só o necessário.
- **Justificativa:** a aplicação é só uma API.
- **Alteração implementada:** sim. Cabeçalhos de segurança e `no-store`; 400 (JSON inválido), 413 (acima de 64 KB), 415 (tipo não suportado); 404 genérico; páginas web removidas; `CORS_ALLOWED_ORIGINS` para restringir.
- **Testes:** `HttpHardeningTest`.
- **Observações:** HSTS e HTTPS ficam no servidor web. Com `APP_DEBUG=true` os erros mostram arquivo e linha: em produção tem de ser `false`.

### 26. A busca não encontrava nomes acentuados

- **Problema:** `?search=joao` não achava "João"; `%` devolvia tudo; `?status=` vazio devolvia nada; `status[]` não era recusado.
- **Local:** `app/Models/Lead.php`, `app/Http/Requests/ListLeadsRequest.php`
- **Impacto:** o comercial conclui que o lead não existe.
- **Risco:** médio.
- **Recomendação:** comparar texto sem acento e tratar curingas como texto.
- **Justificativa:** o SQLite não faz isso sozinho.
- **Alteração implementada:** sim. Coluna `search_text` preenchida por migration e mantida pelo model.
- **Testes:** `LeadInputTest`.
- **Observações:** o `LIKE` com `%` no início não usa índice; com muito volume, usar busca textual (FTS).

### 27. E-mail duplicado por requisições simultâneas

- **Problema:** a unicidade era conferida só na validação, antes de gravar.
- **Local:** `database/migrations/2026_12_07_000003_add_unique_email_to_manual_leads.php`, `app/Exceptions/Handler.php`
- **Impacto:** o mesmo contato cadastrado duas vezes (duplo clique, automação que repete a chamada).
- **Risco:** médio.
- **Recomendação:** garantir no banco.
- **Justificativa:** só o banco enxerga duas gravações ao mesmo tempo.
- **Alteração implementada:** sim. Índice único em `lower(email)` para leads criados pela API; a violação responde 422.
- **Testes:** `LeadConcurrencyTest`.
- **Observações:** não vale para leads do CRM, para nenhum ser perdido por e-mail repetido. Antes de migrar, conferir duplicados: `select lower(email), count(*) from leads where external_id is null and deleted_at is null group by 1 having count(*) > 1`.

### 28. Lead finalizado podia ser reaberto por edição simultânea

- **Problema:** o status era lido, conferido e só depois gravado.
- **Local:** `app/Http/Controllers/LeadController.php`
- **Impacto:** um lead `WON` voltava para o funil, distorcendo os números.
- **Risco:** médio.
- **Recomendação:** pôr a condição no próprio `UPDATE`.
- **Justificativa:** é atômico e não exige trava (o SQLite não tem trava de linha).
- **Alteração implementada:** sim.
- **Testes:** `LeadConcurrencyTest`.
- **Observações:** edições simultâneas dos demais campos continuam valendo a última. Como a edição passou a gravar em dois passos, os dois ficam numa transação: se o segundo falhar, o status volta atrás. As demais escritas são de um comando só, já atômicas; o sync grava lead a lead de propósito, para um erro não desfazer os outros.

## Desempenho e banco

Medido num SQLite à parte, com até 20 mil leads (listagem até 60 mil), contando as consultas de cada operação e lendo o `EXPLAIN QUERY PLAN`. **Não há N+1 na API**: o lead não tem relacionamentos, e cada rota faz de 1 a 4 consultas, qualquer que seja o volume. O resumo com seis consultas do código recebido já era o ponto 14.

### 29. O sync fazia uma busca e uma gravação isolada por lead

- **Problema:** um `SELECT` por lead (o N+1 do sync) e uma transação implícita por gravação.
- **Local:** `app/Console/Commands/SyncLeads.php`
- **Impacto:** sync lento, perto de estourar o intervalo de uma hora conforme a base cresce.
- **Risco:** médio.
- **Recomendação:** buscar e gravar em lotes.
- **Justificativa:** mantém um lead por vez no tratamento de erro.
- **Alteração implementada:** sim. Lotes de 100: uma busca por lote e as gravações numa transação.
- **Testes:** `LeadPerformanceTest`. Medido com 20 mil leads novos: de 40.000 consultas e 279 s para 20.160 e 38 s.
- **Observações:** continua um `UPDATE` por lead, para registrar `synced_at`.

### 30. A listagem completa quebraria com o crescimento da base

- **Problema:** todos os leads eram carregados em memória antes de responder.
- **Local:** `app/Http/Controllers/LeadController.php`
- **Impacto:** erro 500 na rota principal ao passar de pouco mais de 20 mil leads (limite de 128 MB).
- **Risco:** alto.
- **Recomendação:** tornar a paginação obrigatória; enquanto isso, não carregar tudo de uma vez.
- **Justificativa:** limitar a lista quebraria os clientes.
- **Alteração implementada:** sim. Acima de 1.000 leads a mesma resposta é escrita aos poucos.
- **Testes:** `LeadPerformanceTest`. Com 20 mil leads, o pico caiu de 113 MB para 38 MB; com 60 mil, 66 MB.
- **Observações:** o cliente ainda recebe um arquivo enorme; a paginação segue sendo a solução. Enquanto a resposta é escrita, o SQLite segura a leitura.

### 31. Índices, chaves primárias e estrangeiras

- **Problema:** a ordenação por data e a conferência de e-mail varriam a tabela.
- **Local:** `database/migrations/`
- **Impacto:** consultas mais lentas a cada lead novo.
- **Risco:** médio.
- **Recomendação:** indexar o que filtra e ordena.
- **Justificativa:** índice tem custo na gravação; só criei os que uma consulta usa.
- **Alteração implementada:** sim. Índices em `created_at` e em `lower(email)`. Já existiam: PK em `id`, único em `external_id`, e índices em `status` e `source`.
- **Testes:** planos conferidos com `EXPLAIN QUERY PLAN`.
- **Observações:** **não há chave estrangeira porque não há relacionamento** (origem e status são códigos; as origens vivem no CRM). O índice original em `email` ficou sem uso e pode sair. A busca por trecho (`%texto%`) não usa índice; com muito volume, FTS5. Filtrar por status ou origem ainda ordena em memória; um índice composto com `created_at` resolveria se isso pesar.

## Resiliência, logs e carga

Decisões no [ADR 0009](docs/adr/0009-resiliencia-e-logs.md); números em [docs/testes-de-carga.md](docs/testes-de-carga.md).

### 32. Uma falha parcial do CRM interrompia o resto do sync

- **Problema:** uma página com erro encerrava a importação; o limite de requisições (429) não era repetido.
- **Local:** `app/Services/CrmApiClient.php`, `app/Console/Commands/SyncLeads.php`
- **Impacto:** os leads das páginas seguintes esperavam o CRM se acertar.
- **Risco:** médio.
- **Recomendação:** pular a página, registrar e seguir.
- **Justificativa:** um problema local não deve parar o todo.
- **Alteração implementada:** sim. Repete em falha de rede, 5xx e 429; pula a página que continuar falhando; desiste após 3 seguidas; termina com erro se algo ficou para trás.
- **Testes:** `LeadResilienceTest`. Com o CRM simulado desligado, a API continuou lendo e criando leads, e o sync seguinte à volta importou os 230.
- **Observações:** sem a primeira página não há como saber quantas existem, então o sync para.

### 33. Não dava para saber o que aconteceu

- **Problema:** quase nada era registrado, e as linhas não se ligavam a uma requisição.
- **Local:** `app/Http/Middleware/`, controller, sync, `.env.example`
- **Impacto:** investigar um problema dependia de adivinhação.
- **Risco:** médio.
- **Recomendação:** usar o log do Laravel com contexto e níveis.
- **Justificativa:** é o padrão do framework, sem pacote novo.
- **Alteração implementada:** sim. `request_id` em cada linha e no cabeçalho `X-Request-Id`; `sync_id` por execução; escritas por id; chave recusada; início e resumo do sync; canal `daily` (14 dias) e nível `info`.
- **Testes:** `LeadResilienceTest`.
- **Observações:** os logs não levam nome, e-mail, telefone nem a chave. Exceções não tratadas seguem registradas pelo Laravel e podem conter valores de consultas.

### 34. Escritas travavam sob carga

- **Problema:** no modo padrão do SQLite, gravar bloqueia a leitura.
- **Local:** `database/migrations/2026_12_07_000006_enable_sqlite_wal.php`
- **Impacto:** lentidão com uso simultâneo, e a API esperando o sync.
- **Risco:** médio.
- **Recomendação:** ligar o modo WAL.
- **Justificativa:** é a opção indicada para leitura e escrita concorrentes no SQLite.
- **Alteração implementada:** sim.
- **Testes:** carga com k6: de 81 para 154 requisições por segundo; p95 de escrita de 2,73 s para 0,61 s.
- **Observações:** o backup deve usar `sqlite3 .backup` (há arquivos `-wal` ao lado do banco); WAL não funciona em disco de rede.

### 35. Cache sem permissão derruba a API inteira (observado)

- **Problema:** o limite de requisições usa o cache em arquivo; se o usuário do servidor web não puder gravar nele, toda requisição responde 500.
- **Local:** `storage/framework/cache`
- **Impacto:** indisponibilidade total.
- **Risco:** alto, se o deploy rodar comandos com outro usuário.
- **Recomendação:** garantir dono e permissão de `storage/` no deploy, ou usar Redis para o cache.
- **Justificativa:** é configuração de ambiente, não de código.
- **Alteração implementada:** não. Corrigido só no ambiente de carga, onde apareceu.
- **Testes:** observado ao subir o teste de carga.
- **Observações:** entra na lista de conferência do deploy.

### Mudanças de comportamento que os clientes podem notar

- Dados fora do formato agora recebem 422 (antes eram aceitos ou apagados em silêncio). Um cliente que reenvie o lead inteiro com um dado antigo inválido também receberá 422.
- `per_page` acima de 100 recebe 422.
- `/api/user`, `/` e `/sanctum/csrf-cookie` deixaram de existir.
- `page` e `per_page`, antes ignorados, passam a paginar a resposta.
- Em `/api/leads/abc` (id não numérico) o 404 traz `{"message":"Recurso não encontrado"}`.
- `POST` e `PUT` com `Content-Type` diferente de JSON ou formulário recebem 415.

## O que eu faria com mais tempo

1. Validar a sincronização contra o CRM real (volume, lentidão, dados incompletos, limite de requisições).
2. Alerta quando o sync falhar ou ficar tempo demais sem importar. Quando o volume justificar, levar o sync para um job em fila (Redis), com reprocessamento do que falhar. Se o CRM puder avisar mudanças por webhook, receber o lead na hora em vez de consultar de hora em hora.
3. Atualizar Symfony, PHP e Laravel ([ADR 0007](docs/adr/0007-dependencias-vulneraveis.md)).
4. Autenticação por cliente, com registro de quem alterou cada lead.
5. Guardar o histórico de status e, a partir dele, medir a conversão do funil por origem.
6. Anonimização para pedidos de exclusão (LGPD).
7. Tornar a paginação obrigatória, ou criar uma `/api/v2` com erros padronizados.
8. Índice único de e-mail também para os leads do CRM, depois de o time definir se o e-mail pode se repetir.

## Dúvidas para o time

1. A API fica acessível fora da rede interna? A leitura sem chave é intencional?
2. Qual a versão do PHP em produção?
3. Quem consome a API, e algum cliente rejeita campos novos ou depende de `/api/user`?
4. Quando o CRM muda nome, e-mail ou telefone, ele deve sobrescrever o que o comercial corrigiu? Hoje sobrescreve.
5. Lead apagado no CRM deve ser removido aqui? A API documentada não informa exclusões.
6. Um lead cadastrado pela API e depois recebido do CRM deve ser unificado por e-mail?
7. O mesmo e-mail pode ter mais de um lead (interesses diferentes)?
8. Há prazo de retenção para os dados dos leads?

## Sobre o uso de IA

Usei o Claude Code como apoio na análise, na escrita do código e da documentação; os commits registram a coautoria. As prioridades e o escopo foram decididos por mim, e as correções de comportamento têm testes escritos antes delas.
