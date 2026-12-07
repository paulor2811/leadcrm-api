# ADR 0007: Dependências com alertas

**Status:** aceito (07/12/2026): não atualizar nesta entrega

## Contexto

`composer audit` aponta 51 alertas. O projeto chegou **sem Dockerfile** e sem informação sobre como é publicado. Atualizar o Symfony resolve parte dos alertas, mas passa a exigir PHP 8.2, e o `composer.json` aceita 8.0.

## Decisão

Não atualizar nesta entrega. O Docker criado aqui já usa PHP 8.2, mas serve só para desenvolvimento e não garante a versão de produção. A mudança estaria nas dependências (`composer.lock` e o requisito no `composer.json`), não no Dockerfile.

## Próximos passos

1. Confirmar o PHP de produção.
2. `composer update "symfony/*" --with-dependencies` e rodar a suíte.
3. Planejar a troca do Laravel 9, que não recebe mais correções.

## Consequências

Há vulnerabilidades conhecidas em aberto, inclusive de severidade alta. Convém tratar antes de expor a API fora da rede interna.
