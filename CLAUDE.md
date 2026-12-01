# Instruções para agentes de IA (Claude Code, Cursor, Copilot)

Este repositório é desenvolvido com apoio de IA. Este arquivo orienta o agente.

## Arquitetura (não quebrar)

- `app/Domain` é PHP puro: **nunca** importar `Illuminate\*` ali.
- Regras de negócio ficam no domínio; controllers só validam formato, chamam
  um caso de uso de `app/Application` e formatam a resposta.
- Novas dependências externas entram por interface + binding no `AppServiceProvider`.
- Eventos de auditoria (`manifest_events`) são append-only.

## Fluxo de trabalho

1. Escreva o teste primeiro (TDD): unitário em `tests/Unit/Domain` para regra
   de negócio, feature em `tests/Feature` para contrato HTTP.
2. Rode `composer test` e `composer lint` antes de propor o commit.
3. Nomes de testes em português, descrevendo o comportamento de negócio.

## Comandos

- `composer test` — PHPUnit (SQLite em memória localmente)
- `composer lint` / `composer fix` — Laravel Pint
- `docker compose up --build` — API + MySQL em http://localhost:8000
