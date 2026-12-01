# ADR 0006 — Ciclo de vida do MTR como máquina de estados

**Status:** aceito

## Contexto

O MTR tem quatro status (`emitido`, `em_transporte`, `recebido`,
`cancelado`) e três ações que os mudam. As regras estavam espalhadas:

- O `ManifestStatus` dizia quais status seguem cada um, mas não qual ação leva
  a qual status nem quem pode executá-la. O papel ficava em cada método do
  `Manifest`, com a sua própria mensagem.
- A ordem das verificações variava por ação. Cancelar um MTR já recebido com o
  motivo vazio respondia `422` (motivo curto), escondendo que a ação era
  impossível.
- Os dados de cada status eram sete campos anuláveis soltos. Nada impedia um
  MTR `recebido` sem data de recebimento.
- Duas requisições podiam carregar o mesmo MTR emitido, passar pela verificação
  de status e gravar. A última vencia, e a trilha de auditoria registrava um
  despacho e um cancelamento para o mesmo MTR.

## Decisão

### A tabela de transições

`ManifestTransition` é a única fonte das regras do ciclo de vida. Para cada
ação, diz o status de origem, o de destino, o papel que a executa e o evento de
auditoria que ela registra:

| Transição | De | Para | Quem | Evento |
|---|---|---|---|---|
| `Dispatch` | `emitido` | `em_transporte` | transportador do MTR | `manifesto.despachado` |
| `Receive` | `em_transporte` | `recebido` | destinador do MTR | `manifesto.recebido` |
| `Cancel` | `emitido` | `cancelado` | gerador do MTR | `manifesto.cancelado` |

A emissão não é uma transição: ela cria o MTR já no status inicial.

Toda ação do `Manifest` começa com `assertAllowed()` e termina com `complete()`:

1. `assertAllowed` verifica quem age (`403`) e depois se o status atual permite a ação
   (`409`).
2. A ação valida os próprios dados (`422`): placa, peso, datas, fator, motivo.
3. `complete` muda o status e registra o evento. Nada muda antes desse ponto,
   então uma ação recusada deixa o MTR como estava.

`availableTransitionsFor(Actor)` lê a mesma tabela para dizer o que uma empresa
pode fazer agora; a API expõe isso em `available_actions`.

### Os dados de cada status

`Dispatch` (data, placa, fator de emissão) e `Receipt` (data, peso, emissões
finais) agrupam os dados que nascem com cada transição. O tipo de veículo vem
do fator congelado, em vez de ser guardado duas vezes.

Ao reconstituir um MTR do banco, o status precisa bater com os dados: emitido
sem despacho, em transporte com despacho e sem recebimento, recebido com os
dois, cancelado com motivo e sem despacho. Se não bater, a leitura falha
(`InconsistentManifestStateException`, erro 500) em vez de servir um MTR pela
metade, porque é um documento regulatório.

### Concorrência: travamento otimista

O MTR tem uma `version`, igual ao número de eventos da sua trilha. O
repositório só grava se a versão no banco ainda for a que foi carregada; se
outra ação gravou antes, responde `409` e nada da ação perdedora é gravado.
Os MTRs existentes recebem a versão pela contagem dos eventos.

Escolhemos o travamento otimista em vez de `SELECT … FOR UPDATE` porque o
conflito é raro (duas empresas agindo no mesmo MTR no mesmo instante) e não
exige manter a transação aberta durante as validações.

## Alternativas descartadas

- **Pacotes de workflow** (Symfony Workflow, `spatie/laravel-model-states`):
  colocariam uma dependência externa no domínio, que é PHP puro (ADR 0001),
  para três transições.
- **State pattern, com uma classe por status:** quatro classes e despacho
  polimórfico para uma tabela que cabe num `match`.
- **Saga:** resolve transações distribuídas entre serviços com bancos próprios,
  com compensação a cada passo. Aqui cada transição é uma transação local no
  mesmo MySQL, e um passo que falha não exige desfazer o anterior. Volta a ser
  avaliada se houver integração com um sistema externo, como o MTR oficial do
  SINIR; o primeiro passo nesse caso seria um *transactional outbox* a partir
  de `manifest_events`.

## Consequências

- Uma ação nova sobre o MTR é um caso novo em `ManifestTransition` mais um
  método no `Manifest` que chama `assertAllowed` e `complete`.
- Clientes deixam de repetir as regras do ciclo de vida: usam
  `available_actions`.
- Ações simultâneas no mesmo MTR podem receber `409` e precisam consultar o MTR
  de novo antes de repetir.
- Dados inconsistentes no banco tornam o MTR ilegível até serem corrigidos.
