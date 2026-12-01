# ADR 0003 — Convenções de código

**Status:** aceito

## Contexto

O código crescia com padrões misturados: parte das classes `final`, parte não;
validação ora em FormRequest, ora inline no controller; um caso de uso com
vários métodos ao lado de outros com `handle()`; nenhum arquivo com
`strict_types`. Queríamos uma convenção única, ancorada nas normas oficiais do
PHP (PHP-FIG) e na documentação do Laravel, e verificada por ferramenta sempre
que possível.

## Decisão

### Nomes

| Artefato | Convenção | Fonte |
|---|---|---|
| Classes, enums, interfaces e o arquivo de cada uma | `PascalCase` (`EmissionFactor.php`) | PSR-1, PSR-4, PER 3.1 |
| Diretórios dentro de `app/` | `PascalCase` (`Domain/Manifest`) | PSR-4, Laravel *Directory Structure* |
| Métodos e propriedades | `camelCase` | PSR-1 |
| Constantes | `UPPER_SNAKE_CASE` | PSR-1 |
| URIs da API | `kebab-case`, recurso no plural (`/api/manifests/{id}/dispatch`) | convenção do projeto |
| Nomes de rota | `recurso.ação` (`manifests.dispatch`) | convenção do projeto |
| Arquivos em `docs/` | `kebab-case` | convenção do projeto |
| Tabelas, colunas, migrations, chaves JSON e de config | `snake_case` | convenção do Laravel |

**Kebab-case não se aplica a arquivos de classe.** A PSR-4 exige: *"The file
name MUST match the case of the terminating class name."* Um arquivo
`emission-factor.php` quebraria o autoload do Composer.

Exceções levam o sufixo `Exception` (`NotFoundException`), como no próprio
Laravel (`ModelNotFoundException`). Interfaces não levam sufixo (`Clock`,
`ManifestRepository`), como os contratos do Laravel; a implementação leva um
prefixo que a distingue (`SystemClock`, `EloquentManifestRepository`).

### Linguagem

- `declare(strict_types=1)` em todo arquivo PHP, logo após `<?php` (PER 3.1).
- `final` por padrão. Ficam extensíveis as classes que estendem o framework e
  que o Laravel espera estender: Models, FormRequests, Resources, Providers.
  Também a exceção base `DomainRuleViolationException`.
- `final readonly class` para objetos imutáveis: value objects, eventos,
  calculadoras e casos de uso. O agregado `Manifest` muda de status e por isso
  usa `readonly` só nas propriedades que não mudam.
- **Sem comentários no código.** Nomes de classes, métodos, testes e constantes
  carregam a intenção; o porquê das decisões fica nos ADRs e nas mensagens de
  commit, onde não envelhece calado junto do código. Docblocks só existem para
  anotações de tipo que o PHP não expressa e o Larastan precisa, como
  `@return array<string, mixed>`, `@var UserModel` e `@property`.

### Camadas

- **Um caso de uso por classe**, com um único método público `handle()`
  (`DispatchManifest`, `ReceiveManifest`, `CancelManifest`).
- **Todo endpoint valida com FormRequest** (`{Ação}{Recurso}Request`). O
  controller lê a entrada com os acessores tipados (`string()`, `float()`,
  `boolean()`, `enum()`) em vez de casts sobre `input()`.
- **Rotas agrupadas** por `Route::controller()->prefix()->name()->group()`.

### Verificação

O Laravel Pint, com o preset `laravel`, mais as regras `declare_strict_types`,
`strict_comparison`, `strict_param`, `void_return` e `global_namespace_import`
(ver `pint.json`), roda em `composer lint` e no CI. O Larastan (PHPStan nível 6,
sem baseline) roda em `composer analyse` e no CI. As demais convenções
dependem de revisão.

## Consequências

- Com `strict_types`, conversões implícitas viram `TypeError`. A entrada HTTP
  é convertida explicitamente pelos acessores tipados do request.
- Classes `final` não podem ser dubladas por herança nos testes; dublamos as
  interfaces (`Clock`, repositórios), que é o que a arquitetura já pede.
- A divisão dos casos de uso repete o "carrega, aplica, persiste" em três
  classes curtas. Preferimos a repetição explícita a uma abstração genérica.

## Fontes

- PSR-1: https://www.php-fig.org/psr/psr-1/
- PSR-4: https://www.php-fig.org/psr/psr-4/
- PER Coding Style 3.1: https://www.php-fig.org/per/coding-style/
- Laravel Pint: https://laravel.com/docs/12.x/pint
- Laravel Directory Structure: https://laravel.com/docs/12.x/structure
- Laravel Validation (Form Requests): https://laravel.com/docs/12.x/validation#form-request-validation
- Laravel Requests (input tipado): https://laravel.com/docs/12.x/requests#retrieving-input
- Laravel Routing (grupos e rotas nomeadas): https://laravel.com/docs/12.x/routing
