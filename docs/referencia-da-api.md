# Referência da API

Todos os endpoints, campos, erros e configurações da API. Para ver as chamadas
em sequência, com exemplos reais, siga o [Passo a passo](passo-a-passo.md).

> [!NOTE]
> A API sempre responde em [JSON](https://developer.mozilla.org/pt-BR/docs/Glossary/JSON).
> Toda chamada leva o header `Authorization: Bearer <token>`. As exceções são o
> login e `GET /api/emission-factors`.

## Quem vê o quê

- Cada empresa só vê os MTRs de que participa, como gerador, transportador ou
  destinador.
- Cada ação só pode ser feita pelo papel indicado nas tabelas abaixo.
- Uma empresa que não participa de um MTR recebe `404`, como se ele não
  existisse.

Os detalhes estão no [ADR 0005](adr/0005-autenticacao-e-isolamento.md).

## Endpoints

### Autenticação e conta

A autenticação usa tokens do [Laravel Sanctum](https://laravel.com/docs/12.x/sanctum).

| Método | Rota | Corpo | O que faz |
|---|---|---|---|
| `POST` | `/api/auth/tokens` | `email`, `password`, `device_name` | Login: devolve `token` e `expires_at`. É público e aceita 5 tentativas por minuto |
| `DELETE` | `/api/auth/tokens/current` | | Logout: revoga o token usado na chamada |
| `GET` | `/api/me` | | Usuário autenticado e a sua empresa |
| `PUT` | `/api/me/password` | `current_password`, `password`, `password_confirmation` | Troca a senha (mín. 12 caracteres) e revoga os outros tokens |

### Empresas

| Método | Rota | Corpo | O que faz |
|---|---|---|---|
| `GET` | `/api/partners?role=transportador` | | Diretório de empresas; o filtro por papel é opcional |
| `GET` | `/api/partners/{id}` | | Consulta uma empresa |

O campo `role` aceita `gerador`, `transportador` ou `destinador`.

### MTRs

| Método | Rota | Corpo | Quem pode | O que faz |
|---|---|---|---|---|
| `POST` | `/api/manifests` | `transporter_id`, `receiver_id`, `distance_km`, `items[]` | gerador | Emite um MTR; o gerador é a empresa do token |
| `GET` | `/api/manifests/{id}` | | participantes | Consulta um MTR, com as emissões estimadas ou finais |
| `POST` | `/api/manifests/{id}/dispatch` | `vehicle_plate` | transportador do MTR | Despacha com um veículo ativo da frota e congela o fator do tipo dele |
| `POST` | `/api/manifests/{id}/receive` | `received_weight_kg` | destinador do MTR | Registra o recebimento |
| `POST` | `/api/manifests/{id}/cancel` | `reason` (mín. 10 caracteres) | gerador do MTR | Cancela, só enquanto o MTR está emitido |
| `GET` | `/api/manifests/{id}/history` | | participantes | Trilha de auditoria, com a empresa e o usuário de cada evento |

Cada item de `items[]` tem quatro campos:

- `ibama_code`, no formato `15 01 01`;
- `description`;
- `class`: `I`, `IIA` ou `IIB`;
- `quantity_kg`.

<details>
<summary><strong>Campos da resposta de um MTR</strong></summary>

- **`transport_emissions`**: `null` enquanto o MTR está emitido. Depois do
  despacho, traz:
  - `status`: `estimada` durante o transporte, `final` depois do recebimento;
  - `kg_co2e`, `wtt_kg_co2e` e `ttw_kg_co2e`;
  - o `factor` usado, com fonte, versão e vigência.
- **`available_actions`**: as ações que a empresa autenticada pode executar
  no status atual (`dispatch`, `receive` ou `cancel`). Use-o para decidir
  quais botões mostrar, em vez de repetir as regras do ciclo de vida no
  cliente.
- **`vehicle_id`**: o veículo usado no despacho.
- **`weight_divergence_pct`**: a diferença percentual entre o peso declarado e
  o recebido.

</details>

### Frota de veículos

| Método | Rota | Corpo | O que faz |
|---|---|---|---|
| `GET` | `/api/vehicles` | | Veículos ativos da própria frota |
| `POST` | `/api/vehicles` | `vehicle_plate`, `vehicle_type`, `fuel` (opcional, padrão `diesel`) | Cadastra um veículo na própria frota |
| `DELETE` | `/api/vehicles/{id}` | | Desativa um veículo e libera a placa; responde `204` |

Todos os endpoints de frota são só para transportador.

- **Placa:** aceita o padrão antigo (`ABC1234`) e o Mercosul (`BRA2E19`), com
  ou sem hífen.
- **`vehicle_type`:** aceita `vuc`, `toco`, `truck`, `carreta`, `bitrem` ou
  `rodotrem`.

Os detalhes estão no [ADR 0007](adr/0007-cadastro-de-veiculos.md).

### Emissões

| Método | Rota | O que faz |
|---|---|---|
| `GET` | `/api/reports/emissions?from=AAAA-MM-DD&to=AAAA-MM-DD` | Emissões dos MTRs do gerador recebidos no período (WTT, TTW e total). Só gerador |
| `GET` | `/api/emission-factors?at=AAAA-MM-DD` | Fatores vigentes hoje, ou na data de `at`. Público |

## Erros

A API usa os [códigos de status HTTP](https://developer.mozilla.org/pt-BR/docs/Web/HTTP/Status)
padrão. Os mais comuns aqui:

| Status | Quando | Corpo |
|---|---|---|
| `422` | Formato inválido: campo faltando ou tipo errado | `{"message": "…", "errors": {"campo": ["…"]}}` |
| `422` | Regra de negócio violada: CNPJ inválido, resíduo perigoso sem licença, placa fora da frota ativa do transportador, nenhum fator vigente para o veículo… | `{"message": "…"}` |
| `409` | Transição de status inválida (ex.: cancelar um MTR recebido) | `{"message": "…"}` |
| `409` | O MTR mudou por outra ação enquanto esta era processada | `{"message": "…"}` |
| `409` | A placa já está ativa em uma frota | `{"message": "…"}` |
| `404` | MTR inexistente ou de que a empresa não participa; empresa inexistente | `{"message": "…"}` |
| `403` | O papel da empresa não permite a ação (ex.: o gerador tentando despachar, ou um transportador pedindo o relatório) | `{"message": "…"}` |
| `401` | Sem token, ou token inválido ou expirado | `{"message": "Não autenticado."}` |
| `429` | Mais de 5 tentativas de login por minuto | `{"message": "…"}` |

> [!TIP]
> Numa ação sobre o MTR, as verificações seguem uma ordem fixa, e a primeira
> que falha define a resposta:
>
> 1. quem age (`403`);
> 2. o status atual (`409`);
> 3. os dados enviados (`422`).
>
> Por isso, cancelar um MTR já recebido responde `409` mesmo com o motivo
> vazio: a ação é impossível de qualquer forma.

## Configuração

| Variável | Padrão | Efeito |
|---|---|---|
| `ESG_WEIGHT_TOLERANCE` | `0.05` | Divergência de peso aceita (5%) antes de sinalizar na auditoria |
| `SANCTUM_TOKEN_EXPIRATION` | `43200` | Validade dos tokens, em minutos (30 dias) |

## Fatores de emissão

Os fatores ficam em [`database/data/emission-factors.csv`](../database/data/emission-factors.csv)
e são carregados pelo `EmissionFactorSeeder`.

> [!WARNING]
> Os fatores são dados de referência: sem eles, nenhum MTR pode ser
> despachado. Todo deploy precisa rodar
> `php artisan db:seed --class=EmissionFactorSeeder`, que pode rodar de novo
> sem duplicar nada.

Os valores vêm dos [fatores de conversão do governo britânico (DEFRA) de 2025](https://www.gov.uk/government/collections/government-conversion-factors-for-company-reporting),
para caminhão a diesel com carga média. É a mesma base que a ferramenta do
[Programa Brasileiro GHG Protocol](https://eaesp.fgv.br/centros/centro-estudos-sustentabilidade/projetos/programa-brasileiro-ghg-protocol)
usa. A escolha da fonte, o mapeamento dos tipos de veículo e as limitações
estão no [ADR 0004](adr/0004-fatores-de-emissao-versionados.md).

Para atualizar a fonte, acrescente linhas novas ao CSV com outro
`source_version` e outro `valid_from`. As linhas existentes não mudam: é
assim que os MTRs antigos continuam com o fator que usaram.

Contém informação do setor público licenciada sob a
[Open Government Licence v3.0](https://www.nationalarchives.gov.uk/doc/open-government-licence/version/3/).
