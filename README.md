# Rastro Resíduos

API para **rastreabilidade de resíduos** baseada no MTR (Manifesto de Transporte
de Resíduos), com **trilha de auditoria** imutável e **estimativa de emissões**
do transporte (escopo 3), em PHP 8.2+ (8.3 no Docker e no CI) + Laravel 12 + MySQL.

O objetivo é mostrar, num domínio real de gestão ambiental, como estruturo um
back-end: regras de negócio isoladas do framework, testes guiando o design
(TDD), integração contínua e decisões registradas.

## O problema

Uma empresa que gera resíduos precisa provar para onde cada carga foi: quem
transportou, quem recebeu, se o peso bateu e se os parceiros tinham licença.
Ao mesmo tempo, quer saber quanto CO2e esse transporte emitiu para o
inventário de GEE. Esta API cobre esse ciclo:

```
gerador ──emite MTR──▶ transportador ──despacha──▶ destinador ──recebe──▶ relatório de emissões
                 │                                          │
                 └──────── cada passo vira um evento de auditoria ────────┘
```

## Regras de negócio implementadas

| Regra | Onde |
|---|---|
| CNPJ válido, **inclusive o alfanumérico** (válido a partir de jul/2026) | `Domain/Partner/Cnpj` |
| Cada empresa só atua no papel cadastrado (gerador, transportador, destinador) | `Partner::mustHaveRole` |
| Resíduo Classe I exige transportador **e** destinador licenciados | `Manifest::issue` |
| Código IBAMA com `*` (perigoso) precisa ser Classe I | `WasteItem` |
| Fluxo de status: `emitido → em_transporte → recebido`, ou `emitido → cancelado` | `ManifestStatus` |
| Datas coerentes (não recebe antes de despachar) e status intacto se a regra falhar | `Manifest` |
| Divergência de peso acima da tolerância (5%) é sinalizada na auditoria | `Manifest::receive` |
| Placa antiga ou Mercosul | `Manifest::dispatch` |
| Emissões = toneladas × km × fator (kg CO2e/t·km) | `TransportEmissionCalculator` |
| Eventos de auditoria não podem ser alterados nem apagados | `ManifestEventModel` |

## Arquitetura

```
app/
├── Domain/          PHP puro: entidades, value objects, enums, interfaces
│   ├── Partner/     Partner, Cnpj, PartnerRole, PartnerRepository
│   └── Manifest/    Manifest (agregado), WasteItem, ManifestStatus, eventos, cálculo de emissões
├── Application/     Casos de uso: RegisterPartner, IssueManifest, Dispatch/Receive/CancelManifest, EmissionsByGenerator
├── Infrastructure/  Eloquent (repositórios e modelos), relógio, gerador de UUID
└── Http/            Controllers finos, FormRequests, Resources
```

As dependências apontam para dentro: o domínio não conhece o Laravel. Os
motivos e os trade-offs estão em [`docs/adr`](docs/adr); as convenções de
código (nomes, `final`/`readonly`, casos de uso, FormRequests, rotas) estão no
[ADR 0003](docs/adr/0003-convencoes-de-codigo.md).

## Como rodar

**Com Docker** (API + MySQL, já com migrations e dados de exemplo):

```bash
cp .env.example .env
# gera a APP_KEY sem precisar de PHP local
sed -i.bak "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" .env && rm .env.bak
docker compose up --build
# API em http://localhost:8000/api
```

**Local** (PHP 8.2+ e Composer):

```bash
composer install
cp .env.example .env && php artisan key:generate
# configure o MySQL no .env, ou use DB_CONNECTION=sqlite
php artisan migrate --seed
php artisan serve
```

**Testes e estilo:**

```bash
composer test   # unitários (domínio puro) + feature (HTTP + banco)
composer lint   # Laravel Pint
composer analyse # Larastan (PHPStan nível 6)
```

No CI (GitHub Actions) os testes rodam contra MySQL 8.4 real.

## Endpoints

| Método | Rota | Descrição |
|---|---|---|
| `POST` | `/api/partners` | Cadastra empresa (`name`, `cnpj`, `role`, `hazardous_license`) |
| `GET` | `/api/partners?role=transportador` | Lista empresas, com filtro por papel |
| `POST` | `/api/manifests` | Emite MTR |
| `GET` | `/api/manifests/{id}` | Consulta MTR (inclui emissões estimadas) |
| `POST` | `/api/manifests/{id}/dispatch` | Despacha (`vehicle_plate`) |
| `POST` | `/api/manifests/{id}/receive` | Registra recebimento (`received_weight_kg`) |
| `POST` | `/api/manifests/{id}/cancel` | Cancela (`reason`) — só se ainda emitido |
| `GET` | `/api/manifests/{id}/history` | Trilha de auditoria |
| `GET` | `/api/reports/emissions?from=2026-11-01&to=2026-11-30` | Emissões por gerador no período |

Erros: `422` para regra de negócio violada, `409` para transição de status
inválida, `404` para recurso inexistente.

### Exemplo

```bash
curl -X POST localhost:8000/api/manifests -H 'Content-Type: application/json' -d '{
  "generator_id": "<uuid do gerador>",
  "transporter_id": "<uuid do transportador>",
  "receiver_id": "<uuid do destinador>",
  "distance_km": 150,
  "items": [
    {"ibama_code": "15 01 01", "description": "Embalagens de papel", "class": "IIA", "quantity_kg": 2000}
  ]
}'
```

## Trade-offs e próximos passos

- **Numeração do MTR** usa contagem + índice único. Em alta concorrência,
  trocaria por tabela de sequência com `lockForUpdate()`.
- **Fator de emissão** é único e ilustrativo (`ESG_TRANSPORT_FACTOR`). O
  próximo passo é uma tabela de fatores por tipo de veículo e combustível,
  vinda de base oficial.
- **Integração com órgãos ambientais** (SINIR, sistemas estaduais): publicar
  os eventos via outbox + fila para enviar de forma assíncrona e com retry.
- **Multi-tenant**: isolar dados por cliente (empresa contratante).
- **Front-end**: painel em Angular consumindo esta API.

## Uso de IA no desenvolvimento

O projeto foi desenvolvido com apoio de assistente de IA (Claude Code). O
[`CLAUDE.md`](CLAUDE.md) registra as convenções que o agente deve seguir
(domínio sem framework, TDD, testes em português). Toda sugestão passou por
revisão e pelos testes antes de entrar no código.
