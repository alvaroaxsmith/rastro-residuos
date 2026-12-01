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
| **Transportador** | Empresa que leva a carga. Informa a placa e o tipo do veículo no despacho. |
| **Destinador** | Empresa que recebe e trata o resíduo (aterro, reciclagem, incineração). Informa o peso recebido. |
| **Classe do resíduo** | `I` = perigoso; `IIA` = não perigoso, não inerte; `IIB` = não perigoso, inerte. |
| **Código IBAMA** | Código da Lista Brasileira de Resíduos, no formato `15 01 01`. O asterisco final (`15 01 10*`) marca resíduo perigoso. |
| **Licença para perigosos** | Transportador e destinador só podem atuar em MTR com resíduo Classe I se tiverem essa licença. |
| **Divergência de peso** | Diferença entre o peso declarado na emissão e o peso recebido. Acima da tolerância (5% por padrão), fica sinalizada na auditoria. |
| **Escopo 3** | Emissões indiretas da cadeia de valor; o transporte terceirizado de resíduos entra aqui. |
| **Fator de emissão** | kg de CO2 equivalente emitidos ao levar 1 tonelada por 1 km (kg CO2e/t·km). Depende do tipo de veículo e vem de uma fonte com versão e vigência. |
| **WTT e TTW** | As duas parcelas da emissão: **WTT** (*well-to-tank*) é a produção do combustível; **TTW** (*tank-to-wheel*) é o escapamento. O total soma as duas. |
| **Tipo de veículo** | `vuc`, `toco`, `truck`, `carreta`, `bitrem` ou `rodotrem`. Define qual fator vale para o MTR. |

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
migrations, carrega os fatores de emissão e cadastra quatro empresas de
exemplo (um gerador, um transportador e dois destinadores). Subir de novo não
duplica esses dados.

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
sequencial por ano (`"2026-000001"`) e `"transport_emissions": null`: ainda
não há veículo, então não há como estimar as emissões.

**3. Veja os fatores de emissão** de cada tipo de veículo. Uma carreta emite
por tonelada-quilômetro bem menos que um VUC:

```bash
curl -s "$API/emission-factors" \
  | jq -c '.data[] | {vehicle_type, wtt_kg_co2e_per_tkm, ttw_kg_co2e_per_tkm, source, source_version}'
```

```json
{"vehicle_type":"vuc","wtt_kg_co2e_per_tkm":0.12296,"ttw_kg_co2e_per_tkm":0.52761,"source":"DEFRA","source_version":"2025"}
{"vehicle_type":"toco","wtt_kg_co2e_per_tkm":0.09246,"ttw_kg_co2e_per_tkm":0.36362,"source":"DEFRA","source_version":"2025"}
…
{"vehicle_type":"carreta","wtt_kg_co2e_per_tkm":0.01799,"ttw_kg_co2e_per_tkm":0.07703,"source":"DEFRA","source_version":"2025"}
…
```

**4. Despache** informando a placa (padrão antigo ou Mercosul) e o tipo do
veículo. O MTR guarda o fator vigente hoje, e a API passa a mostrar uma
estimativa com o peso declarado:

```bash
curl -s -X POST "$API/manifests/$MTR/dispatch" \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"vehicle_plate": "BRA2E19", "vehicle_type": "carreta"}' \
  | jq -c '.data | {status, emissions: .transport_emissions | {status, kg_co2e}}'
```

```json
{"status":"em_transporte","emissions":{"status":"estimada","kg_co2e":28.506}}
```

São 2 t × 150 km = 300 t·km, vezes (0,01799 + 0,07703).

**5. Registre o recebimento.** O destinador pesou 1.800 kg, 10% a menos que o
declarado:

```bash
curl -s -X POST "$API/manifests/$MTR/receive" \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"received_weight_kg": 1800}' \
  | jq -c '.data | {status, weight_divergence_pct, emissions: .transport_emissions | {status, kg_co2e, wtt_kg_co2e, ttw_kg_co2e}}'
```

```json
{"status":"recebido","weight_divergence_pct":10,"emissions":{"status":"final","kg_co2e":25.655,"wtt_kg_co2e":4.857,"ttw_kg_co2e":20.798}}
```

No recebimento, as emissões são recalculadas com o peso recebido
(1,8 t × 150 km = 270 t·km) e **congeladas**: se a tabela de fatores mudar
depois, este MTR continua com 25,655 kg CO2e.

**6. Consulte a trilha de auditoria.** Cada passo virou um evento: o despacho
registra o fator usado, o recebimento registra as emissões, e a divergência
acima de 5% ficou sinalizada:

```bash
curl -s "$API/manifests/$MTR/history" | jq -c '.data[] | {type, payload}'
```

```json
{"type":"manifesto.emitido","payload":{"numero":"2026-000001","peso_total_kg":2000,"contem_perigosos":false}}
{"type":"manifesto.despachado","payload":{"fator":{"fonte":"DEFRA","versao":"2025","referencia":"HGV (all diesel) · Articulated (>33t) · Average laden","ttw_kg_co2e_por_tkm":0.07703,"wtt_kg_co2e_por_tkm":0.01799},"placa":"BRA2E19","tipo_veiculo":"carreta"}}
{"type":"manifesto.recebido","payload":{"emissoes":{"ttw_kg_co2e":20.798,"wtt_kg_co2e":4.857,"total_kg_co2e":25.655},"peso_recebido_kg":1800,"divergencia_percentual":10,"divergencia_acima_do_limite":true}}
```

**7. Gere o relatório de emissões** do mês corrente. Entram só os MTRs
recebidos no período, com os valores congelados. As datas da API estão em UTC,
por isso o `date -u`:

```bash
curl -s "$API/reports/emissions?from=$(date -u +%Y-%m-01)&to=$(date -u +%F)" | jq -c '.data'
```

```json
[{"generator_id":"…","generator":"Indústria Exemplo S.A.","manifests":1,"weight_kg":1800,"kg_co2e":25.655,"wtt_kg_co2e":4.857,"ttw_kg_co2e":20.798}]
```

**8. Veja uma regra barrando uma ação.** Um MTR já recebido não pode ser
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
| `GET` | `/api/manifests/{id}` | | Consulta um MTR, com as emissões (estimadas ou finais) |
| `POST` | `/api/manifests/{id}/dispatch` | `vehicle_plate`, `vehicle_type` | Despacha e congela o fator de emissão |
| `POST` | `/api/manifests/{id}/receive` | `received_weight_kg` | Registra o recebimento |
| `POST` | `/api/manifests/{id}/cancel` | `reason` (mín. 10 caracteres) | Cancela (só se ainda emitido) |
| `GET` | `/api/manifests/{id}/history` | | Trilha de auditoria |
| `GET` | `/api/reports/emissions?from=AAAA-MM-DD&to=AAAA-MM-DD` | | Emissões por gerador no período (WTT, TTW e total) |
| `GET` | `/api/emission-factors?at=AAAA-MM-DD` | | Fatores vigentes hoje, ou na data de `at` |

Cada item de `items[]` tem `ibama_code`, `description`, `class` (`I`, `IIA`
ou `IIB`) e `quantity_kg`. O campo `role` aceita `gerador`, `transportador`
ou `destinador`. O campo `vehicle_type` aceita `vuc`, `toco`, `truck`,
`carreta`, `bitrem` ou `rodotrem`.

No MTR, `transport_emissions` é `null` enquanto ele está emitido. Depois do
despacho, traz `status` (`estimada` em transporte, `final` depois do
recebimento), `kg_co2e`, `wtt_kg_co2e`, `ttw_kg_co2e` e o `factor` usado, com
fonte, versão e vigência.

### Erros

| Status | Quando | Corpo |
|---|---|---|
| `422` | Formato inválido (campo faltando, tipo errado) | `{"message": "…", "errors": {"campo": ["…"]}}` |
| `422` | Regra de negócio violada (CNPJ inválido, resíduo perigoso sem licença, nenhum fator vigente para o veículo…) | `{"message": "…"}` |
| `409` | Transição de status inválida (ex.: cancelar um MTR recebido) | `{"message": "…"}` |
| `404` | MTR ou empresa inexistente | `{"message": "…"}` |

### Configuração

| Variável | Padrão | Efeito |
|---|---|---|
| `ESG_WEIGHT_TOLERANCE` | `0.05` | Divergência de peso aceita (5%) antes de sinalizar na auditoria. |

### Fatores de emissão

Os fatores ficam em [`database/data/emission-factors.csv`](database/data/emission-factors.csv)
e são carregados pelo `EmissionFactorSeeder`. São dados de referência: sem
eles nenhum MTR pode ser despachado. Por isso, todo deploy precisa rodar
`php artisan db:seed --class=EmissionFactorSeeder`, que é idempotente.

Os valores vêm do DEFRA 2025 (caminhão a diesel, carga média), a mesma base
que a ferramenta do Programa Brasileiro GHG Protocol usa. A escolha da fonte,
o mapeamento dos tipos de veículo e as limitações estão no
[ADR 0004](docs/adr/0004-fatores-de-emissao-versionados.md). Para atualizar a
fonte, acrescente linhas novas ao CSV com outro `source_version` e
`valid_from`. Nunca edite as linhas existentes.

Contém informação do setor público licenciada sob a
[Open Government Licence v3.0](https://www.nationalarchives.gov.uk/doc/open-government-licence/version/3/).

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
| O despacho congela o fator vigente para o tipo de veículo; sem fator vigente, o despacho é recusado | [`Manifest::dispatch`](app/Domain/Manifest/Manifest.php), [`DispatchManifest`](app/Application/Manifest/DispatchManifest.php) |
| Emissões = toneladas × km × (WTT + TTW), congeladas no recebimento com o peso recebido | [`EmissionFactor`](app/Domain/Emission/EmissionFactor.php), [`Manifest::receive`](app/Domain/Manifest/Manifest.php) |
| Eventos de auditoria e fatores de emissão não podem ser alterados nem apagados | [`ManifestEventModel`](app/Infrastructure/Persistence/Eloquent/Models/ManifestEventModel.php), [`EmissionFactorModel`](app/Infrastructure/Persistence/Eloquent/Models/EmissionFactorModel.php) |

## Arquitetura

```
app/
├── Domain/          PHP puro: entidades, value objects, enums, interfaces
│   ├── Partner/     Partner, Cnpj, PartnerRole, PartnerRepository
│   ├── Manifest/    Manifest (agregado), WasteItem, ManifestStatus, eventos
│   └── Emission/    EmissionFactor, TransportEmissions, VehicleType, EmissionFactorRepository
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
- [ADR 0004](docs/adr/0004-fatores-de-emissao-versionados.md): fatores de emissão versionados (fonte, tipos de veículo, congelamento)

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
- **Fatores de emissão** vêm do DEFRA 2025, do Reino Unido, porque não há
  fonte brasileira oficial por tipo de veículo. Não há correção para o
  biodiesel brasileiro (B15), e bitrem e rodotrem usam o fator da carreta, o
  que os superestima (ver [ADR 0004](docs/adr/0004-fatores-de-emissao-versionados.md)).
- **Cadastro de veículos**: o despacho ainda recebe o tipo do veículo a cada
  vez. Com um cadastro (placa, tipo, combustível) ligado ao transportador,
  bastaria a placa.
- **Autenticação e multi-tenant**: saber quem chama a API e isolar os dados
  por cliente (empresa contratante). O cadastro de veículos e a integração
  abaixo dependem disso.
- **Integração com órgãos ambientais** (SINIR, sistemas estaduais): publicar
  os eventos via outbox + fila para enviar de forma assíncrona e com retry.
- **Front-end**: painel em Angular consumindo esta API.

## Uso de IA no desenvolvimento

O projeto foi desenvolvido com apoio de assistente de IA (Claude Code). O
[`CLAUDE.md`](CLAUDE.md) registra as convenções que o agente deve seguir
(domínio sem framework, TDD, testes em português). Toda sugestão passou por
revisão e pelos testes antes de entrar no código.
