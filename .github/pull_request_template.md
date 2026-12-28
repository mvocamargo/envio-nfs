<!--
Base do PR:
  - tarefa ou hotfix  -> base `staging` (preencha "Tarefa" e apague "Promoção")
  - promoção          -> `staging` -> `main` (preencha "Promoção" e apague "Tarefa")
O `main` recusa PR de qualquer outra origem (check "Origem do PR para main").
Fluxo completo: docs/runbook.md, seção 0.
-->

## Tarefa

- Tarefa: VIS-
- O que muda:
- Como testar no staging:

## Promoção staging -> main

Publicado e testado em https://nf-staging.agenciavisia.com.br antes deste PR.

- Commit publicado no staging (deploy verde no Actions > Deploy staging):
- Tarefas incluídas (links):
  - VIS-
- Roteiro testado no staging:
  - [ ] `/up` responde 200
  - [ ] fluxo do fornecedor: login, cadastro, envio com PDF, e-mail de confirmação
  - [ ] painel: login com MFA, envios, download, exportação
  - [ ] o que cada tarefa incluída pede para testar
- Migrações novas compatíveis com a release anterior: [ ] sim [ ] não há
- Testado por / em:
- Release a criar depois do merge: `vX.Y.Z`

Merge desta promoção: **Create a merge commit** (sem squash), para o `main` ficar com o mesmo código do staging.
