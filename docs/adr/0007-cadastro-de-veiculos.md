# ADR 0007 — Cadastro de veículos e despacho pela placa

**Status:** aceito

## Contexto

O despacho recebia a placa e o tipo do veículo digitados a cada vez, e o tipo
escolhia o fator de emissão (ADR 0004). Nada impedia o transportador de declarar
`carreta` para um caminhão `toco`. Isso subestimava a emissão, que é o dado
central do produto. Com a autenticação (ADR 0005), o veículo passou a poder
pertencer a uma empresa.

## Decisão

### A frota é do transportador

- Só empresa com papel `transportador` cadastra veículos, pela própria API
  (`POST /api/vehicles`). As outras recebem `403`. A frota muda com frequência,
  e depender do operador da plataforma travaria o despacho.
- O veículo tem placa, tipo e combustível. O combustível é opcional e por
  enquanto só aceita `diesel`, o único com fator. O campo já existe para quando
  entrarem outros combustíveis.
- Cada transportador vê só a própria frota (`GET /api/vehicles`). Gerador e
  destinador veem a placa e o tipo dentro do MTR, não a frota.

### Uma placa ativa por vez

Um veículo físico está em uma frota por vez. A placa é única **entre os
veículos ativos de todas as frotas**: uma coluna `active_plate`, com índice
único, guarda a placa enquanto o veículo está ativo e fica nula na desativação.
O índice é a garantia, inclusive contra dois cadastros simultâneos. Placa
ocupada responde `409` sem dizer em qual frota ela está, para não revelar a
frota dos concorrentes.

### Sem edição: desativar e cadastrar de novo

`DELETE /api/vehicles/{id}` desativa o veículo. O registro continua existindo,
porque os MTRs despachados apontam para ele. Para corrigir um tipo cadastrado
errado, o transportador desativa e cadastra de novo. Os MTRs já despachados não
mudam, porque congelam placa, tipo e fator. Desativar um veículo com MTR em
transporte é permitido: o recebimento usa o fator congelado.

Veículo de outra frota ou já desativado responde `404` no `DELETE`.

### Despacho pela placa

- O payload de `/dispatch` tem só `vehicle_plate`. A placa precisa ser de um
  veículo **ativo da frota do transportador do MTR**; senão responde `422`,
  com a mesma mensagem para placa inexistente e placa de outra frota.
- O fator vem do tipo cadastrado.
- O `Manifest` recebe o `Vehicle` e confere, no domínio, que ele é da frota do
  transportador do MTR e está ativo.
- O MTR congela placa, tipo e fator, como antes, e guarda o `vehicle_id`, que
  permite um relatório do transportador por veículo. Os MTRs antigos ficam com
  `vehicle_id` nulo.
- Para manter a ordem `403` → `409` → `422` (ADR 0006), o caso de uso chama
  `Manifest::assertAllowed` antes de buscar o veículo e o fator. O gerador que
  tenta despachar recebe `403`, e não um `422` sobre a placa.

A validação e a normalização da placa (`bra-2e19` → `BRA2E19`) ficam no value
object `VehiclePlate`, usado no cadastro e no despacho.

## Consequências

- Quebra de contrato: `/dispatch` não lê mais `vehicle_type`, e o veículo
  precisa estar cadastrado antes do primeiro despacho.
- O tipo que define a emissão é escolhido uma vez, no cadastro, e não a cada
  despacho.
- O seed de demonstração não cria veículos. O [passo a passo](../passo-a-passo.md)
  cadastra o veículo antes do despacho.

## Próximos passos

- **Aptidão para resíduos perigosos:** o MTR com resíduo Classe I exige
  veículo com inspeção para produtos perigosos (CIPP/CIV, com validade). Hoje
  qualquer veículo ativo da frota despacha qualquer MTR.
- **RNTRC** (registro da ANTT) da transportadora e do veículo.
- **Relatório do transportador por veículo**, a partir do `vehicle_id`.
- **Outros combustíveis**, quando houver fonte de fatores (ADR 0004).
