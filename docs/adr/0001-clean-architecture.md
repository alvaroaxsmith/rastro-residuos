# ADR 0001 — Domínio isolado do Laravel (Clean Architecture)

**Status:** aceito

## Contexto

As regras de um MTR (quem pode transportar resíduo perigoso, quais transições
de status são válidas, quando uma divergência de peso deve ser sinalizada)
mudam por exigência regulatória, não por causa do framework. Elas precisam
ser fáceis de ler, de testar e de auditar.

## Decisão

Três camadas, com dependências apontando sempre para dentro:

- `app/Domain` — PHP puro. Entidades, value objects, enums e interfaces de
  repositório. Não importa nada de `Illuminate\*`.
- `app/Application` — casos de uso que orquestram o domínio. Dependem de
  interfaces (`Clock`, `IdGenerator`, repositórios), nunca de implementações.
- `app/Infrastructure` + `app/Http` — Eloquent, controllers, form requests.
  O `AppServiceProvider` é o único lugar que liga interface a implementação.

Os modelos Eloquent são apenas mapeamento de tabela; o agregado `Manifest`
é reconstituído a partir deles no repositório.

## Consequências

- Os testes de domínio rodam com PHPUnit puro, sem subir o framework nem banco.
- Há um custo de mapeamento (modelo ↔ entidade) que um CRUD simples não teria.
  Para este domínio, com regras regulatórias, o custo compensa.
- Trocar MySQL por outra persistência, ou expor os casos de uso numa fila
  ou num comando Artisan, não exige mexer no domínio.
