# Rastro Resíduos

API de **rastreabilidade de resíduos** baseada no MTR (Manifesto de Transporte
de Resíduos). Registra cada carga da origem ao destino com uma **trilha de
auditoria imutável** e estima as **emissões de CO2e do transporte**.

Feita em PHP 8.2+, Laravel 12 e MySQL 8.4. O código é um exemplo de como
estruturar um back-end com regras de negócio isoladas do framework, design
guiado por testes (TDD), integração contínua e decisões registradas em ADRs.

## Sumário

1. [O problema](#o-problema)
2. [Conceitos do domínio](#conceitos-do-domínio)
3. [Como rodar](#como-rodar)
4. [Passo a passo: o primeiro MTR](#passo-a-passo-o-primeiro-mtr)
5. [Referência da API](#referência-da-api)
6. [Regras de negócio](#regras-de-negócio)
7. [Arquitetura](#arquitetura)
8. [Qualidade](#qualidade)
9. [Trade-offs e próximos passos](#trade-offs-e-próximos-passos)

## O problema

Uma empresa que gera resíduos precisa provar para onde cada carga foi: quem
transportou, quem recebeu, se o peso bateu e se os parceiros tinham licença.
Ao mesmo tempo, quer saber quanto CO2e esse transporte emitiu, para o seu
inventário de gases de efeito estufa. Esta API cobre esse ciclo:

```
gerador ──emite MTR──▶ transportador ──despacha──▶ destinador ──recebe──▶ relatório de emissões
   │                         │                          │
   └─────────────── cada passo vira um evento de auditoria ───────────────┘
```

## Conceitos do domínio

| Termo | O que significa aqui |
|---|---|
| **MTR** | Manifesto de Transporte de Resíduos: o documento que acompanha uma carga. Tem número (`2026-000001`), itens, partes envolvidas e status. |
| **Gerador** | Empresa que produz o resíduo e emite o MTR. |
| **Transportador** | Empresa que leva a carga. Informa a placa do veículo no despacho. |
| **Destinador** | Empresa que recebe e trata o resíduo (aterro, reciclagem, incineração). Informa o peso recebido. |
| **Classe do resíduo** | `I` = perigoso; `IIA` = não perigoso, não inerte; `IIB` = não perigoso, inerte. |
| **Código IBAMA** | Código da Lista Brasileira de Resíduos, no formato `15 01 01`. O asterisco final (`15 01 10*`) marca resíduo perigoso. |
| **Licença para perigosos** | Transportador e destinador só podem atuar em MTR com resíduo Classe I se tiverem essa licença. |
| **Divergência de peso** | Diferença entre o peso declarado na emissão e o peso recebido. Acima da tolerância (5% por padrão), fica sinalizada na auditoria. |
| **Escopo 3** | Emissões indiretas da cadeia de valor; o transporte terceirizado de resíduos entra aqui. |
| **kg CO2e por t·km** | Fator de emissão: kg de CO2 equivalente emitidos ao levar 1 tonelada por 1 km. |

Um MTR passa por estes status:

```
emitido ──despachar──▶ em_transporte ──receber──▶ recebido
   │
   └──cancelar──▶ cancelado        (só enquanto ainda está emitido)
```

## Como rodar

### Com Docker (recomendado)

Precisa apenas de Docker e `openssl`; não é necessário ter PHP instalado.

```bash
# 1. Crie o .env a partir do exemplo
cp .env.example .env

# 2. Gere a APP_KEY (chave de criptografia do Laravel)
sed -i.bak "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" .env && rm .env.bak

# 3. Suba a API e o MySQL
docker compose up --build
```

A API fica em http://localhost:8000/api. Ao subir, o container roda as
migrations e cadastra quatro empresas de exemplo (um gerador, um
transportador e dois destinadores). Subir de novo não duplica esses dados.

Para parar: `docker compose down`. Para parar **e apagar o banco**:
`docker compose down -v`.

### Sem Docker

Precisa de PHP 8.2+, Composer e MySQL (ou SQLite).

```bash
composer install
cp .env.example .env && php artisan key:generate
# Ajuste DB_* no .env para o seu MySQL, ou use DB_CONNECTION=sqlite
php artisan migrate --seed
php artisan serve
```

## Passo a passo: o primeiro MTR

Com a API rodando, siga o ciclo completo de um MTR. Os comandos usam `curl` e
[`jq`](https://jqlang.org) para guardar os IDs em variáveis.

**1. Escolha as empresas.** O seed já cadastrou um gerador, um transportador e
um destinador licenciado:

```bash
API=http://localhost:8000/api
GERADOR=$(curl -s "$API/partners?role=gerador" | jq -r '.data[0].id')
TRANSPORTADOR=$(curl -s "$API/partners?role=transportador" | jq -r '.data[0].id')
DESTINADOR=$(curl -s "$API/partners?role=destinador" | jq -r '.data[] | select(.hazardous_license) | .id')
```

**2. Emita o MTR** com 2.000 kg de embalagens de papel (Classe IIA) que vão
viajar 150 km:

```bash
MTR=$(curl -s -X POST "$API/manifests" \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d "{
    \"generator_id\": \"$GERADOR\",
    \"transporter_id\": \"$TRANSPORTADOR\",
    \"receiver_id\": \"$DESTINADOR\",
    \"distance_km\": 150,
    \"items\": [{\"ibama_code\": \"15 01 01\", \"description\": \"Embalagens de papel e cartão\", \"class\": \"IIA\", \"quantity_kg\": 2000}]
  }" | jq -r '.data.id')
```

A resposta (`201`) traz o MTR com `"status": "emitido"`, um número
sequencial por ano (`"2026-000001"`) e a estimativa `"transport_emissions_kg_co2e": 30`
(2 t × 150 km × 0,1).

**3. Despache** informando a placa do veículo (padrão antigo ou Mercosul):

```bash
curl -s -X POST "$API/manifests/$MTR/dispatch" \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"vehicle_plate": "BRA2E19"}' | jq '.data.status'
# "em_transporte"
```

**4. Registre o recebimento.** O destinador pesou 1.800 kg, 10% a menos que o
declarado:

```bash
curl -s -X POST "$API/manifests/$MTR/receive" \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"received_weight_kg": 1800}' \
  | jq '.data | {status, weight_divergence_pct, transport_emissions_kg_co2e}'
```

```json
{ "status": "recebido", "weight_divergence_pct": 10, "transport_emissions_kg_co2e": 27 }
```

Depois do recebimento, as emissões passam a usar o peso recebido
(1,8 t × 150 km × 0,1 = 27 kg CO2e).

**5. Consulte a trilha de auditoria.** Cada passo virou um evento, e a
divergência acima de 5% ficou sinalizada:

```bash
curl -s "$API/manifests/$MTR/history" | jq '.data[] | {type, payload}'
```

```json
{ "type": "manifesto.emitido",    "payload": { "numero": "2026-000001", "peso_total_kg": 2000, "contem_perigosos": false } }
{ "type": "manifesto.despachado", "payload": { "placa": "BRA2E19" } }
{ "type": "manifesto.recebido",   "payload": { "peso_recebido_kg": 1800, "divergencia_percentual": 10, "divergencia_acima_do_limite": true } }
```

**6. Gere o relatório de emissões** do mês corrente. Entram só os MTRs
recebidos no período. As datas da API estão em UTC, por isso o `date -u`:

```bash
curl -s "$API/reports/emissions?from=$(date -u +%Y-%m-01)&to=$(date -u +%F)" | jq '.data'
```

```json
[{ "gerador_id": "…", "gerador": "Indústria Exemplo S.A.", "mtrs": 1, "peso_kg": 1800, "emissoes_kg_co2e": 27 }]
```

**7. Veja uma regra barrando uma ação.** Um MTR já recebido não pode ser
cancelado:

```bash
curl -s -X POST "$API/manifests/$MTR/cancel" \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"reason": "Carga enviada por engano"}'
# 409 {"message":"Não é possível mudar o MTR de 'recebido' para 'cancelado'."}
```

## Referência da API

Envie `Accept: application/json` em toda requisição. Sem esse header, um erro
de validação vira um redirecionamento (`302`) em vez de JSON.

| Método | Rota | Corpo | O que faz |
|---|---|---|---|
| `POST` | `/api/partners` | `name`, `cnpj`, `role`, `hazardous_license` | Cadastra uma empresa |
| `GET` | `/api/partners?role=transportador` | | Lista empresas (filtro por papel opcional) |
| `GET` | `/api/partners/{id}` | | Consulta uma empresa |
| `POST` | `/api/manifests` | `generator_id`, `transporter_id`, `receiver_id`, `distance_km`, `items[]` | Emite um MTR |
| `GET` | `/api/manifests/{id}` | | Consulta um MTR, com as emissões estimadas |
| `POST` | `/api/manifests/{id}/dispatch` | `vehicle_plate` | Despacha |
| `POST` | `/api/manifests/{id}/receive` | `received_weight_kg` | Registra o recebimento |
| `POST` | `/api/manifests/{id}/cancel` | `reason` (mín. 10 caracteres) | Cancela (só se ainda emitido) |
| `GET` | `/api/manifests/{id}/history` | | Trilha de auditoria |
| `GET` | `/api/reports/emissions?from=AAAA-MM-DD&to=AAAA-MM-DD` | | Emissões por gerador no período |

Cada item de `items[]` tem `ibama_code`, `description`, `class` (`I`, `IIA`
ou `IIB`) e `quantity_kg`. O campo `role` aceita `gerador`, `transportador`
ou `destinador`.

### Erros

| Status | Quando | Corpo |
|---|---|---|
| `422` | Formato inválido (campo faltando, tipo errado) | `{"message": "…", "errors": {"campo": ["…"]}}` |
| `422` | Regra de negócio violada (CNPJ inválido, resíduo perigoso sem licença…) | `{"message": "…"}` |
| `409` | Transição de status inválida (ex.: cancelar um MTR recebido) | `{"message": "…"}` |
| `404` | MTR ou empresa inexistente | `{"message": "…"}` |

### Configuração

| Variável | Padrão | Efeito |
|---|---|---|
| `ESG_TRANSPORT_FACTOR` | `0.1` | Fator de emissão em kg CO2e por t·km. O padrão é **ilustrativo**. |
| `ESG_WEIGHT_TOLERANCE` | `0.05` | Divergência de peso aceita (5%) antes de sinalizar na auditoria. |

## Regras de negócio

Todas ficam no domínio (`app/Domain`), cobertas por testes unitários.

| Regra | Onde |
|---|---|
| CNPJ válido, **inclusive o alfanumérico** (válido a partir de jul/2026) | [`Cnpj`](app/Domain/Partner/Cnpj.php) |
| Cada empresa só atua no papel cadastrado | [`Partner`](app/Domain/Partner/Partner.php) |
| Resíduo Classe I exige transportador **e** destinador licenciados | [`Manifest::issue`](app/Domain/Manifest/Manifest.php) |
| Código IBAMA com `*` (perigoso) precisa ser Classe I | [`WasteItem`](app/Domain/Manifest/WasteItem.php) |
| Só as transições do diagrama de status são permitidas | [`ManifestStatus`](app/Domain/Manifest/ManifestStatus.php) |
| Datas coerentes (não recebe antes de despachar); se uma regra falha, o status não muda | [`Manifest`](app/Domain/Manifest/Manifest.php) |
| Placa no padrão antigo (`ABC1234`) ou Mercosul (`BRA2E19`) | [`Manifest::dispatch`](app/Domain/Manifest/Manifest.php) |
| Divergência de peso acima da tolerância é sinalizada na auditoria | [`Manifest::receive`](app/Domain/Manifest/Manifest.php) |
| Emissões = toneladas × km × fator; usa o peso recebido quando existe | [`TransportEmissionCalculator`](app/Domain/Manifest/TransportEmissionCalculator.php) |
| Eventos de auditoria não podem ser alterados nem apagados | [`ManifestEventModel`](app/Infrastructure/Persistence/Eloquent/Models/ManifestEventModel.php) |

## Arquitetura

```
app/
├── Domain/          PHP puro: entidades, value objects, enums, interfaces
│   ├── Partner/     Partner, Cnpj, PartnerRole, PartnerRepository
│   └── Manifest/    Manifest (agregado), WasteItem, ManifestStatus, eventos, cálculo de emissões
├── Application/     Casos de uso: RegisterPartner, IssueManifest, DispatchManifest,
│                    ReceiveManifest, CancelManifest, EmissionsByGenerator
├── Infrastructure/  Eloquent (repositórios e modelos), relógio, gerador de UUID
└── Http/            Controllers finos, FormRequests, Resources
```

As dependências apontam para dentro: o domínio não conhece o Laravel. Uma
requisição percorre as camadas assim:

```
HTTP → FormRequest (valida o formato) → Controller → caso de uso (Application)
     → entidades e regras (Domain) → repositório (Infrastructure) → MySQL
```

Para entender o código, comece por [`Manifest`](app/Domain/Manifest/Manifest.php)
e pelos testes em [`tests/Unit/Domain`](tests/Unit/Domain).

As decisões e os seus trade-offs estão registrados em ADRs:

- [ADR 0001](docs/adr/0001-clean-architecture.md): domínio isolado do Laravel
- [ADR 0002](docs/adr/0002-trilha-de-auditoria.md): trilha de auditoria append-only
- [ADR 0003](docs/adr/0003-convencoes-de-codigo.md): convenções de código (nomes, `final`/`readonly`, casos de uso, FormRequests, rotas)

## Qualidade

```bash
composer test     # testes unitários (domínio puro) e de feature (HTTP + banco)
composer lint     # estilo com Laravel Pint (composer fix corrige)
composer analyse  # análise estática com Larastan (PHPStan nível 6)
```

Localmente, os testes usam SQLite em memória. Para rodá-los pelo Docker, sem
PHP local:

```bash
docker compose run --rm --no-deps -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: app vendor/bin/phpunit
```

As variáveis `DB_*` mantêm os testes fora do MySQL de desenvolvimento, que
seria apagado a cada execução.

No CI (GitHub Actions), cada pull request passa por estilo, análise estática e
testes contra um MySQL 8.4 real.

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
