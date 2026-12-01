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

Um MTR passa por estes status. Cada seta é uma ação, e só a empresa indicada
pode executá-la:

```
emitido ──despachar (transportador)──▶ em_transporte ──receber (destinador)──▶ recebido
   │
   └──cancelar (gerador)──▶ cancelado        (só enquanto ainda está emitido)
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

A API fica em http://localhost:8000/api e está pronta quando o log mostra
`Server running on [http://0.0.0.0:8000]`. Antes disso, o container roda as
migrations, carrega os fatores de emissão e cadastra quatro empresas de
exemplo (um gerador, um transportador e dois destinadores). Subir de novo não
duplica esses dados.

Em ambiente local (`APP_ENV=local`), o seed também cria um usuário de
demonstração para cada papel, todos com a senha `password`:

| E-mail | Empresa | Papel |
|---|---|---|
| `gerador@exemplo.test` | Indústria Exemplo S.A. | gerador |
| `transportador@exemplo.test` | Transportes Rota Verde Ltda | transportador |
| `destinador@exemplo.test` | Central de Tratamento Ambiental | destinador |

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

### Cadastrar uma empresa

Empresas e usuários não são criados pela API: o operador da plataforma cadastra
cada empresa com o seu primeiro usuário. A senha é gerada e mostrada uma única
vez:

```bash
docker compose exec app php artisan rastro:onboard-company \
  "Recicla Tudo Ltda" 45.723.174/0001-10 destinador admin@recicla.example --hazardous-license
```

O papel aceita `gerador`, `transportador` ou `destinador`. Sem Docker, rode
`php artisan rastro:onboard-company` direto.

## Passo a passo: o primeiro MTR

Com a API rodando, siga o ciclo completo de um MTR. Cada empresa age com o
próprio login, no seu papel: o gerador emite, o transportador despacha e o
destinador recebe. Os comandos usam `curl` e [`jq`](https://jqlang.org) para
guardar os tokens e os IDs em variáveis.

**1. Faça login** com os três usuários de demonstração. Cada token vale 30
dias e vai no header `Authorization` de toda chamada:

```bash
API=http://localhost:8000/api
token() {
  curl -s -X POST "$API/auth/tokens" -H 'Content-Type: application/json' \
    -d "{\"email\": \"$1\", \"password\": \"password\", \"device_name\": \"readme\"}" | jq -r '.token'
}
GERADOR="Authorization: Bearer $(token gerador@exemplo.test)"
TRANSPORTADOR="Authorization: Bearer $(token transportador@exemplo.test)"
DESTINADOR="Authorization: Bearer $(token destinador@exemplo.test)"
curl -s -H "$TRANSPORTADOR" "$API/me" | jq -c '.data | {email, company: .company.name, role: .company.role}'
```

```json
{"email":"transportador@exemplo.test","company":"Transportes Rota Verde Ltda","role":"transportador"}
```

**2. Escolha as empresas do MTR.** O gerador é a empresa do token, então só
falta escolher o transportador e o destinador no diretório de empresas, pelo
CNPJ das empresas que o seed cadastrou:

```bash
TRANSPORTADOR_ID=$(curl -s -H "$GERADOR" "$API/partners?role=transportador" | jq -r '.data[] | select(.cnpj == "11.444.777/0001-61") | .id')
DESTINADOR_ID=$(curl -s -H "$GERADOR" "$API/partners?role=destinador" | jq -r '.data[] | select(.cnpj == "12.345.678/0001-95") | .id')
```

**3. Emita o MTR** como gerador, com 2.000 kg de embalagens de papel
(Classe IIA) que vão viajar 150 km:

```bash
MTR=$(curl -s -H "$GERADOR" -X POST "$API/manifests" \
  -H 'Content-Type: application/json' \
  -d "{
    \"transporter_id\": \"$TRANSPORTADOR_ID\",
    \"receiver_id\": \"$DESTINADOR_ID\",
    \"distance_km\": 150,
    \"items\": [{\"ibama_code\": \"15 01 01\", \"description\": \"Embalagens de papel e cartão\", \"class\": \"IIA\", \"quantity_kg\": 2000}]
  }" | jq -r '.data.id')
```

A resposta (`201`) traz o MTR com `"status": "emitido"`, um número
sequencial por ano (`"2026-000001"`) e `"transport_emissions": null`: ainda
não há veículo, então não há como estimar as emissões.

O campo `available_actions` diz o que a empresa que consulta pode fazer
agora. Para o gerador, só cancelar; para o transportador, despachar:

```bash
curl -s -H "$GERADOR" "$API/manifests/$MTR" | jq -c '.data.available_actions'
curl -s -H "$TRANSPORTADOR" "$API/manifests/$MTR" | jq -c '.data.available_actions'
```

```json
["cancel"]
["dispatch"]
```

**4. Veja os fatores de emissão** de cada tipo de veículo. É o único endpoint
público, sem token. Uma carreta emite por tonelada-quilômetro bem menos que um
VUC:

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

**5. Cadastre o veículo** como transportador. O despacho só aceita veículos
da frota do transportador do MTR, e é o tipo cadastrado que define o fator de
emissão. A placa pode estar no padrão antigo (`ABC1234`) ou no Mercosul
(`BRA2E19`):

```bash
curl -s -H "$TRANSPORTADOR" -X POST "$API/vehicles" \
  -H 'Content-Type: application/json' \
  -d '{"vehicle_plate": "BRA2E19", "vehicle_type": "carreta"}' \
  | jq -c '.data | {vehicle_plate, vehicle_type, fuel}'
```

```json
{"vehicle_plate":"BRA2E19","vehicle_type":"carreta","fuel":"diesel"}
```

O combustível é `diesel` por padrão, o único com fator de emissão hoje. Uma
placa só pode estar ativa em uma frota: para trocar o veículo de
transportadora, a antiga o desativa com `DELETE /api/vehicles/{id}`.

**6. Despache** como transportador, informando só a placa. O MTR guarda o
veículo e o fator vigente hoje para o tipo dele, e a API passa a mostrar uma
estimativa com o peso declarado:

```bash
curl -s -H "$TRANSPORTADOR" -X POST "$API/manifests/$MTR/dispatch" \
  -H 'Content-Type: application/json' \
  -d '{"vehicle_plate": "BRA2E19"}' \
  | jq -c '.data | {status, emissions: .transport_emissions | {status, kg_co2e}}'
```

```json
{"status":"em_transporte","emissions":{"status":"estimada","kg_co2e":28.506}}
```

São 2 t × 150 km = 300 t·km, vezes (0,01799 + 0,07703).

**7. Registre o recebimento** como destinador. Ele pesou 1.800 kg, 10% a menos que o
declarado:

```bash
curl -s -H "$DESTINADOR" -X POST "$API/manifests/$MTR/receive" \
  -H 'Content-Type: application/json' \
  -d '{"received_weight_kg": 1800}' \
  | jq -c '.data | {status, weight_divergence_pct, emissions: .transport_emissions | {status, kg_co2e, wtt_kg_co2e, ttw_kg_co2e}}'
```

```json
{"status":"recebido","weight_divergence_pct":10,"emissions":{"status":"final","kg_co2e":25.655,"wtt_kg_co2e":4.857,"ttw_kg_co2e":20.798}}
```

No recebimento, as emissões são recalculadas com o peso recebido
(1,8 t × 150 km = 270 t·km) e **congeladas**: se a tabela de fatores mudar
depois, este MTR continua com 25,655 kg CO2e.

**8. Consulte a trilha de auditoria.** Qualquer uma das três empresas pode ver.
Cada passo virou um evento: o despacho registra o fator usado, o recebimento
registra as emissões, e a divergência acima de 5% ficou sinalizada. Cada evento
traz também `actor`, com a empresa e o usuário que agiram:

```bash
curl -s -H "$GERADOR" "$API/manifests/$MTR/history" | jq -c '.data[] | {type, payload}'
```

```json
{"type":"manifesto.emitido","payload":{"numero":"2026-000001","peso_total_kg":2000,"contem_perigosos":false}}
{"type":"manifesto.despachado","payload":{"fator":{"fonte":"DEFRA","versao":"2025","referencia":"HGV (all diesel) · Articulated (>33t) · Average laden","ttw_kg_co2e_por_tkm":0.07703,"wtt_kg_co2e_por_tkm":0.01799},"placa":"BRA2E19","tipo_veiculo":"carreta"}}
{"type":"manifesto.recebido","payload":{"emissoes":{"ttw_kg_co2e":20.798,"wtt_kg_co2e":4.857,"total_kg_co2e":25.655},"peso_recebido_kg":1800,"divergencia_percentual":10,"divergencia_acima_do_limite":true}}
```

**9. Gere o relatório de emissões** do mês corrente. O relatório é do gerador e
cobre só os MTRs dele recebidos no período, com os valores congelados. As datas da API estão em UTC,
por isso o `date -u`:

```bash
curl -s -H "$GERADOR" "$API/reports/emissions?from=$(date -u +%Y-%m-01)&to=$(date -u +%F)" | jq -c '.data'
```

```json
[{"generator_id":"…","generator":"Indústria Exemplo S.A.","manifests":1,"weight_kg":1800,"kg_co2e":25.655,"wtt_kg_co2e":4.857,"ttw_kg_co2e":20.798}]
```

**10. Veja uma regra barrando uma ação.** Um MTR já recebido não pode ser
cancelado:

```bash
curl -s -H "$GERADOR" -X POST "$API/manifests/$MTR/cancel" \
  -H 'Content-Type: application/json' \
  -d '{"reason": "Carga enviada por engano"}'
# 409 {"message":"Não é possível mudar o MTR de 'recebido' para 'cancelado'."}
```

**11. Veja o isolamento.** Cada ação é só do papel certo: o transportador não
pode registrar o recebimento (`403`), e uma empresa que não participa do MTR
nem sabe que ele existe (`404`):

```bash
curl -s -H "$TRANSPORTADOR" -X POST "$API/manifests/$MTR/receive" \
  -H 'Content-Type: application/json' -d '{"received_weight_kg": 1800}'
# 403 {"message":"Só o destinador do MTR pode registrar o recebimento."}
```

## Referência da API

Toda chamada leva `Authorization: Bearer <token>`, exceto o login e
`GET /api/emission-factors`. A API sempre responde em JSON.

Cada empresa só vê os MTRs de que participa (como gerador, transportador ou
destinador), e cada ação é só do papel indicado na tabela.

| Método | Rota | Corpo | O que faz |
|---|---|---|---|
| `POST` | `/api/auth/tokens` | `email`, `password`, `device_name` | Login: devolve `token` e `expires_at` (público, 5 tentativas por minuto) |
| `DELETE` | `/api/auth/tokens/current` | | Logout: revoga o token usado na chamada |
| `GET` | `/api/me` | | Usuário autenticado e a sua empresa |
| `PUT` | `/api/me/password` | `current_password`, `password`, `password_confirmation` | Troca a senha (mín. 12 caracteres) e revoga os outros tokens |
| `GET` | `/api/partners?role=transportador` | | Diretório de empresas (filtro por papel opcional) |
| `GET` | `/api/partners/{id}` | | Consulta uma empresa |
| `POST` | `/api/manifests` | `transporter_id`, `receiver_id`, `distance_km`, `items[]` | Emite um MTR (só gerador; o gerador é a empresa do token) |
| `GET` | `/api/manifests/{id}` | | Consulta um MTR, com as emissões (estimadas ou finais) |
| `POST` | `/api/manifests/{id}/dispatch` | `vehicle_plate` | Despacha com um veículo ativo da frota e congela o fator do tipo dele (só o transportador do MTR) |
| `POST` | `/api/manifests/{id}/receive` | `received_weight_kg` | Registra o recebimento (só o destinador do MTR) |
| `POST` | `/api/manifests/{id}/cancel` | `reason` (mín. 10 caracteres) | Cancela, enquanto emitido (só o gerador do MTR) |
| `GET` | `/api/manifests/{id}/history` | | Trilha de auditoria, com a empresa e o usuário de cada evento |
| `GET` | `/api/reports/emissions?from=AAAA-MM-DD&to=AAAA-MM-DD` | | Emissões dos MTRs do gerador no período (WTT, TTW e total); só gerador |
| `GET` | `/api/emission-factors?at=AAAA-MM-DD` | | Fatores vigentes hoje, ou na data de `at` (público) |
| `GET` | `/api/vehicles` | | Veículos ativos da própria frota (só transportador) |
| `POST` | `/api/vehicles` | `vehicle_plate`, `vehicle_type`, `fuel` (opcional, `diesel`) | Cadastra um veículo na própria frota (só transportador) |
| `DELETE` | `/api/vehicles/{id}` | | Desativa um veículo da própria frota e libera a placa (`204`) |

Cada item de `items[]` tem `ibama_code`, `description`, `class` (`I`, `IIA`
ou `IIB`) e `quantity_kg`. O campo `role` aceita `gerador`, `transportador`
ou `destinador`. O campo `vehicle_type` aceita `vuc`, `toco`, `truck`,
`carreta`, `bitrem` ou `rodotrem`.

No MTR, `transport_emissions` é `null` enquanto ele está emitido. Depois do
despacho, traz `status` (`estimada` em transporte, `final` depois do
recebimento), `kg_co2e`, `wtt_kg_co2e`, `ttw_kg_co2e` e o `factor` usado, com
fonte, versão e vigência.

`available_actions` lista as ações que a empresa autenticada pode executar no
status atual (`dispatch`, `receive` ou `cancel`). Use-o para decidir quais
botões mostrar, em vez de repetir as regras do ciclo de vida no cliente.

### Erros

| Status | Quando | Corpo |
|---|---|---|
| `422` | Formato inválido (campo faltando, tipo errado) | `{"message": "…", "errors": {"campo": ["…"]}}` |
| `422` | Regra de negócio violada (CNPJ inválido, resíduo perigoso sem licença, placa fora da frota ativa do transportador, nenhum fator vigente para o veículo…) | `{"message": "…"}` |
| `409` | Transição de status inválida (ex.: cancelar um MTR recebido), o MTR mudou por outra ação enquanto esta era processada, ou a placa já está ativa em uma frota | `{"message": "…"}` |
| `404` | MTR inexistente ou de que a empresa não participa; empresa inexistente | `{"message": "…"}` |
| `403` | O papel da empresa não permite a ação (ex.: o gerador tentando despachar, ou um transportador pedindo o relatório) | `{"message": "…"}` |
| `401` | Sem token, ou token inválido ou expirado | `{"message": "Não autenticado."}` |
| `429` | Mais de 5 tentativas de login por minuto | `{"message": "…"}` |

Numa ação sobre o MTR, as verificações seguem esta ordem, e a primeira que
falha define a resposta: quem age (`403`), depois o status atual (`409`),
depois os dados enviados (`422`). Cancelar um MTR já recebido responde `409`
mesmo com o motivo vazio, porque a ação é impossível de qualquer forma.

### Configuração

| Variável | Padrão | Efeito |
|---|---|---|
| `ESG_WEIGHT_TOLERANCE` | `0.05` | Divergência de peso aceita (5%) antes de sinalizar na auditoria. |
| `SANCTUM_TOKEN_EXPIRATION` | `43200` | Validade dos tokens, em minutos (30 dias). |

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
| Só as transições do diagrama de status são permitidas, cada uma pelo seu papel | [`ManifestTransition`](app/Domain/Manifest/ManifestTransition.php) |
| Número do MTR sequencial por ano, sem repetição nem buraco, mesmo com emissões simultâneas | [`EloquentManifestRepository::reserveNumber`](app/Infrastructure/Persistence/Eloquent/EloquentManifestRepository.php), [`IssueManifest`](app/Application/Manifest/IssueManifest.php) |
| Duas ações simultâneas no mesmo MTR: só a primeira vale, a outra recebe `409` | [`EloquentManifestRepository::save`](app/Infrastructure/Persistence/Eloquent/EloquentManifestRepository.php) |
| Datas coerentes (não recebe antes de despachar); se uma regra falha, o status não muda | [`Manifest`](app/Domain/Manifest/Manifest.php) |
| Placa no padrão antigo (`ABC1234`) ou Mercosul (`BRA2E19`) | [`VehiclePlate`](app/Domain/Vehicle/VehiclePlate.php) |
| Só transportador cadastra veículo; uma placa só fica ativa em uma frota | [`Vehicle`](app/Domain/Vehicle/Vehicle.php), [`EloquentVehicleRepository`](app/Infrastructure/Persistence/Eloquent/EloquentVehicleRepository.php) |
| O despacho só aceita veículo ativo da frota do transportador do MTR, e o tipo cadastrado define o fator | [`Manifest::dispatch`](app/Domain/Manifest/Manifest.php), [`DispatchManifest`](app/Application/Manifest/DispatchManifest.php) |
| Divergência de peso acima da tolerância é sinalizada na auditoria | [`Manifest::receive`](app/Domain/Manifest/Manifest.php) |
| O despacho congela o fator vigente para o tipo de veículo; sem fator vigente, o despacho é recusado | [`Manifest::dispatch`](app/Domain/Manifest/Manifest.php), [`DispatchManifest`](app/Application/Manifest/DispatchManifest.php) |
| Emissões = toneladas × km × (WTT + TTW), congeladas no recebimento com o peso recebido | [`EmissionFactor`](app/Domain/Emission/EmissionFactor.php), [`Manifest::receive`](app/Domain/Manifest/Manifest.php) |
| Cada ação só pelo papel da empresa no MTR; quem não participa não vê o MTR | [`Manifest`](app/Domain/Manifest/Manifest.php), [`VisibleManifests`](app/Application/Manifest/VisibleManifests.php) |
| Eventos de auditoria e fatores de emissão não podem ser alterados nem apagados | [`ManifestEventModel`](app/Infrastructure/Persistence/Eloquent/Models/ManifestEventModel.php), [`EmissionFactorModel`](app/Infrastructure/Persistence/Eloquent/Models/EmissionFactorModel.php) |

## Arquitetura

```
app/
├── Domain/          PHP puro: entidades, value objects, enums, interfaces
│   ├── Partner/     Partner, Cnpj, PartnerRole, PartnerRepository
│   ├── Manifest/    Manifest (agregado), ManifestStatus, ManifestTransition,
│   │                Dispatch, Receipt, WasteItem, eventos
│   ├── Vehicle/     Vehicle, VehiclePlate, VehicleRepository
│   └── Emission/    EmissionFactor, TransportEmissions, VehicleType, EmissionFactorRepository
├── Application/     Casos de uso: RegisterPartner, IssueManifest, DispatchManifest,
│                    ReceiveManifest, CancelManifest, EmissionsByGenerator,
│                    RegisterVehicle, ListFleet, DeactivateVehicle
├── Infrastructure/  Eloquent (repositórios e modelos), relógio, gerador de UUID
├── Http/            Controllers finos, FormRequests, Resources
└── Console/         Comando de onboarding de empresas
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
- [ADR 0005](docs/adr/0005-autenticacao-e-isolamento.md): autenticação com Sanctum e isolamento por participação no MTR
- [ADR 0006](docs/adr/0006-ciclo-de-vida-do-mtr.md): ciclo de vida do MTR como máquina de estados, com travamento otimista
- [ADR 0007](docs/adr/0007-cadastro-de-veiculos.md): cadastro de veículos por transportador e despacho pela placa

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

- **Fatores de emissão** vêm do DEFRA 2025, do Reino Unido, porque não há
  fonte brasileira oficial por tipo de veículo. Não há correção para o
  biodiesel brasileiro (B15), e bitrem e rodotrem usam o fator da carreta, o
  que os superestima (ver [ADR 0004](docs/adr/0004-fatores-de-emissao-versionados.md)).
- **Veículos**: o cadastro não guarda RNTRC (registro da ANTT) nem a aptidão
  para transportar resíduos perigosos (CIPP/CIV), e um MTR com resíduo Classe I
  ainda pode sair em qualquer veículo da frota
  (ver [ADR 0007](docs/adr/0007-cadastro-de-veiculos.md)).
- **Relatórios por papel**: só o gerador tem relatório de emissões; transportador
  e destinador recebem `403`.
- **Vínculos e papéis**: hoje cada usuário é de uma única empresa e cada CNPJ
  tem um papel. Consultorias que atendem várias empresas, convites e
  verificação de posse do CNPJ ficam para depois
  (ver [ADR 0005](docs/adr/0005-autenticacao-e-isolamento.md)).
- **Integração com órgãos ambientais** (SINIR, sistemas estaduais): publicar
  os eventos via outbox + fila para enviar de forma assíncrona e com retry.
- **Front-end**: painel em Angular consumindo esta API.

## Uso de IA no desenvolvimento

O projeto foi desenvolvido com apoio de assistente de IA (Claude Code). O
[`CLAUDE.md`](CLAUDE.md) registra as convenções que o agente deve seguir
(domínio sem framework, TDD, testes em português). Toda sugestão passou por
revisão e pelos testes antes de entrar no código.
