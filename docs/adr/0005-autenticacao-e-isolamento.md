# ADR 0005 — Autenticação e isolamento por participação

**Status:** aceito (autenticação implementada; isolamento a seguir)

## Contexto

A API não tinha autenticação: qualquer pessoa emitia, despachava e cancelava
MTRs e cadastrava empresas. Para abrir o sistema a gerador, transportador e
destinador reais, é preciso saber quem chama e restringir o que cada um vê e
faz.

## Decisão

### O que é um tenant aqui

**Cada empresa é uma conta, e o MTR é compartilhado pelos participantes.**
Gerador, transportador e destinador entram com o próprio login, e cada um vê só
os MTRs de que participa. É o modelo do MTR oficial (SINIR), em que as três
partes atuam no mesmo manifesto.

Descartamos dois modelos:

- **Silos por cliente contratante:** transportador e destinador seriam só
  registros no cadastro do cliente, sem acesso ao sistema. O despacho e o
  recebimento continuariam feitos por quem não transporta nem recebe.
- **Silos com convite:** acrescenta compartilhamento entre silos, que é o
  modelo escolhido com mais um nível de indireção.

O custo é que o isolamento não é um filtro simples por `tenant_id`: é uma regra
de domínio ("a empresa participa deste MTR?").

### Usuários e empresas

- Cada usuário pertence a **exatamente uma** empresa (`users.partner_id`) e age
  em nome dela. Integrações (ERP) usam um usuário técnico da empresa.
- **Um papel por CNPJ.** O MTR é emitido por estabelecimento, e cada filial tem
  CNPJ próprio; uma indústria que gera e trata o próprio resíduo cadastra cada
  estabelecimento no seu papel.
- O domínio não conhece usuários. `UserModel` fica na infraestrutura.

### Autenticação: Laravel Sanctum

Tokens de API do Sanctum, pacote oficial do Laravel, instalado com
`php artisan install:api`. Atende ao front-end previsto e a integrações sem a
complexidade do OAuth2. O Laravel Passport (OAuth2) fica como alternativa se
surgir integração de terceiros com consentimento.

- `POST /api/auth/tokens` (e-mail, senha, `device_name`) devolve o token.
  Limite de 5 tentativas por minuto; a mesma mensagem para e-mail inexistente e
  senha errada, para não revelar quem tem conta.
- Tokens expiram em 30 dias (`SANCTUM_TOKEN_EXPIRATION`).
- `DELETE /api/auth/tokens/current` faz logout; `PUT /api/me/password` troca a
  senha (mínimo de 12 caracteres) e revoga os outros tokens do usuário.
- Públicos: só `/up` e `GET /api/emission-factors` (dado de referência com
  fonte pública). O resto responde `401` sem token.
- A API sempre responde JSON, mesmo sem o header `Accept`.

Autenticação é responsabilidade da camada de entrega, não regra de negócio. Os
controllers de token e de `/me` usam o mecanismo do Laravel diretamente, sem
caso de uso em `app/Application`: é a exceção deliberada à regra "controller
chama um caso de uso" do CLAUDE.md.

### Cadastro de empresas

Só o operador da plataforma cadastra empresas, com
`php artisan rastro:onboard-company`, que cria a empresa e o primeiro usuário
numa transação e mostra uma senha aleatória uma única vez. O `POST /api/partners`
público saiu da API: com ele, qualquer pessoa poderia reivindicar o CNPJ de
outra empresa. O `GET /api/partners` continua como diretório, para o gerador
encontrar transportadores e destinadores.

## Consequências

- Toda chamada, exceto login e fatores de emissão, exige token: quebra de
  contrato para quem consumia a API.
- Sem cadastro self-service, cada empresa nova depende do operador.

## Próximos passos

- Usuário com vínculo a mais de uma empresa (consultoria ambiental).
- Empresa com mais de um papel.
- Verificação de posse do CNPJ e convite de transportador e destinador pelo
  gerador.
- Tokens com permissões restritas (abilities do Sanctum), como um token só de
  leitura para BI.

## Fontes

- Laravel Sanctum: https://laravel.com/docs/12.x/sanctum
- Laravel Passport: https://laravel.com/docs/12.x/passport
