# ADR 0007: Dependências com alertas

**Status:** aceito (07/12/2026): não atualizar nesta entrega

## Contexto

`composer audit` aponta 51 alertas. Atualizar o Symfony resolve parte, mas passa a exigir PHP 8.2, e o `composer.json` aceita 8.0. A versão de produção é desconhecida.

## Decisão

Não atualizar agora. Registrar o risco, quais alertas tocam a API (ponto 18 do [relatório](../../RELATORIO.md)) e o caminho.

## Próximos passos

1. Confirmar o PHP de produção.
2. `composer update "symfony/*" --with-dependencies` e rodar a suíte.
3. Planejar a troca do Laravel 9, que não recebe mais correções.

## Consequências

Há vulnerabilidades conhecidas em aberto, inclusive de severidade alta. Convém tratar antes de expor a API fora da rede interna.
