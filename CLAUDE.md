# Instruções para agentes de IA (Claude Code, Cursor, Copilot)

Este repositório é desenvolvido com apoio de IA. Este arquivo orienta o agente.

## Arquitetura (não quebrar)

- `app/Domain` é PHP puro: **nunca** importar `Illuminate\*` ali.
- Regras de negócio ficam no domínio; controllers só validam formato, chamam
  um caso de uso de `app/Application` e formatam a resposta.
- Novas dependências externas entram por interface + binding no `AppServiceProvider`.
- Autenticação (tokens, `/me`) é da camada de entrega e usa o Laravel direto; o
  domínio não conhece usuários (ADR 0005).
- Quem pode agir num MTR é regra de domínio: casos de uso recebem um `Actor`
  e carregam o MTR pelo `VisibleManifests` (404 para quem não participa).
- O ciclo de vida do MTR é a tabela `ManifestTransition` (ADR 0006). Ação nova
  = caso novo nela + método no `Manifest` que abre com `assertAllowed()` e
  fecha com `complete()`; nada muda no agregado antes do `complete()`. O caso
  de uso chama `assertAllowed()` antes de buscar o que a ação precisa (veículo,
  fator), para manter a ordem 403 → 409 → 422.
- Eventos de auditoria (`manifest_events`) e fatores de emissão (`emission_factors`)
  são append-only. Fonte nova de fatores = linhas novas em
  `database/data/emission-factors.csv`, com outro `source_version` e `valid_from`.

## Convenções de código

Motivos e fontes em [`docs/adr/0003-convencoes-de-codigo.md`](docs/adr/0003-convencoes-de-codigo.md);
leia ao criar uma classe, rota ou endpoint. O Pint já cobre formatação e `strict_types`.

- Arquivo de classe em `PascalCase`, igual ao nome da classe (PSR-4). Kebab-case
  só em URIs, `docs/` e nomes de rota (`recurso.ação`).
- `final` por padrão; `final readonly class` para objetos imutáveis. Models,
  FormRequests, Resources e Providers ficam extensíveis.
- Exceções terminam em `Exception`; interfaces não levam sufixo.
- Um caso de uso por classe, com um único método público `handle()`.
- Todo endpoint valida com FormRequest e lê a entrada com `string()`, `float()`,
  `boolean()`, `enum()`.
- Código sem comentários. Docblock só com anotação de tipo que o Larastan
  precisa (`/** @return array<string, mixed> */`). O porquê de uma decisão vai
  para um ADR ou para a mensagem de commit; nos testes, o nome do teste e das
  constantes explica a intenção.

## Fluxo de trabalho

1. Escreva o teste primeiro (TDD): unitário em `tests/Unit/Domain` para regra
   de negócio, feature em `tests/Feature` para contrato HTTP.
2. Rode `composer test`, `composer lint` e `composer analyse` antes de propor o commit.
3. Nomes de testes em português, descrevendo o comportamento de negócio.

## Comandos

- `composer test` — PHPUnit (SQLite em memória localmente)
- `composer lint` / `composer fix` — Laravel Pint
- `composer analyse` — Larastan (PHPStan nível 6, sem baseline)
- `docker compose up --build` — API + MySQL em http://localhost:8000
