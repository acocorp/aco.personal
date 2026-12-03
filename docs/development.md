# Desenvolvimento

Armadilhas que o código não deixa ver. Os comandos do dia a dia estão no [README](../README.md).

## Dados que o banco não apaga sozinho

- O morph map do `AppServiceProvider` dá nomes curtos ao que um link aponta, para que renomear uma classe não quebre links salvos.
- Links compartilhados não têm chave estrangeira (são polimórficos) e anexos vivem no disco. Os hooks `deleting` de `ProgramTemplate` e `Task` removem esses dados; um cascade no banco não chega neles.
- `StudentUserProvider` usa `saveQuietly` ao renovar o token do aluno, para não disparar automações.

## Catálogo de exercícios

- `AcoApi` guarda o catálogo em cache com chave versionada (`v3`). Suba a versão quando o formato da linha compactada mudar.
- A aco.api não tem busca por nome e pagina até 100 itens: o catálogo é baixado página por página e buscado localmente. Uma falha parcial não vai para o cache, e uma falha devolve coleção vazia; quem chama decide como degradar.

## Livewire e Alpine

- `reset()` sem nomes reseta todas as propriedades: nunca o chame com uma lista vazia (`FiltersExerciseCatalog`).
- Em `exercise/body-map-picker`, o `x-data` precisa ser a mesma string em todo render, senão uma atualização do Livewire desvira o boneco. O Firefox ignora `backface-visibility` em `<svg>`, por isso a troca de lado usa `delay-[90ms]` (cerca de 13% dos 700 ms da animação).
- `js/aco/confirm.js` usa o gancho privado `el.__livewire_confirm` do Livewire: confira ao atualizar o Livewire. O botão de cancelar recebe o foco, para que Enter nunca destrua nada.
