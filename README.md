<div align="center">

# ♻️ Rastro Resíduos

**Do gerador ao destino final: cada carga de resíduo rastreada, auditada e
com a sua pegada de carbono calculada.**

[![CI](https://github.com/alvaroaxsmith/rastro-residuos/actions/workflows/ci.yml/badge.svg)](https://github.com/alvaroaxsmith/rastro-residuos/actions/workflows/ci.yml)
![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![Laravel 12](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white)
![MySQL 8.4](https://img.shields.io/badge/MySQL-8.4-4479A1?logo=mysql&logoColor=white)
![Docker](https://img.shields.io/badge/Docker-pronto-2496ED?logo=docker&logoColor=white)

[O que é](#o-que-é) ·
[Como funciona](#como-funciona) ·
[Como rodar](#como-rodar) ·
[Arquitetura](#arquitetura) ·
[Documentação](#mapa-da-documentação)

</div>

---

## O que é

Toda empresa que gera resíduos no Brasil responde por eles até o destino
final. É o que diz a
[Política Nacional de Resíduos Sólidos](https://www.planalto.gov.br/ccivil_03/_ato2007-2010/2010/lei/l12305.htm).
Cada carga que sai da fábrica viaja acompanhada de um documento, o
[**MTR** (Manifesto de Transporte de Resíduos)](https://mtr.sinir.gov.br/),
que diz o que está sendo levado, por quem e para onde.

O **Rastro Resíduos** é uma [API](https://developer.mozilla.org/pt-BR/docs/Glossary/API),
um serviço que outros sistemas consultam pela internet. Ele cuida de três
coisas:

| | O que faz | Por que importa |
|---|---|---|
| 📄 | **Registra o MTR** do começo ao fim: emissão, despacho e recebimento | A empresa prova para onde cada carga foi |
| 🔒 | **Guarda uma trilha de auditoria** que não pode ser alterada nem apagada | Fiscalização e auditoria confiam no histórico |
| 🌱 | **Calcula as emissões de CO₂e** do transporte de cada carga | A empresa fecha o seu inventário de gases de efeito estufa |

> [!NOTE]
> Este é um projeto de portfólio. Ele mostra como organizar um back-end com
> as regras de negócio separadas do framework, testes escritos antes do código
> e decisões registradas por escrito. Ainda não se integra ao sistema oficial
> do governo ([SINIR](https://sinir.gov.br/)).

## Como funciona

Três empresas participam de cada MTR, cada uma com o seu papel:

| Papel | Quem é | O que faz no sistema |
|---|---|---|
| 🏭 **Gerador** | A indústria que produz o resíduo | Emite o MTR, pode cancelá-lo e acompanha as emissões |
| 🚛 **Transportador** | A transportadora que leva a carga | Cadastra a frota e despacha o MTR com um dos seus caminhões |
| ♻️ **Destinador** | Aterro, recicladora ou incineradora | Recebe a carga e informa o peso que chegou |

Uma carga, do começo ao fim:

```mermaid
sequenceDiagram
    autonumber
    actor G as 🏭 Gerador
    actor T as 🚛 Transportador
    actor D as ♻️ Destinador
    participant R as Rastro Resíduos
    G->>R: Emite o MTR: o que vai, quanto pesa, para onde
    R-->>G: MTR nº 2026-000001, status "emitido"
    T->>R: Despacha informando a placa do caminhão
    R-->>T: Status "em transporte" e emissão estimada
    D->>R: Registra o recebimento e o peso medido
    R-->>D: Status "recebido" e emissão final, congelada
    G->>R: Pede o relatório de emissões do mês
    R-->>G: Total de CO₂e dos MTRs recebidos
```

### O ciclo de vida do MTR

Um MTR só anda para a frente, e cada passo só pode ser dado pela empresa
certa. Por baixo, essa regra é uma
[máquina de estados](https://pt.wikipedia.org/wiki/M%C3%A1quina_de_estados_finitos):

```mermaid
stateDiagram-v2
    direction LR
    [*] --> emitido: 🏭 gerador emite
    emitido --> em_transporte: 🚛 transportador despacha
    em_transporte --> recebido: ♻️ destinador recebe
    emitido --> cancelado: 🏭 gerador cancela
    recebido --> [*]
    cancelado --> [*]
```

> [!TIP]
> O sistema avisa a cada empresa o que ela pode fazer agora. Um aplicativo
> que use a API não precisa repetir essas regras: basta mostrar os botões
> que a API indicar.

### Como as emissões são calculadas

A conta usa o padrão de mercado para o
[Escopo 3 do GHG Protocol](https://ghgprotocol.org/corporate-value-chain-scope-3-standard),
as emissões que acontecem fora da empresa, na sua cadeia de valor:

```
emissões (kg CO₂e) = toneladas transportadas × quilômetros × fator do veículo
```

O **fator** diz quanto CO₂e um tipo de caminhão emite para levar 1 tonelada
por 1 km. Os valores vêm da
[tabela oficial do governo britânico (DEFRA)](https://www.gov.uk/government/collections/government-conversion-factors-for-company-reporting),
a mesma base que o
[Programa Brasileiro GHG Protocol](https://eaesp.fgv.br/centros/centro-estudos-sustentabilidade/projetos/programa-brasileiro-ghg-protocol)
usa.

<details>
<summary><strong>📊 Exemplo: 2 toneladas de papelão viajando 150 km de carreta</strong></summary>

| Momento | Peso usado | Conta | Resultado |
|---|---|---|---|
| No despacho, uma **estimativa** | 2.000 kg declarados | 2 t × 150 km × 0,09502 | 28,506 kg CO₂e |
| No recebimento, o valor **final** | 1.800 kg pesados no destino | 1,8 t × 150 km × 0,09502 | 25,655 kg CO₂e |

Depois do recebimento, o valor **congela**: se a tabela de fatores for
atualizada no ano seguinte, este MTR continua com 25,655 kg, e os relatórios
antigos não mudam. A diferença de 10% no peso também fica registrada na
auditoria, porque passa da tolerância de 5%.

</details>

### O que o sistema garante

- ☣️ **Resíduo perigoso** só viaja com transportador e destinador que tenham
  licença para isso.
- 🚫 **Cada empresa só faz o que o seu papel permite.** Quem não participa de
  um MTR nem fica sabendo que ele existe.
- 📜 **Nada se apaga.** Cada passo vira um registro permanente, com a empresa
  e a pessoa que agiu.
- 🔢 **Número único por ano** (`2026-000001`, `2026-000002`…), sem repetir nem
  pular, mesmo com centenas de MTRs emitidos ao mesmo tempo.
- ⚔️ **Duas ações ao mesmo tempo** no mesmo MTR: só a primeira vale, e a
  outra é avisada.
- 🚛 **Só caminhões da frota** do transportador podem levar a carga, e cada
  placa fica ativa em uma frota por vez.
- ⚖️ **Diferença de peso** acima de 5% entre o declarado e o recebido fica
  sinalizada.
- 🪪 **CNPJ validado**, inclusive o
  [novo CNPJ alfanumérico](https://www.gov.br/receitafederal/pt-br/acesso-a-informacao/acoes-e-programas/programas-e-atividades/cnpj-alfanumerico).

<details>
<summary><strong>📖 Glossário</strong></summary>

| Termo | O que significa |
|---|---|
| **MTR** | Manifesto de Transporte de Resíduos: o documento que acompanha uma carga. Tem número, itens, empresas envolvidas e status. Veja o [MTR no SINIR](https://mtr.sinir.gov.br/). |
| **Classe do resíduo** | `I` = perigoso; `IIA` = não perigoso e não inerte (ex.: papel, orgânicos); `IIB` = não perigoso e inerte (ex.: entulho). |
| **Código IBAMA** | Código do resíduo na lista brasileira, no formato `15 01 01`. O asterisco no fim (`15 01 10*`) marca resíduo perigoso. |
| **Licença para perigosos** | Autorização que transportador e destinador precisam ter para atuar em MTR com resíduo Classe I. |
| **Divergência de peso** | Diferença entre o peso declarado na emissão e o peso medido no recebimento. |
| **CO₂e** | CO₂ equivalente: todos os gases de efeito estufa convertidos numa unidade só, para poderem ser somados. |
| **Escopo 3** | Emissões indiretas, que acontecem na cadeia de valor da empresa. O transporte terceirizado de resíduos entra aqui ([GHG Protocol](https://ghgprotocol.org/scope-3-calculation-guidance-2)). |
| **Fator de emissão** | kg de CO₂e emitidos para levar 1 tonelada por 1 km (kg CO₂e/t·km). Depende do tipo de veículo. |
| **WTT e TTW** | As duas partes da emissão: **WTT** (*well-to-tank*, do poço ao tanque) é a produção do combustível; **TTW** (*tank-to-wheel*, do tanque à roda) é o escapamento. |
| **Tipo de veículo** | `vuc`, `toco`, `truck`, `carreta`, `bitrem` ou `rodotrem`. Define o fator usado. |
| **Placa** | Padrão antigo (`ABC1234`) ou Mercosul (`BRA2E19`). |

</details>

## Como rodar

O jeito mais simples é com o [Docker](https://docs.docker.com/get-started/docker-overview/),
que monta o sistema inteiro (API e banco de dados) com um comando. Não é
preciso instalar PHP nem MySQL.

### Antes de começar

| Você precisa de | Para quê | Como conseguir |
|---|---|---|
| **Docker Desktop** | Rodar a API e o banco de dados | [Instalar o Docker](https://docs.docker.com/get-started/get-docker/) |
| **Git** | Baixar o código | [Instalar o Git](https://git-scm.com/book/pt-br/v2) (ou baixe o ZIP pelo botão verde **Code** do GitHub) |
| **Um terminal** | Digitar os comandos | macOS: [Terminal](https://support.apple.com/pt-br/guide/terminal/apd5265185d-f365-44cb-8b09-71a064a42125/mac) · Windows: [WSL](https://learn.microsoft.com/pt-br/windows/wsl/install) · Linux: já vem instalado |

> [!IMPORTANT]
> Os comandos abaixo são para macOS e Linux. No Windows, rode-os dentro do
> [WSL](https://learn.microsoft.com/pt-br/windows/wsl/install).

### Passo 1: baixe o código

```bash
git clone https://github.com/alvaroaxsmith/rastro-residuos.git
cd rastro-residuos
```

### Passo 2: crie o arquivo de configuração

O `.env` guarda as configurações locais. O segundo comando gera a
`APP_KEY`, a chave que o Laravel usa para criptografar dados:

```bash
cp .env.example .env
sed -i.bak "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" .env && rm .env.bak
```

### Passo 3: suba o sistema

```bash
docker compose up --build
```

A primeira vez demora alguns minutos, porque o Docker baixa e monta tudo. A
API está pronta quando o terminal mostra:

```
Server running on [http://0.0.0.0:8000]
```

### Passo 4: confira no navegador

Abra http://localhost:8000/api/emission-factors. Se aparecer um texto com os
fatores de emissão de cada veículo, está funcionando. 🎉

> [!TIP]
> O sistema já começa com dados de exemplo:
>
> - quatro empresas: um gerador, um transportador e dois destinadores;
> - a tabela de fatores de emissão;
> - um usuário de demonstração por papel, todos com a senha `password`.
>
> Subir de novo não duplica esses dados.

| E-mail | Empresa | Papel |
|---|---|---|
| `gerador@exemplo.test` | Indústria Exemplo S.A. | 🏭 gerador |
| `transportador@exemplo.test` | Transportes Rota Verde Ltda | 🚛 transportador |
| `destinador@exemplo.test` | Central de Tratamento Ambiental | ♻️ destinador |

### Próximo passo: o primeiro MTR

👉 Siga o **[Passo a passo](docs/passo-a-passo.md)** para emitir, despachar e
receber um MTR de verdade, e ver as emissões calculadas no fim.

<details>
<summary><strong>⏹️ Como parar o sistema</strong></summary>

| Comando | O que faz |
|---|---|
| `Ctrl + C` no terminal | Para a API |
| `docker compose down` | Desliga tudo e mantém o banco de dados |
| `docker compose down -v` | Desliga tudo e **apaga o banco**; na próxima subida, começa do zero |

</details>

<a name="cadastrar-uma-empresa-de-verdade"></a>
<details>
<summary><strong>🏢 Cadastrar uma empresa de verdade</strong></summary>

A API não cria empresas nem usuários: quem cadastra é o operador da
plataforma, uma empresa por vez, com o seu primeiro usuário. A senha é gerada
e mostrada uma única vez:

```bash
docker compose exec app php artisan rastro:onboard-company \
  "Recicla Tudo Ltda" 45.723.174/0001-10 destinador admin@recicla.example --hazardous-license
```

O papel aceita `gerador`, `transportador` ou `destinador`. A opção
`--hazardous-license` indica que a empresa tem licença para resíduos
perigosos.

</details>

<details>
<summary><strong>💻 Rodar sem Docker</strong></summary>

Veja o [Guia de desenvolvimento](docs/desenvolvimento.md#rodar-sem-docker).

</details>

## Arquitetura

O código segue a
[Clean Architecture](https://blog.cleancoder.com/uncle-bob/2012/08/13/the-clean-architecture.html):
as regras de negócio ficam no centro, isoladas de banco de dados, framework e
internet. Funciona como um cartório:

```mermaid
flowchart LR
    C(["📱 Aplicativo<br/>ou sistema cliente"])
    subgraph API ["Rastro Resíduos"]
        direction LR
        H["🚪 Http<br/><i>o balcão</i>"]
        A["📋 Application<br/><i>o escrevente</i>"]
        D["⚖️ Domain<br/><i>o regulamento</i>"]
        I["🗄️ Infrastructure<br/><i>o arquivo</i>"]
    end
    DB[("MySQL")]
    C -->|pedido| H --> A --> D
    A --> I --> DB
    I -.->|segue as regras de| D
```

| Camada | No cartório | No código |
|---|---|---|
| ⚖️ **Domain** | O regulamento: o que pode e o que não pode | As regras do MTR, das empresas, dos veículos e das emissões, em [PHP](https://www.php.net/) puro, sem depender de nada externo |
| 📋 **Application** | O escrevente, que segue o roteiro de cada pedido | Um caso de uso por ação: emitir, despachar, receber, cancelar… |
| 🚪 **Http** | O balcão, que confere se o formulário está preenchido | Recebe a chamada, valida o formato e devolve a resposta em [JSON](https://developer.mozilla.org/pt-BR/docs/Glossary/JSON) |
| 🗄️ **Infrastructure** | O arquivo onde tudo fica guardado | Banco de dados [MySQL](https://dev.mysql.com/doc/refman/8.4/en/), relógio e geração de IDs |

> [!TIP]
> **Por que separar assim?** O regulamento não muda porque o cartório trocou
> de armário. Dá para trocar o banco de dados, o framework ou a forma de
> acesso sem reescrever as regras. E as regras podem ser testadas sozinhas, em
> milissegundos.

### Tecnologias

| Peça | Tecnologia | Para quê |
|---|---|---|
| Linguagem | [PHP 8.3](https://www.php.net/) | O código do sistema |
| Framework | [Laravel 12](https://laravel.com/docs/12.x) | Rotas, banco de dados e validação: a parte de entrega |
| Login | [Laravel Sanctum](https://laravel.com/docs/12.x/sanctum) | Tokens de acesso para cada usuário |
| Banco de dados | [MySQL 8.4](https://dev.mysql.com/doc/refman/8.4/en/) | Onde os MTRs e a auditoria ficam guardados |
| Ambiente | [Docker Compose](https://docs.docker.com/compose/) | Sobe tudo com um comando |
| Qualidade | [PHPUnit](https://phpunit.de/documentation.html), [Pint](https://laravel.com/docs/12.x/pint), [Larastan](https://github.com/larastan/larastan) | Testes, estilo e análise estática |
| Automação | [GitHub Actions](https://docs.github.com/pt/actions/about-github-actions/understanding-github-actions) | Roda todas as verificações a cada mudança |

### Como o projeto é construído

- 🧪 **Testes primeiro**
  ([TDD](https://martinfowler.com/bliki/TestDrivenDevelopment.html)): cada
  regra nasce de um teste que falha, escrito em português, como
  `placa_ativa_em_qualquer_frota_nao_pode_ser_cadastrada_de_novo`.
- 🤖 **Integração contínua**
  ([CI](https://martinfowler.com/articles/continuousIntegration.html)): cada
  mudança passa por estilo, análise estática e testes contra um MySQL real
  antes de entrar.
- 📝 **Decisões por escrito**: cada escolha importante vira um
  [ADR](https://adr.github.io/) (Architecture Decision Record), com o
  contexto, as opções consideradas e as consequências.

<details>
<summary><strong>🗂️ As decisões registradas (ADRs)</strong></summary>

| ADR | Decisão |
|---|---|
| [0001](docs/adr/0001-clean-architecture.md) | Domínio isolado do Laravel |
| [0002](docs/adr/0002-trilha-de-auditoria.md) | Trilha de auditoria que só aceita registros novos |
| [0003](docs/adr/0003-convencoes-de-codigo.md) | Convenções de código: nomes, classes, casos de uso, rotas |
| [0004](docs/adr/0004-fatores-de-emissao-versionados.md) | Fatores de emissão versionados: fonte, tipos de veículo, congelamento |
| [0005](docs/adr/0005-autenticacao-e-isolamento.md) | Login com Sanctum e isolamento por participação no MTR |
| [0006](docs/adr/0006-ciclo-de-vida-do-mtr.md) | Ciclo de vida do MTR como máquina de estados, com travamento otimista |
| [0007](docs/adr/0007-cadastro-de-veiculos.md) | Cadastro de veículos por transportador e despacho pela placa |

</details>

## Mapa da documentação

| Documento | Para quem | O que tem |
|---|---|---|
| [Passo a passo](docs/passo-a-passo.md) | Quem quer ver o sistema funcionando | O ciclo completo de um MTR, comando por comando, com as respostas esperadas |
| [Referência da API](docs/referencia-da-api.md) | Quem vai integrar um sistema | Todos os endpoints, campos, erros e configurações |
| [Guia de desenvolvimento](docs/desenvolvimento.md) | Quem vai mexer no código | Testes, estrutura de pastas, onde fica cada regra e como contribuir |
| [ADRs](docs/adr) | Quem quer entender o porquê | As decisões de arquitetura e os seus trade-offs |
| [CLAUDE.md](CLAUDE.md) | Agentes de IA | As convenções que o assistente de código deve seguir |

## Limitações e próximos passos

<details>
<summary><strong>O que ainda não está coberto</strong></summary>

- **Fatores de emissão**: vêm do DEFRA, do Reino Unido, porque não há fonte
  brasileira oficial por tipo de veículo. Não há correção para o biodiesel
  brasileiro (B15), e bitrem e rodotrem usam o fator da carreta, o que
  superestima as emissões deles
  ([ADR 0004](docs/adr/0004-fatores-de-emissao-versionados.md)).
- **Veículos**: o cadastro não guarda o RNTRC (registro da ANTT) nem a
  aptidão para transportar resíduos perigosos (CIPP/CIV). Por isso, um MTR
  com resíduo Classe I ainda pode sair em qualquer veículo da frota
  ([ADR 0007](docs/adr/0007-cadastro-de-veiculos.md)).
- **Relatórios**: só o gerador tem relatório de emissões.
- **Vínculos**: cada usuário pertence a uma única empresa, e cada CNPJ tem um
  único papel. Consultorias que atendem várias empresas, convites e
  verificação de posse do CNPJ ficam para depois
  ([ADR 0005](docs/adr/0005-autenticacao-e-isolamento.md)).

</details>

<details>
<summary><strong>O que vem depois</strong></summary>

- **Integração com órgãos ambientais** ([SINIR](https://sinir.gov.br/) e
  sistemas estaduais): enviar os eventos de forma assíncrona, com nova
  tentativa em caso de falha.
- **Painel web** em Angular, consumindo esta API.

</details>

## Uso de IA no desenvolvimento

O projeto foi desenvolvido com apoio de um assistente de IA (Claude Code). O
[`CLAUDE.md`](CLAUDE.md) registra as convenções que o agente deve seguir:
domínio sem framework, TDD e testes em português. Toda sugestão passou por
revisão e pelos testes antes de entrar no código.
