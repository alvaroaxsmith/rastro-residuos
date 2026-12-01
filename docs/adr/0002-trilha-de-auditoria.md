# ADR 0002 — Trilha de auditoria append-only

**Status:** aceito

## Contexto

Dados ambientais precisam ser rastreáveis e auditáveis: um auditor externo
deve conseguir reconstruir o que aconteceu com cada MTR e quando.

## Decisão

- Cada mudança de estado do agregado registra um `ManifestEvent`.
- O repositório grava os eventos pendentes na mesma transação que o estado.
- A tabela `manifest_events` é somente inserção: o modelo Eloquent bloqueia
  `update` e `delete`.

Não adotamos event sourcing completo (o estado atual continua em `manifests`)
para manter as consultas simples.

## Próximos passos possíveis

- Publicar os eventos numa fila (outbox pattern) para integrar com
  SINIR/órgãos ambientais e com o datalake de forma assíncrona.
- Bloquear `UPDATE`/`DELETE` também no banco (permissões do usuário da aplicação
  ou trigger), não só na aplicação.
