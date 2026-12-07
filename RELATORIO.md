# Relatório da revisão técnica

## Resumo

A prioridade foi: **segurança**, depois **não perder leads**, depois **regras de negócio**. Tudo sem quebrar quem já consome a API e sem contrariar o README.

**Antes e depois**, medido com as ferramentas que o próprio projeto já trazia:

| O que foi medido | Antes | Depois | O que isso significa |
|---|---|---|---|
| Leads importados do CRM (simulado, com 230 leads) | 100 | 230 | Antes, todo lead além do centésimo se perdia sem aviso (ponto 5). |
| Testes automatizados (`composer test`) | 20 | 99 | Cada correção tem um teste que prova o comportamento e impede que o problema volte. |
| Erros na análise estática (`composer analyse`) | 14 | 0 | A ferramenta que lê o código procurando erros de tipo e chamadas inválidas não acusa mais nada. |
| Arquivos fora do padrão de formatação (`composer lint`) | 10 | 0 | Todo o código segue o padrão de estilo do Laravel. |
| Alertas de segurança nas bibliotecas (`composer audit`) | 51 | 51 | Não atualizei por não saber como a aplicação é publicada; o risco e o caminho estão no ponto 18. |

**Os pontos mais graves**, todos corrigidos:

| Ponto | O que acontecia |
|---|---|
| 1 | Sem `APP_API_KEY` configurada, qualquer pessoa alterava e apagava leads |
| 5 | Só os 100 primeiros leads do CRM eram importados, sem aviso |
| 6 | Com o CRM fora do ar, a sincronização dizia que tinha dado certo |
| 9 | A busca anulava os filtros de status e origem |
| 23 | As datas importadas ficavam com 3 horas de diferença |
| 24 | A sincronização gravava qualquer dado do CRM, e podia sobrescrever um lead cadastrado pela API |
| 30 | A listagem completa cairia com a base grande |

Os principais riscos que **mantive**, com o motivo: leitura dos leads sem chave (ponto 19) e bibliotecas com alertas de segurança (ponto 18).

**Como ler:** cada ponto explica o problema com o contexto, onde está, o que causa, o risco, o que recomendo e por quê, o que foi feito e como foi testado. "Mantido" significa que analisei e decidi não mudar, com o motivo. A numeração segue a ordem em que os pontos foram analisados.

Como rodar: [docs/ambiente.md](docs/ambiente.md). Decisões: [docs/adr](docs/adr). Escopo: [docs/prd](docs/prd/0001-revisao-tecnica.md).

**Antes de publicar em produção:** rodar as sete migrations novas (conferindo `external_id` e e-mail duplicados, pontos 8 e 27), usar `APP_DEBUG=false`, restringir `CORS_ALLOWED_ORIGINS`, garantir `APP_API_KEY` configurada, permissão de escrita do servidor web em `storage/` e no banco e confirmar que o cron executa `schedule:run`.

**Como foi validado:** testes automatizados (99), teste de carga com [k6](https://k6.io) (seção "Resiliência, logs e carga"), ataques manuais à API em execução e conferência do código contra as listas da OWASP para [Laravel](https://cheatsheetseries.owasp.org/cheatsheets/Laravel_Cheat_Sheet.html) e [APIs](https://owasp.org/API-Security/editions/2023/en/0x11-t10/).

O CRM real não estava acessível: a sincronização foi validada contra um CRM simulado a partir do README ([ADR 0001](docs/adr/0001-crm-simulado.md)).

## Segurança

### 1. Sem chave configurada, qualquer pessoa podia alterar os leads

- **Problema:** Criar, editar e apagar leads exige uma chave secreta no cabeçalho `X-Api-Key`. O código comparava a chave recebida com a configurada em `APP_API_KEY` usando `!=`. Se a variável não estivesse preenchida no servidor e o pedido viesse sem chave, os dois lados eram vazios, a comparação os considerava iguais e o pedido passava.
- **Local:** `app/Http/Middleware/CheckApiKey.php`
- **Impacto:** Um simples esquecimento no `.env` deixaria qualquer pessoa que alcançasse a API criar, alterar e apagar leads.
- **Risco:** Crítico.
- **Recomendação:** Recusar toda escrita quando não houver chave configurada e comparar segredos com `hash_equals`.
- **Justificativa:** Um erro de configuração deve fechar o acesso, nunca abrir. `hash_equals` leva o mesmo tempo para acertar ou errar, o que impede descobrir a chave medindo o tempo de resposta.
- **Alteração implementada:** Sim.
- **Testes:** Chave não configurada (nula ou vazia) recusa a escrita; chave errada recusa.
- **Observações:** Continua sendo uma única chave para todos os clientes (ver ponto 20).

### 2. O pedido podia gravar qualquer coluna da tabela (atribuição em massa)

- **Problema:** Ao criar ou editar um lead, tudo o que vinha no pedido era gravado no banco, inclusive colunas internas que só o sistema deveria preencher. O model não limitava os campos (`$guarded = []`) e o controller usava `$request->all()`.
- **Local:** `app/Models/Lead.php`, `app/Http/Controllers/LeadController.php`
- **Impacto:** Quem tivesse a chave poderia, por exemplo, enviar um `external_id` (o número do lead no CRM) e fazer a próxima sincronização sobrescrever o lead errado, ou falsificar datas.
- **Risco:** Alto.
- **Recomendação:** Gravar apenas os dados que passaram pela validação e declarar no model quais campos são do lead (`$fillable`).
- **Justificativa:** São duas barreiras nativas do Laravel: se uma falhar, a outra segura.
- **Alteração implementada:** Sim. Só o sync grava as colunas internas.
- **Testes:** Colunas internas enviadas na criação e na edição são ignoradas.
- **Observações:** Nenhuma.

### 3. Era possível criar lead com status que não existe

- **Problema:** O README define o funil `NEW → CONTACTED → QUALIFIED → PROPOSAL → WON` ou `LOST`. Na criação, o sistema aceitava qualquer texto como status.
- **Local:** `app/Http/Requests/StoreLeadRequest.php`
- **Impacto:** Um lead com status inventado não aparece em nenhum filtro nem no resumo: na prática, o comercial o perde de vista.
- **Risco:** Médio.
- **Recomendação:** Aceitar só os status do funil e usar `NEW` quando nenhum for informado.
- **Justificativa:** É a regra descrita no README.
- **Alteração implementada:** Sim. `source` e `status` também precisam ser texto, para contornar um alerta de segurança do Laravel 9 na validação de lista (`Rule::in`).
- **Testes:** Status inválido é recusado (422); status omitido ou vazio vira `NEW`.
- **Observações:** Leads antigos com status inválido não foram alterados; vale consultar a base de produção.

### 4. A API devolvia o dado bruto recebido do CRM

- **Problema:** A sincronização guarda, em uma coluna interna (`raw_payload`), uma cópia de tudo o que o CRM enviou sobre cada lead. Essa coluna saía nas respostas da API.
- **Local:** `app/Models/Lead.php`
- **Impacto:** Qualquer informação nova que o CRM passasse a enviar, mesmo sensível, apareceria para quem consultasse a API.
- **Risco:** Médio.
- **Recomendação:** Esconder a coluna das respostas.
- **Justificativa:** Esconder no model (`$hidden`) resolve em todas as rotas sem mudar o restante do formato.
- **Alteração implementada:** Sim.
- **Testes:** A coluna não aparece na listagem, no detalhe nem na edição.
- **Observações:** A data da última sincronização (`synced_at`) continua saindo, porque algum cliente pode usá-la.

## Sincronização com o CRM

### 5. Só os 100 primeiros leads do CRM eram importados

- **Problema:** O CRM entrega os leads em páginas de no máximo 100. O sistema pedia apenas a primeira página e dava o trabalho por encerrado.
- **Local:** `app/Services/CrmApiClient.php`
- **Impacto:** Do centésimo primeiro em diante, os leads nunca chegavam ao time comercial, sem nenhum aviso.
- **Risco:** Crítico: perda silenciosa de oportunidades de venda.
- **Recomendação:** Percorrer todas as páginas.
- **Justificativa:** É como o README descreve a API do CRM.
- **Alteração implementada:** Sim.
- **Testes:** Três páginas resultam em todos os leads. No CRM simulado, a importação passou de 100 para 230.
- **Observações:** Não foi testado contra o CRM real.

### 6. Quando o CRM falhava, o sistema dizia que deu tudo certo

- **Problema:** Se o CRM estivesse fora do ar ou recusasse o token, a sincronização tratava a resposta como "nenhum lead" e terminava com sucesso. Também não havia limite de tempo de espera.
- **Local:** `app/Services/CrmApiClient.php`, `app/Console/Commands/SyncLeads.php`
- **Impacto:** A importação podia ficar dias parada sem ninguém perceber.
- **Risco:** Alto.
- **Recomendação:** Definir tempo limite, tentar de novo em falhas passageiras, registrar o erro no log e terminar o comando com falha.
- **Justificativa:** A sincronização roda sozinha, de hora em hora: se a falha não aparecer, ninguém a vê.
- **Alteração implementada:** Sim. Um lead com problema não interrompe os demais, e o log não leva dados pessoais.
- **Testes:** CRM fora do ar, token inválido (sem insistir), resposta sem a lista, falha passageira recuperada e lead inválido no meio.
- **Observações:** Um teste original exigia sucesso com o CRM fora; ele foi invertido de propósito. Falta um alerta automático em produção.

### 7. Lead apagado voltava na sincronização seguinte

- **Problema:** Ao apagar um lead, ele era removido do banco. Como continuava existindo no CRM, a sincronização seguinte o criava de novo.
- **Local:** `app/Models/Lead.php`, `app/Console/Commands/SyncLeads.php`
- **Impacto:** Na prática, não era possível apagar um lead.
- **Risco:** Médio.
- **Recomendação:** Marcar o lead como removido em vez de apagá-lo (*soft delete*) e fazer a sincronização ignorar os removidos.
- **Justificativa:** O sistema precisa lembrar que o lead foi removido. De quebra, o histórico fica disponível para análise.
- **Alteração implementada:** Sim. O e-mail de um lead removido pode ser cadastrado novamente.
- **Testes:** Lead removido não volta, some da API e continua no banco.
- **Observações:** Isso não atende um pedido de exclusão pela LGPD, que exigiria apagar ou anonimizar os dados pessoais.

### 8. Nada impedia o mesmo lead do CRM de ser gravado duas vezes

- **Problema:** O `external_id` é o número do lead no CRM e deveria ser único, mas o banco não garantia isso. Além disso, uma sincronização podia começar antes de a anterior terminar.
- **Local:** `database/migrations`, `app/Console/Kernel.php`
- **Impacto:** Leads duplicados e consultas cada vez mais lentas.
- **Risco:** Médio.
- **Recomendação:** Índice único em `external_id`, índice em `source` (usado como filtro) e impedir execuções simultâneas (`withoutOverlapping`).
- **Justificativa:** Uma regra garantida pelo banco vale mesmo que o código falhe.
- **Alteração implementada:** Sim, em migrations novas, sem alterar as antigas.
- **Testes:** O banco recusa `external_id` repetido; migrations aplicadas, revertidas e reaplicadas.
- **Observações:** Antes de publicar, conferir se a base atual já tem duplicados. O agendamento só funciona se o servidor executar `schedule:run`. Um lead cadastrado pela API e depois recebido do CRM com o mesmo e-mail vira dois registros (dúvida 6).

## Regras de negócio e API

### 9. A busca ignorava os filtros de status e origem

- **Problema:** A listagem permite filtrar por status e origem e também buscar por texto. Quando havia busca, as condições se misturavam no banco e os filtros deixavam de valer.
- **Local:** `app/Http/Controllers/LeadController.php`, `app/Models/Lead.php`
- **Impacto:** Quem pedisse "leads qualificados chamados Silva" recebia leads de qualquer status, e podia agir sobre o lead errado.
- **Risco:** Alto.
- **Recomendação:** Agrupar as condições da busca entre parênteses.
- **Justificativa:** O README diz que os filtros podem ser combinados.
- **Alteração implementada:** Sim.
- **Testes:** Os três filtros combinados; busca enviada em formato inválido é recusada.
- **Observações:** Ver também o ponto 26 (acentos).

### 10. Não dava para editar um lead ganho ou perdido

- **Problema:** A regra é não permitir mudar o status de um lead finalizado (`WON` ou `LOST`). O código bloqueava qualquer edição, mesmo que o status nem fosse enviado.
- **Local:** `app/Http/Controllers/LeadController.php`
- **Impacto:** O comercial não conseguia anotar uma observação ou corrigir um telefone depois do fechamento.
- **Risco:** Médio.
- **Recomendação:** Bloquear apenas a troca de status.
- **Justificativa:** É o que a regra pretende proteger.
- **Alteração implementada:** Sim.
- **Testes:** Edita observação, aceita reenvio do mesmo status e recusa status diferente.
- **Observações:** O código de erro 400 foi mantido, para não afetar quem já o trata (o usual seria 422).

### 11. Salvar um lead sem mudar o e-mail dava erro

- **Problema:** O e-mail não pode se repetir. Na edição, o sistema não descontava o próprio lead e acusava que o e-mail dele "já estava em uso".
- **Local:** `app/Http/Requests/LeadRequest.php`, `app/Http/Requests/UpdateLeadRequest.php`
- **Impacto:** Sistemas que enviam o lead completo ao salvar recebiam erro sempre.
- **Risco:** Médio.
- **Recomendação:** Ignorar o próprio lead na conferência.
- **Justificativa:** Correção direta, sem efeito colateral.
- **Alteração implementada:** Sim.
- **Testes:** O próprio e-mail é aceito; o de outro lead é recusado.
- **Observações:** A garantia no banco veio depois (ponto 27).

### 12. Se o CRM caísse, ninguém conseguia cadastrar lead

- **Problema:** As origens válidas (site, Instagram etc.) são cadastradas no CRM. A cada novo lead, o sistema as consultava lá; com o CRM fora, todo cadastro era recusado. Já a edição aceitava qualquer origem.
- **Local:** `app/Services/CrmApiClient.php`, `app/Http/Requests/`
- **Impacto:** A indisponibilidade de outro sistema parava o nosso cadastro.
- **Risco:** Alto.
- **Recomendação:** Guardar a lista em cache, com a última lista conhecida como reserva, e validar a origem também na edição.
- **Justificativa:** As origens mudam pouco; não vale depender do CRM a cada cadastro.
- **Alteração implementada:** Sim. Sem nenhuma lista conhecida, vale a do README.
- **Testes:** CRM fora, uso do cache, última lista conhecida e origem atual preservada na edição.
- **Observações:** Uma origem nova no CRM leva até 1 hora para ser aceita.

### 13. A listagem devolvia todos os leads de uma vez

- **Problema:** `GET /api/leads` não tinha paginação: quanto mais leads, maior e mais lenta a resposta.
- **Local:** `app/Http/Controllers/LeadController.php`
- **Impacto:** Consumo de memória e tempo crescentes.
- **Risco:** Médio, aumentando com o tempo.
- **Recomendação:** Paginar.
- **Justificativa:** Fiz a paginação **opcional**: o dashboard e as automações já recebem a lista inteira, e limitar por padrão faria com que mostrassem dados incompletos sem perceber.
- **Alteração implementada:** Sim: parâmetros `page` e `per_page` (até 100).
- **Testes:** Sem os parâmetros a resposta é a de antes; com eles, o total geral é preservado e os limites valem.
- **Observações:** Quem não paginar continua recebendo tudo (ver ponto 30).

### 14. O resumo por status fazia seis consultas ao banco

- **Problema:** A listagem mostra quantos leads há em cada status. Para isso, o código fazia uma contagem separada para cada um dos seis status, a cada chamada.
- **Local:** `app/Http/Controllers/LeadController.php`
- **Impacto:** Trabalho desnecessário para o banco.
- **Risco:** Baixo.
- **Recomendação:** Contar tudo em uma só consulta agrupada (`GROUP BY`).
- **Justificativa:** Mesmo resultado com um sexto das consultas.
- **Alteração implementada:** Sim.
- **Testes:** Contagem correta com uma consulta.
- **Observações:** Nenhuma.

### 15. As mensagens de erro não seguem um padrão (mantido)

- **Problema:** Algumas rotas respondem erros no campo `message`, outras em `error`; há textos em português e em inglês.
- **Local:** `app/Http/Controllers/LeadController.php`
- **Impacto:** Quem consome a API precisa tratar formatos diferentes.
- **Risco:** Baixo.
- **Recomendação:** Padronizar em uma próxima versão da API.
- **Justificativa:** **Eu manteria por enquanto:** mudar agora quebraria quem já lê o formato atual, e o ganho é só de organização.
- **Alteração implementada:** Não.
- **Testes:** Não se aplica.
- **Observações:** Combinar antes com os times que consomem a API.

## Limpeza, plataforma e acesso

### 16. "Sem telefone" era gravado como texto vazio

- **Problema:** Quando o telefone não era informado, o sistema gravava um texto vazio (`""`) em vez de "sem valor" (`NULL`).
- **Local:** `app/Models/Lead.php`
- **Impacto:** "Sem telefone" existia de duas formas no banco, o que atrapalha consultas e relatórios; o PHP também emitia aviso de uso obsoleto.
- **Risco:** Baixo.
- **Recomendação:** Gravar `NULL` e converter os registros antigos.
- **Justificativa:** Corrigir só o código deixaria a base antiga inconsistente.
- **Alteração implementada:** Sim. Uma migration converte os vazios antigos de telefone, empresa e observações, sem alterar a data de atualização.
- **Testes:** Telefone ausente fica nulo; a migration não mexe em dados preenchidos.
- **Observações:** A migration não tem volta, porque vazio e nulo significavam a mesma coisa.

### 17. Pacote abandonado e rota de exemplo sobrando

- **Problema:** O projeto usava um pacote de CORS (regra que define quais sites podem chamar a API pelo navegador) que não recebe mais manutenção, e mantinha a rota `/api/user`, que vem no modelo inicial do Laravel e não é usada.
- **Local:** `app/Http/Kernel.php`, `routes/api.php`
- **Impacto:** Código de terceiros sem correções e uma porta a mais sem necessidade.
- **Risco:** Baixo.
- **Recomendação:** Usar o CORS que já vem no Laravel e remover a rota.
- **Justificativa:** Mesma configuração, com menos dependências.
- **Alteração implementada:** Sim.
- **Testes:** Suíte completa; cabeçalho de CORS conferido.
- **Observações:** Se algum cliente usava `/api/user`, ela deixou de existir (dúvida 3).

### 18. Bibliotecas com vulnerabilidades conhecidas (decidi não atualizar agora)

- **Problema:** O comando `composer audit` lista falhas de segurança publicadas nas bibliotecas usadas pelo projeto. No código recebido são 51 alertas em 8 pacotes, e o Laravel 9 não recebe mais correções.
- **Local:** `composer.json`, `composer.lock`
- **Impacto:** A aplicação pode ser atacada por falhas já públicas. Parte delas não nos atinge (ver Observações).
- **Risco:** Alto.
- **Recomendação:** Em duas etapas. (1) Atualizar os componentes Symfony (`composer update "symfony/*" --with-dependencies`): medi em uma cópia e os alertas caem de **51 para 29**, todos do Laravel. (2) Atualizar o Laravel para uma versão com suporte, uma versão por vez, apoiado nos testes.
- **Justificativa:** **Decisão consciente de não atualizar.** O projeto chegou sem Dockerfile e sem informação sobre como é publicado em produção. A etapa 1 passa a exigir **PHP 8.2** (hoje o projeto aceita a partir do 8.0). O ambiente Docker que criei já usa 8.2, mas ele é só para desenvolvimento: não sei se a produção usa essa versão. Atualizar sem saber poderia impedir a instalação no servidor. Se o time confirmar PHP 8.2, a mudança é pequena.
- **Alteração implementada:** Não.
- **Testes:** Não se aplica. A etapa 1 foi apenas simulada para medir os alertas; não rodei a suíte com ela.
- **Observações:** Alertas do Laravel que tocam esta API e o código já contorna: validação de lista frouxa, injeção de quebra de linha e lentidão na validação de e-mail, e atribuição em massa. Os de Blade, links assinados, upload e PostgreSQL são de recursos que não usamos. **Não** estão contornados: o de negação de serviço por JSON malicioso e, no Symfony, um de lentidão ao ler cabeçalhos. O pacote `nunomaduro/larastan` mudou de nome para `larastan/larastan`.

### 19. Qualquer pessoa que alcance a API consegue ler os leads (mantido)

- **Problema:** As consultas (`GET /api/leads` e `GET /api/leads/{id}`) não pedem chave. Elas devolvem nome, e-mail e telefone.
- **Local:** `routes/api.php`
- **Impacto:** Exposição de dados pessoais, com implicação de LGPD. Como o CORS está liberado para qualquer site, uma página maliciosa aberta por um funcionário dentro da rede interna também conseguiria ler os leads.
- **Risco:** Alto.
- **Recomendação:** Exigir autenticação na leitura, ou garantir que só a rede interna alcance a API; e restringir o CORS ao endereço do dashboard.
- **Justificativa:** **Mantive** porque o README define que a leitura não exige chave e há clientes que dependem disso. Mudar sem combinar derrubaria o dashboard.
- **Alteração implementada:** Em parte: a leitura continua aberta; criei a variável `CORS_ALLOWED_ORIGINS` para restringir os sites, sem mudar o padrão.
- **Testes:** O teste confirma que o CORS pode ser restringido.
- **Observações:** É a primeira pergunta que eu levaria ao time. Configurar o CORS é o passo mais urgente.

### 20. Outros pontos observados (não alterados)

Itens que merecem conversa com o time antes de qualquer mudança:

- **Não há usuários nem permissões.** A chave `X-Api-Key` é uma senha única compartilhada: prova que o cliente a conhece, não quem ele é. Quem a tem cria, edita e apaga qualquer lead; não dá para revogar um cliente só nem saber quem alterou o quê. O Sanctum (recurso do Laravel para um token por cliente, com permissões) está instalado, mas sem uso; adotá-lo mudaria o que o README define.
- **Rotas de depuração.** As rotas `_ignition/*` vêm de um pacote de desenvolvimento. Respondem "não encontrado" com `APP_DEBUG=false` e não são instaladas com `composer install --no-dev`: publicar sempre assim.
- **Histórico do funil.** Não se guarda quando cada lead mudou de status, o que impede medir a conversão.
- **Saltos no funil.** É possível ir de `NEW` direto para `WON`. Eu manteria até o time definir a regra.
- **Limite de pedidos.** São 60 por minuto por endereço IP (ajustável em `API_RATE_LIMIT`). Atrás de um proxy mal configurado (`TrustProxies`), todos os clientes dividiriam o mesmo limite.

## Endurecimento da entrada, do sync e das respostas

Segunda passada, atacando a API em execução. Detalhes no [ADR 0005](docs/adr/0005-entrada-de-dados.md).

### 21. O sistema gravava código malicioso e lixo nos campos de texto

- **Problema:** Nome, empresa e observações aceitavam trechos de programação (`<script>`, `<img onerror>`), fórmulas de planilha (`=HYPERLINK(...)`) e caracteres invisíveis. A edição não limitava o tamanho: era possível gravar 2 MB nas observações.
- **Local:** `app/Support/`, `app/Http/Requests/`
- **Impacto:** Se uma tela exibisse o lead sem tratamento, o código rodaria no navegador do vendedor (ataque XSS). Uma exportação aberta no Excel executaria a fórmula. A base acumularia lixo.
- **Risco:** Alto.
- **Recomendação:** Limpar os caracteres invisíveis, recusar o que não é dado de lead e aplicar as mesmas regras na criação e na edição.
- **Justificativa:** A proteção principal contra XSS é **tratar o texto na hora de exibir**, o que cabe a quem mostra os dados (recomendação da OWASP). Filtrar na entrada é uma segunda camada, não substitui a primeira.
- **Alteração implementada:** Sim. Nome e empresa não aceitam `<`, `>` nem começo de fórmula; observações não aceitam marcação (mas aceitam "< 5 mil" e "<3"), até 5.000 caracteres.
- **Testes:** `LeadInputTest`: ataques na criação e na edição, e textos legítimos com acento, apóstrofo e `&`.
- **Observações:** O dashboard continua precisando tratar a exibição. Leads já gravados não são reescritos.

### 22. E-mail e telefone aceitavam valores sem sentido

- **Problema:** Telefone `"abc"` era aceito e apagava o número, porque o sistema descartava as letras. E-mails como `a@b` passavam, e o mesmo e-mail entrava duas vezes mudando maiúsculas.
- **Local:** `app/Support/LeadRules.php`, `app/Http/Requests/LeadRequest.php`
- **Impacto:** Perda do contato e leads duplicados.
- **Risco:** Médio.
- **Recomendação:** Validar o formato e comparar e-mails sem diferenciar maiúsculas.
- **Justificativa:** Contato é o dado que o comercial usa para vender.
- **Alteração implementada:** Sim. Telefone com 8 a 15 dígitos; e-mail com formato válido, até 254 caracteres.
- **Testes:** `LeadInputTest`.
- **Observações:** Um cliente que reenvie um dado antigo fora do formato receberá erro 422.

### 23. As datas vindas do CRM ficavam com 3 horas de diferença

- **Problema:** O CRM informa as datas no horário universal (UTC) e a aplicação trabalha no horário de São Paulo. A hora era gravada sem conversão.
- **Local:** `app/Services/CrmLeadSanitizer.php`
- **Impacto:** Ordenação e relatórios por data errados, inclusive com leads caindo no dia errado.
- **Risco:** Alto.
- **Recomendação:** Converter para o fuso da aplicação na importação.
- **Justificativa:** O momento registrado precisa ser o mesmo que o CRM informou.
- **Alteração implementada:** Sim.
- **Testes:** `CrmDataTest`.
- **Observações:** A próxima sincronização corrige os leads já importados (a data de atualização deles muda uma vez). Não percebi este ponto na primeira revisão.

### 24. A sincronização gravava qualquer coisa que o CRM enviasse

- **Problema:** Os dados do CRM não eram conferidos. Um item sem número (`id`) podia sobrescrever um lead cadastrado pela API; eram aceitos nome vazio, status inexistente e datas como "tomorrow". A data de atualização mudava a cada sincronização, mesmo sem mudança.
- **Local:** `app/Services/CrmLeadSanitizer.php`, `app/Console/Commands/SyncLeads.php`, `app/Services/CrmApiClient.php`
- **Impacto:** Perda e corrupção de dados.
- **Risco:** Alto.
- **Recomendação:** Tratar o CRM como qualquer fonte externa: conferir antes de gravar.
- **Justificativa:** Recusar o lead só quando falta o essencial (número, nome ou e-mail); nos demais campos, ajustar, para não perder o contato.
- **Alteração implementada:** Sim. O lead recusado é registrado no log e o comando termina com falha.
- **Testes:** `CrmDataTest`.
- **Observações:** A cópia original recebida fica guardada para conferência e não sai na API.

### 25. A API respondia de forma imprevisível e expunha mais que o necessário

- **Problema:** Um JSON quebrado na edição respondia "sucesso" sem salvar nada; alguns erros devolviam página HTML ou nomes internos do código; faltavam os cabeçalhos de segurança; existiam páginas web sem uso que criavam cookies.
- **Local:** `app/Http/Middleware/`, `app/Exceptions/Handler.php`, `routes/`, `config/`
- **Impacto:** O cliente acha que salvou quando não salvou, e um atacante obtém pistas sobre o sistema.
- **Risco:** Médio.
- **Recomendação:** Responder sempre em JSON, recusar pedidos malformados e expor só as rotas da API.
- **Justificativa:** A aplicação é apenas uma API.
- **Alteração implementada:** Sim. Cabeçalhos de segurança; erro 400 para JSON inválido, 413 para pedido acima de 64 KB e 415 para formato não suportado; "não encontrado" sem detalhes internos.
- **Testes:** `HttpHardeningTest`.
- **Observações:** HTTPS e HSTS se configuram no servidor web. Em produção, `APP_DEBUG` precisa ser `false`, senão os erros mostram arquivos e linhas do código (o `.env.example` agora já vem assim).

### 26. A busca não encontrava nomes com acento

- **Problema:** Buscar `joao` não encontrava "João". Buscar `%` devolvia todos os leads, e um filtro vazio (`?status=`) não devolvia nenhum.
- **Local:** `app/Models/Lead.php`, `app/Http/Requests/ListLeadsRequest.php`
- **Impacto:** O vendedor conclui que o lead não existe e pode cadastrá-lo de novo.
- **Risco:** Médio.
- **Recomendação:** Comparar os textos sem acento e tratar `%` e `_` como texto comum.
- **Justificativa:** O banco usado (SQLite) não ignora acentos sozinho.
- **Alteração implementada:** Sim. Uma coluna interna guarda nome, e-mail e empresa sem acentos, preenchida também para os leads antigos.
- **Testes:** `LeadInputTest`.
- **Observações:** Com base muito grande, o próximo passo é a busca textual do SQLite (FTS5).

### 27. Dois pedidos ao mesmo tempo duplicavam o lead

- **Problema:** O sistema perguntava "esse e-mail já existe?" e só depois gravava. Dois pedidos simultâneos (um duplo clique, uma automação que repete a chamada) ouviam "não existe" ao mesmo tempo.
- **Local:** `database/migrations/2026_12_07_000003_add_unique_email_to_manual_leads.php`, `app/Exceptions/Handler.php`
- **Impacto:** O mesmo contato cadastrado duas vezes.
- **Risco:** Médio.
- **Recomendação:** Garantir a regra no próprio banco.
- **Justificativa:** Só o banco enxerga duas gravações acontecendo ao mesmo tempo.
- **Alteração implementada:** Sim. Índice único de e-mail para leads criados pela API; o segundo pedido recebe a mesma mensagem de e-mail repetido (422).
- **Testes:** `LeadConcurrencyTest`.
- **Observações:** Não vale para leads do CRM, para nenhum ser perdido por e-mail repetido. Antes de publicar, procurar duplicados: `select lower(email), count(*) from leads where external_id is null and deleted_at is null group by 1 having count(*) > 1`.

### 28. Um lead finalizado podia ser reaberto por edições simultâneas

- **Problema:** O sistema lia o status, conferia se o lead estava finalizado e só depois gravava. Se outra pessoa fechasse o lead nesse intervalo, a gravação o reabria.
- **Local:** `app/Http/Controllers/LeadController.php`
- **Impacto:** Venda ganha voltando para o funil e números distorcidos.
- **Risco:** Médio.
- **Recomendação:** Conferir e gravar em um único comando no banco, e agrupar a edição em uma transação (tudo é salvo, ou nada).
- **Justificativa:** A conferência e a gravação deixam de ter intervalo entre si. Como a edição passou a ter dois passos, a transação impede que fique salva pela metade.
- **Alteração implementada:** Sim.
- **Testes:** `LeadConcurrencyTest`.
- **Observações:** Nas edições simultâneas dos demais campos, vale a última. As outras escritas são um comando só e já são completas ou nulas.

## Desempenho e banco

Medido num SQLite à parte, com até 20 mil leads (listagem até 60 mil), contando as consultas de cada operação e lendo o `EXPLAIN QUERY PLAN`. **Não há N+1 na API**: o lead não tem relacionamentos, e cada rota faz de 1 a 4 consultas, qualquer que seja o volume. O resumo com seis consultas do código recebido já era o ponto 14.

### 29. A sincronização fazia uma consulta ao banco para cada lead

- **Problema:** Para saber se cada lead já existia, o sistema consultava o banco um a um (problema conhecido como N+1) e gravava cada um isoladamente.
- **Local:** `app/Console/Commands/SyncLeads.php`
- **Impacto:** Sincronização cada vez mais lenta conforme a base cresce.
- **Risco:** Médio.
- **Recomendação:** Consultar e gravar em lotes.
- **Justificativa:** Reduz o trabalho do banco sem perder o tratamento de erro lead a lead.
- **Alteração implementada:** Sim: lotes de 100, com uma consulta e uma transação por lote.
- **Testes:** `LeadPerformanceTest`. Com 20 mil leads novos, na minha máquina: de 40.000 consultas e 279 s para 20.160 consultas e 38 s.
- **Observações:** Continua uma gravação por lead, para registrar quando foi sincronizado.

### 30. A listagem completa falharia com a base grande

- **Problema:** Quem pede todos os leads fazia o sistema carregar a base inteira na memória antes de responder, e o PHP tem um limite de memória por requisição (128 MB).
- **Local:** `app/Http/Controllers/LeadController.php`
- **Impacto:** A rota principal passaria a responder erro 500 em pouco mais de 20 mil leads (estimativa pela medição).
- **Risco:** Alto.
- **Recomendação:** Tornar a paginação obrigatória no futuro; até lá, não carregar tudo de uma vez.
- **Justificativa:** Limitar a lista agora quebraria os clientes atuais.
- **Alteração implementada:** Sim: acima de 1.000 leads, a mesma resposta é enviada aos poucos (*streaming*).
- **Testes:** `LeadPerformanceTest`. Com 20 mil leads, o pico de memória caiu de 113 MB para 38 MB; com 60 mil, ficou em 66 MB.
- **Observações:** O cliente ainda recebe uma resposta enorme. Uma falha no meio do envio chega como JSON incompleto.

### 31. Faltavam índices para a ordenação e a busca por e-mail

- **Problema:** Índice é o que permite ao banco achar dados sem ler a tabela inteira. A listagem (ordenada por data) e a conferência de e-mail liam tudo.
- **Local:** `database/migrations/`
- **Impacto:** Consultas mais lentas a cada lead novo.
- **Risco:** Médio.
- **Recomendação:** Criar índices para o que é filtrado ou ordenado.
- **Justificativa:** Índice também custa na gravação, por isso criei só os que alguma consulta usa.
- **Alteração implementada:** Sim: índices em `created_at` e em `lower(email)`. Já existiam a chave primária (`id`), o único de `external_id` e os de `status` e `source`.
- **Testes:** Conferido com o plano de execução do banco (`EXPLAIN QUERY PLAN`).
- **Observações:** Não há chave estrangeira porque as tabelas não se relacionam (status e origem são códigos, e as origens vivem no CRM). O índice antigo de `email` ficou sem uso e pode sair.

## Resiliência, logs e carga

Decisões no [ADR 0009](docs/adr/0009-resiliencia-e-logs.md).

### Teste de carga com k6

Os testes automatizados mostram que cada regra funciona; não mostram como a API se comporta com muita gente usando ao mesmo tempo. Para isso usei o **k6**, ferramenta de mercado para teste de carga, contra um servidor Apache separado (o servidor de desenvolvimento do PHP não serve para medir), com 5.000 leads.

O roteiro ([tests/load/api.js](tests/load/api.js)) mistura 75% de consultas, 15% de cadastros com edição e remoção, e 10% de pedidos hostis (JSON quebrado, código malicioso, corpo gigante, chave errada). A rodada falha se houver qualquer erro 500, qualquer resposta diferente da esperada, ou se 95% dos pedidos (p95) passarem de 1 s na leitura ou 2 s na escrita.

| Cenário (90 s cada) | Pedidos | Por segundo | p95 leitura | p95 escrita | Erros 500 |
|---|---|---|---|---|---|
| 50 usuários, antes do ponto 34 | 7.280 | 81 | 1,47 s | 2,73 s | 0 |
| 50 usuários, depois do ponto 34 | 13.900 | 154 | 0,26 s | 0,61 s | 0 |
| 200 usuários | 18.647 | 175 | 1,37 s | 3,86 s | 0 |

**O que o teste mostrou:**

- Nenhum erro 500 e nenhuma resposta errada, inclusive com os pedidos hostis no meio da carga.
- Até 50 usuários simultâneos, dentro das metas. Com 200 fica lento, mas não cai.
- Revelou dois problemas que os testes automatizados não pegariam: a escrita travando a leitura (ponto 34) e a API inteira fora do ar por permissão de pasta (ponto 35).
- O limite do sistema é o SQLite, que grava um pedido de cada vez (picos de até 20 s na escrita com 200 usuários).

Os números são de uma máquina de desenvolvimento: servem para comparar mudanças, não para prometer capacidade em produção. Como rodar: [docs/testes-de-carga.md](docs/testes-de-carga.md).



### 32. Uma falha em parte do CRM parava a sincronização inteira

- **Problema:** Se uma única página do CRM desse erro, as seguintes não eram importadas. E quando o CRM pedia para ir mais devagar (código 429), não havia nova tentativa.
- **Local:** `app/Services/CrmApiClient.php`, `app/Console/Commands/SyncLeads.php`
- **Impacto:** Leads bons ficavam esperando o problema se resolver.
- **Risco:** Médio.
- **Recomendação:** Tentar de novo, pular a página que continuar falhando, registrar e seguir.
- **Justificativa:** Um problema localizado não deve parar o resto.
- **Alteração implementada:** Sim. Depois de 3 páginas seguidas com erro, desiste (o CRM está fora). Se algo ficou para trás, o comando termina com falha.
- **Testes:** `LeadResilienceTest`. Com o CRM simulado desligado, a API continuou lendo e criando leads, e a sincronização seguinte importou os 230.
- **Observações:** Sem a primeira página não há como saber quantas existem, então a sincronização para.

### 33. Não havia registro suficiente para investigar problemas

- **Problema:** Quase nada era registrado no log, e não dava para ligar uma linha do log ao pedido que a gerou.
- **Local:** `app/Http/Middleware/`, controller, sincronização, `.env.example`
- **Impacto:** Investigar um erro dependia de adivinhação.
- **Risco:** Médio.
- **Recomendação:** Usar o log do próprio Laravel, com contexto e níveis (`info`, `warning`, `error`).
- **Justificativa:** É o padrão do framework e não exige pacote novo.
- **Alteração implementada:** Sim. Cada pedido recebe um identificador (também devolvido no cabeçalho `X-Request-Id`), cada sincronização o seu; são registradas as escritas, as chaves recusadas e o resumo do sync. Um arquivo por dia, por 14 dias.
- **Testes:** `LeadResilienceTest`.
- **Observações:** Os logs não levam nome, e-mail, telefone nem a chave. Erros inesperados registrados pelo Laravel podem conter valores de consultas.

### 34. Gravar no banco atrasava quem só estava lendo

- **Problema:** No modo padrão do SQLite, enquanto alguém grava, as leituras esperam. Isso apareceu no teste de carga.
- **Local:** `database/migrations/2026_12_07_000006_enable_sqlite_wal.php`
- **Impacto:** Lentidão com vários usuários, e a API esperando durante a sincronização.
- **Risco:** Médio.
- **Recomendação:** Ligar o modo WAL, em que leitura e gravação não se bloqueiam.
- **Justificativa:** É a opção indicada pelo SQLite para esse uso.
- **Alteração implementada:** Sim.
- **Testes:** Teste de carga com 50 usuários: de 81 para 154 pedidos por segundo; tempo de escrita no p95 (95% dos pedidos ficam abaixo dele) de 2,73 s para 0,61 s.
- **Observações:** O backup deve ser feito com `sqlite3 .backup`, não copiando o arquivo; o WAL não funciona em disco de rede.

### 35. Permissão errada em uma pasta derruba a API inteira

- **Problema:** O limite de pedidos por minuto grava em `storage/`. Se o usuário do servidor web não puder escrever ali, todo pedido responde erro 500. Isso aconteceu ao montar o teste de carga.
- **Local:** `storage/framework/cache`
- **Impacto:** API inteira fora do ar.
- **Risco:** Alto, se a publicação rodar comandos com um usuário diferente do servidor web.
- **Recomendação:** Conferir dono e permissão de `storage/` na publicação, ou usar Redis para o cache.
- **Justificativa:** É configuração do ambiente, não do código.
- **Alteração implementada:** Não. Corrigido apenas no ambiente do teste de carga.
- **Testes:** Observado ao subir o teste de carga.
- **Observações:** Entrou na lista de conferência antes de publicar.

## Mudanças que os clientes da API podem notar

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
9. Trocar o SQLite por MySQL ou PostgreSQL se o volume de escrita crescer: é o primeiro limite que o teste de carga mostrou.

## Dúvidas para o time

Cada pergunta traz o contexto e o que muda conforme a resposta.

1. **A API fica acessível fora da rede interna? A leitura sem chave é intencional?**
   Hoje qualquer pessoa que alcance a API lê nome, e-mail e telefone de todos os leads (ponto 19). Se a API for só interna, o risco é menor; se for exposta, a leitura precisa de autenticação.

2. **Como a aplicação é publicada em produção, e com qual versão do PHP?**
   O projeto veio sem essa informação. Atualizar as bibliotecas com alertas de segurança exige PHP 8.2 (ponto 18); com a resposta, dá para atualizar sem risco de quebrar a instalação.

3. **Quem consome a API hoje, e algum desses sistemas seria afetado pelas mudanças?**
   O README cita um dashboard e automações. Mantive o formato das respostas, mas algumas mudanças podem ser notadas (seção "Mudanças que os clientes da API podem notar"): campos novos nas respostas, que um cliente muito rígido poderia recusar; a rota `/api/user`, removida por parecer sem uso; e dados fora do formato, que agora recebem erro 422. Saber quem consome permite avisar antes de publicar.

4. **Quando o CRM muda nome, e-mail ou telefone de um lead, a mudança deve substituir a correção feita aqui?**
   Os leads vêm do CRM, mas o time comercial também pode corrigir nome, e-mail e telefone por esta API. A cada hora, a sincronização copia de novo esses campos do CRM e **substitui a correção local** pelo valor que está lá. Só status e observações são preservados, como o README define. Se o CRM for a fonte oficial desses dados, está certo; se a correção do comercial deve prevalecer, a sincronização precisa deixar de sobrescrevê-los.

5. **Lead apagado no CRM deve ser removido aqui?**
   A API do CRM só lista os leads existentes; não avisa quais foram apagados. Hoje, um lead apagado lá continua aqui para sempre.

6. **Um lead cadastrado por esta API e depois recebido do CRM deve virar um só?**
   Hoje são dois registros com o mesmo e-mail: o sistema não tem como saber que são a mesma pessoa sem uma regra combinada.

7. **O mesmo e-mail pode ter mais de um lead (por exemplo, interesses diferentes)?**
   Pelo cadastro da API, o e-mail não se repete. Os leads do CRM, porém, aceitam repetição, para nenhum ser perdido. A resposta define se a regra vale para todos.

8. **Há prazo de retenção para os dados dos leads?**
   Leads removidos continuam no banco (ponto 7). Pela LGPD, dados pessoais não devem ser guardados além do necessário; com um prazo definido, dá para anonimizar automaticamente.

## Sobre o uso de IA

Usei o Claude Code como apoio na análise, na escrita do código e da documentação; os commits registram a coautoria. As prioridades e o escopo foram decididos por mim, e as correções de comportamento têm testes escritos antes delas.
