# ADR 0004 — Fatores de emissão versionados

**Status:** aceito

## Contexto

As emissões do transporte eram calculadas na hora da leitura com um fator
único e ilustrativo (`ESG_TRANSPORT_FACTOR = 0,1 kg CO2e/t·km`). Dois problemas:

- **Auditabilidade:** mudar o fator mudava o CO2e de todos os MTRs antigos,
  inclusive os de relatórios já entregues.
- **Precisão:** um VUC emite por tonelada-quilômetro várias vezes o que emite
  uma carreta; um fator único não distingue isso.

## Decisão

### Fonte: DEFRA 2025

Não há fonte brasileira oficial com fatores por t·km separados por tipo de
veículo: o ONTL/INFRA S.A. publica só um valor para o modo rodoviário inteiro.
Avaliamos:

| Fonte | Por que não (ou sim) |
|---|---|
| **DEFRA 2025** (governo do Reino Unido) | **Escolhida.** Fatores por classe de caminhão, com WTT e TTW separados. Licença Open Government Licence v3.0, que permite redistribuir. É a mesma base que a Ferramenta do Programa Brasileiro GHG Protocol (FGV) usa desde o ciclo 2023. |
| GLEC Framework v3.1 | Melhor cobertura (porte, GNV, GNL, elétrico) e alinhado à ISO 14083, mas a licença proíbe uso comercial sem autorização por escrito. |
| Ferramenta PBGHG (FGV) | Acesso só mediante cadastro; sem licença de redistribuição declarada. |
| Branco et al. (ANPET, 2023) | Usa categorias brasileiras, mas é um artigo acadêmico e cobre só CO2 de escapamento. |

Usamos os fatores de **caminhão a diesel com carga média** ("HGV (all diesel),
Average laden"), em kg CO2e/t·km.

### Categorias de veículo

A API usa o vocabulário do transportador brasileiro, mapeado para as classes
do DEFRA em [`database/data/emission-factors.csv`](../../database/data/emission-factors.csv).
O mapeamento é decisão nossa:

| `vehicle_type` | Veículo típico | Classe DEFRA | WTT | TTW |
|---|---|---|---|---|
| `vuc` | Veículo Urbano de Carga | Rigid (>3.5 - 7.5 tonnes) | 0,12296 | 0,52761 |
| `toco` | Caminhão de 2 eixos | Rigid (>7.5 tonnes-17 tonnes) | 0,09246 | 0,36362 |
| `truck` | Caminhão de 3 eixos | Rigid (>17 tonnes) | 0,03736 | 0,17146 |
| `carreta` | Cavalo mecânico + semirreboque | Articulated (>33t) | 0,01799 | 0,07703 |
| `bitrem` | Cavalo + 2 semirreboques | Articulated (>33t) | 0,01799 | 0,07703 |
| `rodotrem` | Cavalo + 2 semirreboques com dolly | Articulated (>33t) | 0,01799 | 0,07703 |

### O que o número inclui

Gravamos as duas parcelas e reportamos a soma:

- **WTT** (*well-to-tank*): extração, refino e transporte do combustível.
- **TTW** (*tank-to-wheel*): queima no motor (escapamento).

A soma (WTW) é o que pedem a ISO 14083 e o GLEC.

**Não corrigimos para o B15** (15% de biodiesel no diesel brasileiro). Os
fatores do DEFRA refletem a mistura do Reino Unido, e qualquer correção seria
uma estimativa nossa sem fonte publicada, o que quebraria a auditabilidade.

### Versionamento

- Tabela `emission_factors` **somente inserção**, como a trilha de auditoria
  (ADR 0002): o modelo Eloquent bloqueia `update` e `delete`.
- Não há `valid_to`, porque fechar uma vigência exigiria `update`. **Vale o
  fator com o maior `valid_from` que não seja posterior à data**, para o tipo
  de veículo e o combustível.
- Uma revisão da fonte (ex.: DEFRA 2026) entra como linhas novas no CSV com
  outro `source_version` e `valid_from`. O DEFRA 2025 usa `valid_from =
  2025-01-01`, pela convenção de "ano de reporte" do DEFRA.

### Congelamento

- **No despacho**, o MTR guarda o tipo de veículo e o fator vigente na data;
  o evento `manifesto.despachado` registra fonte, versão e valores.
- **No recebimento**, as emissões são calculadas com o peso recebido e gravadas
  no MTR e no evento `manifesto.recebido`.
- Em transporte, a API mostra uma estimativa com o peso declarado
  (`"status": "estimada"`); depois do recebimento, o valor congelado
  (`"status": "final"`). O relatório soma só valores finais.
- Despacho sem fator vigente para o tipo de veículo é **recusado** (`422`): um
  valor padrão silencioso é pior que um erro explícito num sistema auditável.

### Carga dos fatores

Os fatores vêm do CSV versionado, carregado pelo `EmissionFactorSeeder`
(idempotente). São dados de referência: o deploy precisa rodar
`php artisan db:seed --class=EmissionFactorSeeder`. Não há escrita pela API;
`GET /api/emission-factors` é somente leitura.

### MTRs anteriores

A migration atribui aos MTRs já despachados o fator **`legado-ilustrativo`**:
TTW = o `ESG_TRANSPORT_FACTOR` em uso (padrão 0,1), WTT = 0 e sem tipo de
veículo, para que nenhum despacho novo o escolha. Os recebidos têm as emissões
congeladas com ele. O legado não tem a parcela WTT, e a resposta da API mostra
a fonte de cada número.

## Consequências

- Mudar ou acrescentar fatores nunca altera um MTR já despachado.
- **Bitrem e rodotrem ficam superestimados**: herdam o fator da carreta porque
  o DEFRA não tem classe acima de 33 t, e combinações maiores emitem menos por
  tonelada.
- Os fatores são europeus (frota e mistura de combustível do Reino Unido).
- Quebra de contrato: o despacho exige `vehicle_type`; a resposta troca
  `transport_emissions_kg_co2e` pelo objeto `transport_emissions`; o relatório
  passa a ter chaves em inglês e as colunas WTT/TTW.

## Próximos passos

- **Cadastro de veículos** (placa, tipo, combustível) ligado ao transportador,
  para o despacho informar só a placa. Depende de autenticação.
- **Outros combustíveis** (GNV, GNL, elétrico): exigem outra fonte, como o
  GLEC com autorização do Smart Freight Centre.
- **Correção para o B15**, se surgir fonte oficial com fatores para a mistura
  brasileira.

## Fontes

- DEFRA/DESNZ, *Greenhouse gas reporting: conversion factors 2025*:
  https://www.gov.uk/government/publications/greenhouse-gas-reporting-conversion-factors-2025
  (contém informação do setor público licenciada sob a Open Government Licence v3.0)
- Programa Brasileiro GHG Protocol, comunicado da Ferramenta (ciclo 2023), que
  adota DEFRA 2022 para t·km:
  https://eaesp.fgv.br/sites/default/files/legacy/u641/comunicado_ferramenta.pdf
- Smart Freight Centre, *GLEC Framework v3.1* (2024)
- Branco et al., *Transportes* (ANPET), 2023:
  https://transportes.anpet.org.br/anpet/article/download/2415/1011
