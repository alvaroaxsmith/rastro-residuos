# Passo a passo: o primeiro MTR

Este guia percorre a vida inteira de um MTR, da emissão ao relatório de
emissões, fazendo chamadas reais à API. Cada empresa age com o próprio login e
no seu papel: o gerador emite, o transportador despacha e o destinador recebe.

> [!IMPORTANT]
> Antes de começar, a API precisa estar rodando. Veja
> [Como rodar](../README.md#como-rodar) no README.

## Do que você precisa

| Ferramenta | Para quê | Onde conseguir |
|---|---|---|
| Um terminal | Digitar os comandos | Já vem no macOS e no Linux; no Windows, use o [WSL](https://learn.microsoft.com/pt-br/windows/wsl/install) |
| [`curl`](https://curl.se/docs/manpage.html) | Fazer as chamadas HTTP à API | Já vem instalado na maioria dos sistemas |
| [`jq`](https://jqlang.org) | Ler o [JSON](https://developer.mozilla.org/pt-BR/docs/Glossary/JSON) das respostas e guardar IDs em variáveis | [jqlang.org/download](https://jqlang.org/download/) |

> [!TIP]
> Rode todos os passos **no mesmo terminal**. Os comandos guardam tokens e IDs
> em variáveis (`$GERADOR`, `$MTR`…), que somem quando o terminal fecha.

## O roteiro

```mermaid
flowchart LR
    L["1. Login"] --> E["2–3. Gerador<br/>emite o MTR"]
    E --> F["4. Fatores<br/>de emissão"]
    F --> V["5. Transportador<br/>cadastra o veículo"]
    V --> D["6. Transportador<br/>despacha"]
    D --> R["7. Destinador<br/>recebe"]
    R --> H["8. Trilha de<br/>auditoria"]
    H --> RE["9. Relatório<br/>de emissões"]
    RE --> X["10–11. Regras<br/>barrando ações"]
```

## 1. Faça login

Entre com os três usuários de demonstração. Cada token vale 30 dias e vai no
header `Authorization` de toda chamada:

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

## 2. Escolha as empresas do MTR

O gerador é a empresa do token. Falta escolher o transportador e o destinador
no diretório de empresas, pelo CNPJ das empresas que o seed cadastrou:

```bash
TRANSPORTADOR_ID=$(curl -s -H "$GERADOR" "$API/partners?role=transportador" | jq -r '.data[] | select(.cnpj == "11.444.777/0001-61") | .id')
DESTINADOR_ID=$(curl -s -H "$GERADOR" "$API/partners?role=destinador" | jq -r '.data[] | select(.cnpj == "12.345.678/0001-95") | .id')
```

## 3. Emita o MTR

O gerador emite um MTR com 2.000 kg de embalagens de papel (Classe IIA), que
vão viajar 150 km:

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

A resposta (`201`) traz:

- o MTR com `"status": "emitido"`;
- um número sequencial por ano (`"2026-000001"`);
- `"transport_emissions": null`, porque ainda não há veículo e, sem ele, não
  há como estimar as emissões.

O campo `available_actions` diz o que a empresa que consulta pode fazer
agora. O gerador só pode cancelar; o transportador, só despachar:

```bash
curl -s -H "$GERADOR" "$API/manifests/$MTR" | jq -c '.data.available_actions'
curl -s -H "$TRANSPORTADOR" "$API/manifests/$MTR" | jq -c '.data.available_actions'
```

```json
["cancel"]
["dispatch"]
```

## 4. Veja os fatores de emissão

Cada tipo de veículo tem o seu fator. Este é o único endpoint público, que não
pede token. Repare que uma carreta emite bem menos que um VUC por
tonelada-quilômetro:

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

## 5. Cadastre o veículo

O transportador cadastra o veículo na própria frota, porque o despacho só
aceita veículos da frota do transportador do MTR. É o tipo cadastrado que
define o fator de emissão. A placa pode estar no padrão antigo (`ABC1234`) ou
no Mercosul (`BRA2E19`):

```bash
curl -s -H "$TRANSPORTADOR" -X POST "$API/vehicles" \
  -H 'Content-Type: application/json' \
  -d '{"vehicle_plate": "BRA2E19", "vehicle_type": "carreta"}' \
  | jq -c '.data | {vehicle_plate, vehicle_type, fuel}'
```

```json
{"vehicle_plate":"BRA2E19","vehicle_type":"carreta","fuel":"diesel"}
```

O combustível é `diesel` por padrão, e é o único que tem fator de emissão
hoje.

> [!NOTE]
> Uma placa só pode estar ativa em uma frota por vez. Para o caminhão mudar de
> transportadora, a antiga precisa desativá-lo com `DELETE /api/vehicles/{id}`.

## 6. Despache

O transportador despacha informando só a placa. O MTR guarda o veículo e o
fator que vale hoje para o tipo dele, e a API passa a mostrar uma estimativa
calculada com o peso declarado:

```bash
curl -s -H "$TRANSPORTADOR" -X POST "$API/manifests/$MTR/dispatch" \
  -H 'Content-Type: application/json' \
  -d '{"vehicle_plate": "BRA2E19"}' \
  | jq -c '.data | {status, emissions: .transport_emissions | {status, kg_co2e}}'
```

```json
{"status":"em_transporte","emissions":{"status":"estimada","kg_co2e":28.506}}
```

A conta: 2 t × 150 km = 300 t·km, vezes (0,01799 + 0,07703).

## 7. Registre o recebimento

O destinador registra o recebimento. Ele pesou 1.800 kg, 10% a menos que o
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
(1,8 t × 150 km = 270 t·km) e **congeladas**.

> [!TIP]
> "Congelar" quer dizer que o número não muda mais. Se a tabela de fatores for
> atualizada amanhã, este MTR continua com 25,655 kg CO₂e, e o relatório de
> ontem bate com o de hoje.

## 8. Consulte a trilha de auditoria

Qualquer uma das três empresas pode ver a trilha. Cada passo virou um evento:

- o despacho registra o fator usado;
- o recebimento registra as emissões;
- a divergência de peso, acima de 5%, ficou sinalizada.

Cada evento traz também `actor`, com a empresa e o usuário que agiram:

```bash
curl -s -H "$GERADOR" "$API/manifests/$MTR/history" | jq -c '.data[] | {type, payload}'
```

```json
{"type":"manifesto.emitido","payload":{"numero":"2026-000001","peso_total_kg":2000,"contem_perigosos":false}}
{"type":"manifesto.despachado","payload":{"fator":{"fonte":"DEFRA","versao":"2025","referencia":"HGV (all diesel) · Articulated (>33t) · Average laden","ttw_kg_co2e_por_tkm":0.07703,"wtt_kg_co2e_por_tkm":0.01799},"placa":"BRA2E19","tipo_veiculo":"carreta"}}
{"type":"manifesto.recebido","payload":{"emissoes":{"ttw_kg_co2e":20.798,"wtt_kg_co2e":4.857,"total_kg_co2e":25.655},"peso_recebido_kg":1800,"divergencia_percentual":10,"divergencia_acima_do_limite":true}}
```

## 9. Gere o relatório de emissões

O relatório é do gerador e cobre só os MTRs dele recebidos no período, com os
valores congelados. Este exemplo pede o mês corrente. As datas da API estão em
UTC, por isso o `date -u`:

```bash
curl -s -H "$GERADOR" "$API/reports/emissions?from=$(date -u +%Y-%m-01)&to=$(date -u +%F)" | jq -c '.data'
```

```json
[{"generator_id":"…","generator":"Indústria Exemplo S.A.","manifests":1,"weight_kg":1800,"kg_co2e":25.655,"wtt_kg_co2e":4.857,"ttw_kg_co2e":20.798}]
```

## 10. Veja uma regra barrando uma ação

Um MTR já recebido não pode ser cancelado:

```bash
curl -s -H "$GERADOR" -X POST "$API/manifests/$MTR/cancel" \
  -H 'Content-Type: application/json' \
  -d '{"reason": "Carga enviada por engano"}'
# 409 {"message":"Não é possível mudar o MTR de 'recebido' para 'cancelado'."}
```

## 11. Veja o isolamento

Cada ação só pode ser feita pelo papel certo:

- o transportador não pode registrar o recebimento (`403`);
- uma empresa que não participa do MTR nem fica sabendo que ele existe (`404`).

O exemplo mostra o primeiro caso:

```bash
curl -s -H "$TRANSPORTADOR" -X POST "$API/manifests/$MTR/receive" \
  -H 'Content-Type: application/json' -d '{"received_weight_kg": 1800}'
# 403 {"message":"Só o destinador do MTR pode registrar o recebimento."}
```

<details>
<summary><strong>O que significam os números 201, 403, 404, 409…?</strong></summary>

São [códigos de status HTTP](https://developer.mozilla.org/pt-BR/docs/Web/HTTP/Status),
a forma padrão de uma API dizer como foi o pedido. Os que começam com 2 são
sucesso; os que começam com 4 indicam que o pedido não pôde ser atendido. O
significado de cada um nesta API está em
[Referência da API → Erros](referencia-da-api.md#erros).

</details>

## E agora?

- Veja todos os endpoints na [Referência da API](referencia-da-api.md).
- Entenda por que o MTR só anda nessa ordem no
  [ADR 0006](adr/0006-ciclo-de-vida-do-mtr.md).
- Cadastre uma empresa sua com o comando de onboarding (veja o
  [README](../README.md#cadastrar-uma-empresa-de-verdade)).
