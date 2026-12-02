# Guia de desenvolvimento

Para quem vai mexer no código: como rodar sem Docker, como testar, onde fica
cada regra e como o trabalho é feito. A visão geral da arquitetura está no
[README](../README.md#arquitetura).

## Rodar sem Docker

Precisa de [PHP](https://www.php.net/) 8.2+, [Composer](https://getcomposer.org/)
e MySQL 8.4 ou SQLite.

```bash
composer install
cp .env.example .env && php artisan key:generate
# Ajuste DB_* no .env para o seu MySQL, ou use DB_CONNECTION=sqlite
php artisan migrate --seed
php artisan serve
```

O comando de onboarding de empresas roda direto, como
`php artisan rastro:onboard-company`.

## Qualidade

| Comando | O que faz | Ferramenta |
|---|---|---|
| `composer test` | Testes unitários (domínio puro) e de feature (HTTP + banco) | [PHPUnit](https://phpunit.de/documentation.html) |
| `composer lint` | Confere o estilo do código; `composer fix` corrige | [Laravel Pint](https://laravel.com/docs/12.x/pint) |
| `composer analyse` | Análise estática, sem baseline | [Larastan](https://github.com/larastan/larastan) ([PHPStan nível 6](https://phpstan.org/user-guide/rule-levels)) |

Localmente, os testes usam SQLite em memória. Para rodá-los pelo Docker, sem
PHP local:

```bash
docker compose run --rm --no-deps -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: app vendor/bin/phpunit
```

> [!WARNING]
> As variáveis `DB_*` desse comando são obrigatórias. Sem elas, os testes rodam
> no MySQL de desenvolvimento e o apagam a cada execução.

### Integração contínua

O [GitHub Actions](https://docs.github.com/pt/actions/about-github-actions/understanding-github-actions)
roda estilo, análise estática e testes em cada pull request, contra um MySQL
8.4 real ([`ci.yml`](../.github/workflows/ci.yml)). Um PR só entra com o CI
verde.

## Estrutura de pastas

```
app/
├── Domain/          PHP puro: entidades, value objects, enums, interfaces
│   ├── Partner/     Partner, Cnpj, PartnerRole, PartnerRepository
│   ├── Manifest/    Manifest (agregado), ManifestStatus, ManifestTransition,
│   │                Dispatch, Receipt, WasteItem, eventos
│   ├── Vehicle/     Vehicle, VehiclePlate, VehicleRepository
│   ├── Emission/    EmissionFactor, TransportEmissions, VehicleType, EmissionFactorRepository
│   └── Shared/      Actor, exceções de domínio
├── Application/     Casos de uso: RegisterPartner, IssueManifest, DispatchManifest,
│                    ReceiveManifest, CancelManifest, EmissionsByGenerator,
│                    RegisterVehicle, ListFleet, DeactivateVehicle
├── Infrastructure/  Eloquent (repositórios e modelos), transação, relógio, UUID
├── Http/            Controllers finos, FormRequests, Resources
└── Console/         Comando de onboarding de empresas
tests/
├── Unit/Domain/     Regras de negócio, sem banco nem framework
└── Feature/         Contrato HTTP, com banco
```

Para entender o código, comece por [`Manifest`](../app/Domain/Manifest/Manifest.php)
e pelos testes em [`tests/Unit/Domain`](../tests/Unit/Domain).

## O caminho de uma requisição

```mermaid
sequenceDiagram
    participant C as Cliente
    participant R as FormRequest
    participant Ct as Controller
    participant UC as Caso de uso
    participant D as Domínio
    participant Repo as Repositório
    C->>R: POST /api/manifests/{id}/dispatch
    R->>R: valida o formato (422)
    R->>Ct: dados válidos
    Ct->>UC: handle(actor, id, placa)
    UC->>Repo: carrega o MTR visível ao ator (404)
    UC->>D: assertAllowed: papel (403) e status (409)
    UC->>Repo: busca o veículo e o fator (422)
    UC->>D: dispatch(...)
    UC->>Repo: save, com travamento otimista (409)
    Ct-->>C: 200 + ManifestResource
```

## Onde fica cada regra

Todas as regras ficam no domínio (`app/Domain`) e têm testes unitários.

| Regra | Onde |
|---|---|
| CNPJ válido, **inclusive o alfanumérico** (válido a partir de jul/2026) | [`Cnpj`](../app/Domain/Partner/Cnpj.php) |
| Cada empresa só atua no papel cadastrado | [`Partner`](../app/Domain/Partner/Partner.php) |
| Resíduo Classe I exige transportador **e** destinador licenciados | [`Manifest::issue`](../app/Domain/Manifest/Manifest.php) |
| Código IBAMA com `*` (perigoso) precisa ser Classe I | [`WasteItem`](../app/Domain/Manifest/WasteItem.php) |
| Só as transições do ciclo de vida são permitidas, cada uma pelo seu papel | [`ManifestTransition`](../app/Domain/Manifest/ManifestTransition.php) |
| Número do MTR sequencial por ano, sem repetição nem buraco, mesmo com emissões simultâneas | [`EloquentManifestRepository::reserveNumber`](../app/Infrastructure/Persistence/Eloquent/EloquentManifestRepository.php), [`IssueManifest`](../app/Application/Manifest/IssueManifest.php) |
| Duas ações simultâneas no mesmo MTR: só a primeira vale, a outra recebe `409` | [`EloquentManifestRepository::save`](../app/Infrastructure/Persistence/Eloquent/EloquentManifestRepository.php) |
| Datas coerentes (não recebe antes de despachar); se uma regra falha, o status não muda | [`Manifest`](../app/Domain/Manifest/Manifest.php) |
| Placa no padrão antigo (`ABC1234`) ou Mercosul (`BRA2E19`) | [`VehiclePlate`](../app/Domain/Vehicle/VehiclePlate.php) |
| Só transportador cadastra veículo; uma placa só fica ativa em uma frota | [`Vehicle`](../app/Domain/Vehicle/Vehicle.php), [`EloquentVehicleRepository`](../app/Infrastructure/Persistence/Eloquent/EloquentVehicleRepository.php) |
| O despacho só aceita veículo ativo da frota do transportador do MTR, e o tipo cadastrado define o fator | [`Manifest::dispatch`](../app/Domain/Manifest/Manifest.php), [`DispatchManifest`](../app/Application/Manifest/DispatchManifest.php) |
| O despacho congela o fator vigente para o tipo de veículo; sem fator vigente, o despacho é recusado | [`Manifest::dispatch`](../app/Domain/Manifest/Manifest.php), [`DispatchManifest`](../app/Application/Manifest/DispatchManifest.php) |
| Divergência de peso acima da tolerância é sinalizada na auditoria | [`Manifest::receive`](../app/Domain/Manifest/Manifest.php) |
| Emissões = toneladas × km × (WTT + TTW), congeladas no recebimento com o peso recebido | [`EmissionFactor`](../app/Domain/Emission/EmissionFactor.php), [`Manifest::receive`](../app/Domain/Manifest/Manifest.php) |
| Cada ação só pelo papel da empresa no MTR; quem não participa não vê o MTR | [`Manifest`](../app/Domain/Manifest/Manifest.php), [`VisibleManifests`](../app/Application/Manifest/VisibleManifests.php) |
| Eventos de auditoria e fatores de emissão não podem ser alterados nem apagados | [`ManifestEventModel`](../app/Infrastructure/Persistence/Eloquent/Models/ManifestEventModel.php), [`EmissionFactorModel`](../app/Infrastructure/Persistence/Eloquent/Models/EmissionFactorModel.php) |

## Como o trabalho é feito

1. **Teste primeiro** ([TDD](https://martinfowler.com/bliki/TestDrivenDevelopment.html)):
   - unitário em `tests/Unit/Domain` para regra de negócio;
   - feature em `tests/Feature` para contrato HTTP.

   Os nomes dos testes ficam em português e descrevem o comportamento de
   negócio.
2. **Convenções de código** do [ADR 0003](adr/0003-convencoes-de-codigo.md):
   - `final` por padrão;
   - um caso de uso por classe;
   - FormRequest em todo endpoint;
   - código sem comentários, porque o porquê vai para um ADR ou para o commit.
3. **Antes do commit**, rode `composer test`, `composer lint` e
   `composer analyse`.
4. **Commits** em inglês, no padrão
   [Conventional Commits](https://www.conventionalcommits.org/pt-br/v1.0.0/)
   (`feat(vehicles): …`, `fix(manifest): …`).
5. **Decisão nova**: registre-a num [ADR](https://adr.github.io/) em
   [`docs/adr`](adr), numerado em sequência.

> [!NOTE]
> O [`CLAUDE.md`](../CLAUDE.md) resume essas regras para agentes de IA. Quando
> uma convenção mudar, atualize os dois.
