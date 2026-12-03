# aço.personal

Laravel 13, Livewire 4 (componentes de arquivo único em `resources/views/pages`, com prefixo ⚡), Flux, Fortify, Pest e Postgres. O ambiente de desenvolvimento roda no docker: comandos PHP, Composer e npm passam por `just` (`just artisan ...`, `just composer ...`).

## Padrões

Este repositório segue os protocolos de `development/protocol/` do data.cortex (`$CORTEX_DATA` ou `~/data.cortex`).

Exceções:

- Docblocks só de tipo (`@return BelongsTo<User, $this>`, `@param array<string, mixed> $input`) ficam, porque o PHPStan roda no nível 7 e precisa deles. Docblock com texto não fica.
- Código portado de terceiros é registrado em `NOTICE`, com a licença original, e não leva cabeçalho no arquivo.

## Interface

Toda tela usa o design system de `docs/design-system.md`: primitivas do Flux, componentes `x-aco.*` por cima e os tokens de `resources/css/app.css`. Uma peça que falta entra no design system antes de entrar numa página.

## Documentação de pacotes

O MCP do Laravel Boost (`.mcp.json`) busca a documentação das versões instaladas. Consulte antes de escrever algo que o Laravel, o Livewire ou o Flux talvez já tenham.

## Antes de terminar

`just check` e `just test`, os mesmos `composer check` e `composer test` do CI.
