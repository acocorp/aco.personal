# aço.personal Design System

A interface inteira do aço.personal é feita de três camadas. Nenhuma página inventa botão,
card, espaçamento ou cabeçalho próprio: se falta uma peça, ela entra aqui.

```
Flux UI (primitivas: button, input, select, checkbox, radio, switch, modal, dropdown, tooltip, toast)
  ↓ tema só pelos pontos oficiais: escala zinc + cores accent (resources/css/app.css)
aço.personal (resources/views/components/aco/*)
  ↓
Componentes de domínio (components/exercise, client, agenda, workout, auth)
  ↓
Páginas Livewire (resources/views/pages)
```

Por que assim: o Flux dá acessibilidade, teclado e integração com o Livewire; a identidade
vem dos tokens e dos componentes aço.personal por cima. Sem overrides nem `!important` sobre o
Flux. As poucas regras que ajustam primitivas ficam juntas no fim de `app.css`, sem camada
(`@layer`), para vencer os utilitários do Flux sem `!important`.

A auditoria da UI anterior e as decisões da migração estão em [`ui-migration.md`](ui-migration.md).

## Tokens

Definidos em `resources/css/app.css`. O tema é um só: base branca (`#f6f6f5`), superfícies
brancas e tinta quase preta, com **blocos pretos** para destacar ([ADR-006](../ADR.md)). O
bloco preto é a classe `dark` num elemento (`card dark` é o card preto): dentro dele os tokens
`--aco-*` e as primitivas do Flux trocam para o escuro, sem `dark:` nas views. Usado no card
"Hoje" do Painel, na linha do atendimento atual, no cabeçalho da tabela de Alunos, no perfil do
aluno e no topo da coluna Dados do aluno.

| Token (utilitário) | Uso |
|---|---|
| `bg-canvas` | fundo da página e da casca |
| `bg-surface` | painéis, listas, tabelas |
| `bg-surface-2` | cabeçalho de tabela, insets, áreas vazias dentro de painéis |
| `bg-overlay` | drawers, dialogs, painel lateral como gaveta |
| `border-line` / `border-line-strong` | divisórias finas / bordas com ênfase (hover, dashed) |
| `text-ink` / `text-ink-muted` / `text-ink-subtle` | texto principal / secundário / metadado |
| `bg-hover` / `bg-selected` | linha sob o ponteiro / item atual ou selecionado |
| `text-success` `text-warning` `text-danger` `text-info` | texto de status, um tom por modo |
| `outline-focus` e o utilitário `focus-ring` | foco de teclado nos controles do aço.personal |
| `card` | superfície padrão: borda fina, `rounded-2xl`, branco e sombra leve (com `dark`, o bloco preto) |
| `headline` | Barlow Condensed bold com números tabulares: títulos, números grandes, horários, letra do treino |
| `eyebrow` | rótulo de 11px em caixa alta (grupos, colunas, campos densos) |
| `text-2xs` | 11px |
| `ease-fluid` | a única curva de transição (a do ui-lab) |
| `shadow-raised` / `shadow-float` | controle sobre superfície / camada flutuante |

Monocromático. A ação primária é tinta (preto no branco, branco dentro do bloco preto) e os
botões do Flux são pílulas. Cor só para atenção e problema: âmbar = atenção em breve ·
vermelho = evitar, faltou, vencido. O resto é tinta: preenchido = feito, ativo, em dia ·
contorno = agendado, futuro, aluno novo · preto sólido = destaque e "agora". Status nunca é
só cor: vem com rótulo (`aco.status`) ou forma (`aco.status-icon`).

Esses significados são os tons do enum `App\Enums\Tone`: `success`, `warning`, `danger`,
`info` (contorno), `accent` (contorno forte), `solid` (preto sólido) e `neutral`. O mesmo enum é o
único lugar que liga tom a classes, uma por superfície: `badge()` (fundo e texto do
`aco.badge`), `alert()` (borda e fundo do `aco.alert`), `text()` (ícone do `aco.alert`,
valor do `aco.stat`), `bar()` (barra do `aco.progress` e do `aco.segments`) e `stroke()` (anel do
`aco.ring`). Os componentes aceitam o tom como
texto (`tone="warning"`) ou como `Tone`; tom novo ou classe nova entra só no enum, que o
Tailwind também lê. Os enums que aparecem como rótulo com tom (`ClientStatus`,
`ProgramStatus`, `AppointmentStatus`, `SessionStatus`, `TaskStatus`, `TaskPriority`,
`RestrictionSeverity`) implementam `App\Enums\Toned`: `label()` e `tone()`, que devolve um
`Tone`. É o que o `aco.status` recebe.

O **mapa de ativação** (`workout.activation-map`, `exercise.body-map`) usa uma escala de tinta
própria, `--am-secondary`, `--am-1`, `--am-2`, `--am-3` (só auxiliar, 1, 2 e 3+ exercícios com a
área como músculo principal), que no bloco preto vira branco. O boneco das listas (`--bm-*`)
continua neutro.

## Ritmo e hierarquia

| O quê | Regra |
|---|---|
| Página | `aco.page`: `px-4 sm:px-6 lg:px-8`, larguras `full` (ferramentas), `wide` (painel, perfis), `form` (formulários) |
| Cabeçalho → conteúdo | `mb-6` (dentro do `aco.page`) |
| Entre seções | `space-y-8` / `gap-8` |
| Dentro da seção | título → conteúdo `space-y-3` |
| Título da página | Barlow Condensed bold, 32px no celular e 40px a partir de `sm` (44px no `hero`) |
| Título de seção | `headline text-[1.375rem]` + contagem em `text-ink-subtle` |
| Números de destaque | `headline`, 44px no `aco.stat`; horários da agenda em `headline` 22px |
| Metadado | `text-xs text-ink-subtle`, fatos separados por `·` (`aco.meta`) |
| Linha de lista | `px-4 py-2.5` (`dense`: `px-3 py-2`), altura mínima de toque ~44px |
| Raio | `rounded-2xl` em superfícies (`card`), `rounded-xl` em blocos internos, pílula (`rounded-full`) em botões, chips, abas e navegação |
| Números | sempre `tabular-nums` (horários, cargas, contagens) |
| Campo obrigatório | `required` no controle; o `*` vermelho no rótulo vem sozinho do `app.css` (e fica fora do leitor de tela, que já anuncia o `required`). Quando basta um de vários (telefone ou e-mail), eles vão num `flux:fieldset data-required`: o `*` fica no legend do grupo, a descrição diz que um basta e o erro aparece uma vez, embaixo do grupo |

Sem cards dentro de cards: seções são blocos sem borda; a superfície (`panel`, `rows`) só
aparece quando o conteúdo precisa dela.

## Componentes aço.personal

| Componente | Para quê |
|---|---|
| `page` | moldura de toda página: contexto (breadcrumb), título, badges, meta/descrição, ações; `hero` põe o cabeçalho num bloco preto com o slot `stats` (números em faixa) embaixo, usado no perfil do aluno |
| `section` | bloco titulado dentro da página (título, contagem, descrição, ações) |
| `panel` | superfície com cabeçalho e rodapé opcionais |
| `rows` + `row` | listas: linha inteira clicável (`href` ou `action`) e ações próprias no `trailing` |
| `empty-state` | vazio e "nada encontrado": o que houve, o que fazer, a ação |
| `loading` | indicador inline de `wire:loading` (use com `wire:target`) |
| `alert` | aviso contextual (info, warning, danger, success, neutral) com ações |
| `badge` / `status` / `status-icon` | rótulo com tom (`Tone`) / status de um enum `Toned` (`label()` no tom de `tone()`) / forma por status |
| `stat` | um número que leva a algum lugar (link opcional); o slot vai embaixo da dica (a semana do aluno) |
| `ring` | anel de 0 a 100 com conteúdo no meio: frequência em volta do avatar, feitos do dia no Painel, treinos da semana na área do aluno; `live` recebe uma expressão Alpine (0 a 100) e o anel acompanha um `acoTimer` (descanso e série por tempo) |
| `week` | a semana em sete bolinhas (S T Q Q S S D): preenchida = treinou, contorno = planejado, vermelha = faltou, contorno preto = hoje |
| `segments` | as semanas de uma fase em segmentos, cheios até a semana atual, no tom do status da fase |
| `progress`, `bars`, `sparkline` | andamento, contagens por período, tendência (série única, tinta neutra) |
| `filter-chip` | filtro liga/desliga (botão, ou `as="checkbox"` para listas de valores); `as="radio"` para uma escolha entre opções que quebram linha (perfil inicial do aluno); `as="checkbox" choice` para várias escolhas de um campo de formulário, com a cara do rádio (objetivos do aluno, dias do treino); `icon` com `size="lg"` vira card com ícone e marca de escolhido (objetivos e lesão no cadastro pelo link); o slot `figure` troca o ícone por outro desenho (as barrinhas do `workout.feeling` no "Como foi?") |
| `chip` | valor aplicado removível (filtro ativo, tag, apelido) |
| `search` | campo de busca, atalho `/` opcional. Com o slot `filters` vira a barra de filtros da lista: um campo só, com "Filtros" dentro abrindo um painel (o `[popover]` do `flux:dropdown`) feito de `filter-group`; `applied` põe dentro do campo um `chip` removível por filtro aplicado, `count` marca o número no botão, `clear` é a ação de "Limpar" e `result` o rótulo de "Ver N …", que fecha o painel. O estado padrão (Ativos, Todos) não vira ficha nem conta. Alunos, Tarefas e Cronogramas |
| `filter-group` | grupo do painel de filtros: rótulo `eyebrow` e o controle (`segmented`, `filter-option`, `flux:select`, `flux:radio.group`) |
| `filter-option` | caixa de um filtro no painel (`flux:checkbox`, repassa `wire:model` e `value`) com a contagem em âmbar à direita; várias dentro de um `flux:checkbox.group` |
| `toggle` | escolha miúda entre duas ou três opções no lugar do rótulo de um campo (rádios nativos, `wire:model`): Reps ou Tempo na linha do exercício. `name` fixo por item quando há várias linhas |
| `info` | botão (i) que abre um painel curto com uma explicação (o `[popover]` do `flux:dropdown`): o que é cada técnica no montador, e a técnica do exercício na lista do aluno |
| `segmented` | uma escolha entre poucas (Flux radio segmented) |
| `icon-button` | botão só de ícone, com rótulo e tooltip obrigatórios |
| `menu-item` | ação numa lista dentro de uma folha: ícone num círculo, rótulo e uma linha de ajuda; `danger` pinta de vermelho (Opções do treino do aluno) |
| `tabs` + `tab-panel` | abas em pílula de um contexto (perfil do aluno), a atual em preto, estado no `#hash`; `live` deixa a contagem de uma aba seguir o evento `aco-tab-count` (some no zero) |
| `drawer` | detalhes, edição rápida, formulários longos (Flux flyout); `position="bottom"` vira a folha que sobe de baixo no celular (descanso, "Como foi?" e opções do treino do aluno), e com `class="dark"` a folha é um bloco preto |
| `dialog` | confirmações e formulários curtos (Flux modal); `size="xl"` é o modal de trabalho largo (tela cheia no celular), usado pelo seletor de exercícios |
| `side-panel` | contexto ao lado (filtros, dados do aluno): coluna fixa ≥lg, gaveta abaixo |
| `dock` | barra de ação no rodapé, ao alcance do polegar, com o degradê do fundo: `sticky` no fim da coluna ou `fixed` na largura da área do aluno (Iniciar treino, Série feita, Registrar treino) |
| `form-section` + `form-actions` | formulário longo em seções; ações no fim (fixas no celular) |
| `steps` + `step` | formulário em passos: `steps` é o andamento ("Passo 2 de 5" e a barra), `step` é um passo (título, campos, Voltar, Cancelar ou `skip` ("Agora não"), Continuar ou o envio); ver Formulário em passos |
| `phone-input` | telefone com DDD e máscara (fixo, celular ou `+` internacional); repassa `wire:model`, `label` e `autocomplete` ao `flux:input` (cadastro do aluno, Perfil) |
| `avatar-input` | foto de perfil: avatar grande, "Trocar foto" e "Remover"; o navegador recorta o centro em quadrado de 256px (webp) antes de enviar para a propriedade `model` ([ADR-008](../ADR.md)) |
| `new-password` | senha nova: "Sugerir uma senha" gera uma legível, mostra para copiar e leva o usuário (`username`) junto para o aparelho salvar; a página dispara `password-saved` quando a conta existe ([ADR-005](../ADR.md)) |
| `confirm-dialog` | a confirmação do app (ver abaixo), renderizada uma vez pelo layout |
| `timeline` + `timeline-item` | histórico (notas fortes, eventos vazados); `icons` + `icon` trocam o ponto por um círculo com o tipo do evento (notas e alterações do aluno) |
| `date-tile` | a data puxando a linha de uma lista datada (dia da semana sobre dd/mm): treinos realizados, atendimentos |
| `date-input` | campo de data: digita dd/mm/aaaa, botão (ou Alt + ↓) abre o calendário; `wire:model` continua Y-m-d, `min`/`max` limitam o calendário. Nunca `type="date"` nem `type="time"`: seguem o idioma do navegador (11/28/2026, 07:00 AM num Chrome em inglês). Horário é `flux:input mask="99:99"` (`DateInputTest`) |
| `turnstile` | captcha do Cloudflare Turnstile nas telas públicas (login, cadastro e esqueci senha do personal; login do aluno), validado pela regra `Turnstile`. Em formulário comum o widget manda `cf-turnstile-response`; com `wire:model` o token vai para a propriedade, que o componente zera depois de validar (cada token vale uma vez) e o widget gera outro |
| `stepper`, `reorder-list`, `reorder-handle` | portados do ui-lab (ver abaixo) |
| `workout.activation-map` | boneco de um treino: tom por quantidade de exercícios com a área como principal (1, 2, 3+), auxiliar à parte e mais fraco; toque ou hover mostra os exercícios, chips repetem em texto |
| `workout.exercise-list` | exercícios de um treino só para leitura (área do aluno, páginas públicas): a prescrição de `WorkoutItem::prescription()` ("3 × 10 · 40kg", "3 × 45s"), a supersérie em bloco e a técnica como etiqueta com o `info` explicando |
| `workout.step` | um exercício na lista do treino; numa supersérie (`App\Data\Block`, vizinhos com `linked`; `place` e `summary` vêm do bloco) vira parte de um card cinza com o cabeçalho "Supersérie · N exercícios · descanso depois do A2" e a numeração A1, A2. Usado por `workout.item`, `workout.exercise-list` e a coluna "No treino" do seletor |
| `workout.item` | a linha do montador (fase e cronograma): alça de arrastar, rótulo, o corpo (`programs.workout-item`), remover e o `workout.link` para o próximo. O corpo (`programs.workout-item`) tem séries, Reps ou Tempo (`toggle`; no tempo, segundos num `stepper`), carga, descanso e Técnica (um `flux:select` da tabela `techniques`, com o `info`); a técnica escolhida vira etiqueta preta ao lado do nome |
| `workout.link` | entre dois exercícios: "Vincular" centrado na divisória (só no hover onde há mouse, sempre visível no toque) ou, quando ligados, o elo preto sob a alça que desvincula. Chama `linkItem(id, bool)` do componente em volta (página do treino ou seletor) |
| `client.phase` | a fase atual na aba Acompanhamento: nome, datas, `segments` da semana, e um card por treino com a letra, os dias, o boneco de músculos e o último feito |
| `workout.set` | uma série no treino do aluno: número (check quando feita), carga em kg e reps ou segundos editáveis (`wire:model` pelos caminhos `kg` e `reps`), e o desfazer da série feita; `state` é `done`, `current` (contorno preto) ou `pending` (tracejado) |
| `workout.recap` | o treino feito: bloco preto com a letra, duração, séries e volume, e "O que você fez" na ordem do treino (`App\Data\Recap`): foto com o check de feito, técnica, a supersérie no bloco do `workout.step`, o resumo, as séries uma a uma quando variam, o "Como foi?" e o recado de cada exercício; o slot vai no fim. No fim do treino (com o esforço para marcar) e na página do treino feito hoje (com o esforço marcado), no lugar do Iniciar |
| `workout.feeling` | como o exercício foi (`App\Enums\Feeling`): barrinhas de intensidade para Leve, Na medida e Pesado, e o alerta vermelho para Senti dor |
| `workout.prescriber` | "Prescrito por Nome · CREF 000000-G/SP" (sem o CREF se não houver) no treino da área do aluno: o autor da fase, ou o responsável pelo aluno |
| `workout.phase-card` | uma fase ou um cronograma numa lista: capa com as fotos dos exercícios, treinos A/B/C com miniaturas, quem criou (avatar e nome) e 📅 data de criação; o card todo abre (`href` ou `action`), ações à direita |
| `task.card` | uma tarefa no quadro: arrasta entre colunas (`wire:sort` com `wire:sort:group`), clique abre, menu move sem arrastar (teclado e celular) |
| `client.note-form` | nota rápida sobre o aluno (textarea, aviso sem consentimento, Cancelar e Salvar nota) dentro de um `x-data` com `open`; na coluna Lembrar do perfil e na coluna Dados do aluno |
| `client.with-summary` | página com a coluna Dados do aluno (`clients.summary`): bloco preto com frequência, semana e contato; embaixo restrições, últimos treinos e nota. Só aparece o que existe. Fixa ao lado da fase, gaveta no treino |
| `client.share-link` | o link do aluno para copiar, com "Enviar pelo WhatsApp" (só se o telefone é WhatsApp) e "Enviar por e-mail" e a mensagem pronta; no perfil e no fim do cadastro do aluno |
| `task.meta` | fatos da tarefa numa linha: prioridade alta/urgente, prazo (vermelho se atrasada), repetição, aluno/fase/treino, comentários, arquivos e o responsável |
| `livewire:exercise-picker` | seletor de exercícios dos montadores de treino: o catálogo com a busca e, na coluna da esquerda, favoritos, músculos, equipamento, mecânica e nível (`FiltersExerciseCatalog`; sem a fila de grupos da aba Exercícios, e as fichas dos filtros só no celular, onde a coluna vira aba), num `dialog` xl; "Adicionar" manda `exercise-picked` para a página. A coluna da direita (aba "No treino" no celular) mostra o treino em ordem (`lineup`, do `BuildsWorkout`) com os blocos de supersérie, arrastar (`reorder-list`), vincular (`workout.link`) e remover, que mandam `workout-item-moved`, `workout-item-linked` e `workout-item-removed` para a página |
| `nav-item`, `user-menu`, `brand`, `logo-mark` | casca |

Gavetas e diálogos que mais de uma aba abre ficam **fora das abas**, no nível da página: um
`flux:modal` dentro de um `tab-panel` escondido (`x-show`) não aparece. No perfil do aluno:
`clients.session-drawer` (evento `open-workout-session`).

### Drawer ou dialog

- **Drawer**: detalhes (exercício, atendimento, treino registrado), adicionar ao treino,
  formulário longo (exercício próprio). A página atrás não perde o lugar.
- **Dialog xl**: escolher no catálogo inteiro com filtros (seletor de exercícios do montador).
- **Dialog**: confirmar, formulários curtos (novo atendimento, nome e dia do treino, perfil).
- Página inteira nunca vira modal.

### Formulário em passos

Formulário com muitas perguntas vira passos, uma ideia por passo (novo aluno, link do aluno):
`aco.steps` em cima e um `aco.step` por vez, com o título do passo, os campos e as ações:
Voltar (ou Cancelar no primeiro) e Continuar, ou o envio no último. Cada `aco.step` é um `<form>`
com `wire:key` próprio, então entra com a transição `starting:`. A página usa
`App\Livewire\Concerns\WithSteps`: diz os campos de cada passo em `steps()`, guarda o passo
(`#[Locked]`), valida só os campos dele antes de avançar (`advance()`) e, se o envio final
falhar, volta para o passo do primeiro erro (`backTo()`). Pergunta de sim ou não com "não" sem
desdobramento avança sozinha ao marcar "não".

### Confirmação

Ação destrutiva ou que cria algo em lote pede confirmação no diálogo do aço.personal, nunca no
`confirm()` do navegador:

```blade
<flux:button wire:click="delete({{ $id }})"
    wire:aco-confirm="{{ __('Delete :name?', ['name' => $name]) }}"
    data-confirm-body="{{ __('Workouts that use it keep a copy.') }}"
    data-confirm-label="{{ __('Delete') }}" />
```

`.safe` (`wire:aco-confirm.safe`) troca o botão vermelho pelo primário, para o que não destrói
nada (renovar fase). Em Alpine: `$acoConfirm({ title, body, label, danger })` devolve uma promise.
A diretiva usa o gancho do próprio Livewire (`el.__livewire_confirm`), o mesmo do `wire:confirm`.

## Treino do aluno

A área do aluno (`layouts/client`) é pensada para o celular. O início (`client.home`) mostra o
anel da semana (treinos feitos contra os dias planejados), as semanas seguidas, os treinos da fase
em cartões (o de hoje em bloco preto com as fotos dos exercícios) e as sessões com o personal; o
**Iniciar treino** fica fixo no rodapé, ao alcance do polegar.

O treino em andamento (`client.training`, `layouts/client` com `bare`, sem a casca) é uma
`Training` por aluno: as séries ficam no servidor a cada toque, então fechar o app e voltar
retoma de onde parou. A ordem vem de `App\Data\Sequence` sobre os blocos de `Block`: o exercício
da vez abre em bloco preto com as séries (`workout.set`), os feitos fecham numa linha com o
resumo e os que faltam mostram a prescrição. Na supersérie a série feita passa para o próximo do
bloco sem descanso, e o descanso só vem depois do último. O descanso (`acoTimer`, guardado no
`localStorage`) sobe numa folha preta com −15s, Zerar, +15s e Pular; fechada a folha, ele segue
num cronômetro no rodapé ao lado do Série feita. O relógio do treino é o `acoClock`.

Ao terminar, o resumo pede o esforço (a mesma escala do Registrar treino) e um recado, e
`Training\Finish` grava pelo `Sessions\Record`: cada série em `session_sets`, o "Como foi?" e o
recado de cada exercício, a duração e `by_client`. O personal vê tudo no treino registrado. Feito
o treino do dia, o início tira o Iniciar do rodapé e a página do treino mostra o `workout.recap`
do que foi registrado hoje; no dia seguinte ela volta a mostrar os exercícios e o Iniciar.

## Casca

- **≥ md**: barra superior fixa com a marca (`aço` em Barlow Condensed), a navegação em pílulas
  (Painel, Agenda, Tarefas, Alunos, Exercícios, Cronogramas, Perfis; a atual em preto, contagens
  em âmbar), o seletor de equipe (chip cinza com o ícone de grupo, sem avatar, para não parecer
  uma segunda conta) e o menu da conta (avatar redondo; Perfil, Segurança, Equipe, sair). Abaixo de
  `xl` a navegação desce para uma segunda linha.
- **< md (celular)**: barra superior (marca, conta) e barra inferior com Início, Agenda,
  Alunos, Exercícios e Mais (gaveta com o seletor de equipe e o resto); o item atual ganha a
  pílula preta. Formulários longos fixam as ações acima dela.
- **Onboarding** (`pages::onboarding`, no `layouts/auth`): conta nova ou incompleta vê só a
  marca, "Passo X de 4", o passo atual e "Conta errada? Sair". Sem navegação nem conta, para não
  haver desvio; o passo vem do que a conta já fez (`OnboardingStep`), então sair e voltar retoma
  de onde parou.
- **Páginas públicas** (`layouts/public`, links de compartilhamento): só a marca e uma coluna
  de leitura, sem navegação nem conta, `no-referrer` e `noindex`.

## Estados

Toda lista trata: carregando (`wire:loading.class="opacity-60"` na lista + `aco.loading`
perto dos controles), vazio (`empty-state` com a ação que resolve), busca/filtro sem
resultado (empty-state com "Limpar filtros"), erro de API (`alert` warning), sucesso
(toast do Flux), seleção (`bg-selected` + barra de seleção), foco (`focus-ring`).

## Regras para uma tela nova

1. Comece do que o personal veio fazer ali; a ação principal é a primária, no cabeçalho.
2. Use `aco.page` e monte com os componentes acima. Faltou algo repetível? Crie aqui.
3. Toda string passa por `__()` com tradução em `lang/pt_BR.json` (`TranslationsTest`).
4. Mantenha `data-test` nos elementos que os testes usam.
5. Blade: dentro de atributos de componentes (`<x-…>`, `<flux:…>`) `@js()` não compila;
   use `{{ }}` ou uma variável em `@php`. Não misture `@php(...)` inline com blocos
   `@php … @endphp` no mesmo arquivo. Passe atributos para tags Flux com
   `:attributes="$bag"`, não `{{ $attributes }}` (o compilador Blaze do Flux não aceita).
6. Rode `npm run build` depois de criar classes novas: o CSS só tem as classes já usadas.

## Componentes do ui-lab

Referência de interação: [xevrion/ui-lab](https://github.com/xevrion/ui-lab) (MIT, © 2026 Yash Bavadiya).
O ui-lab é React; o aço.personal porta o comportamento para Blade + Alpine quando o Flux não tem
a peça, preservando teclado, ARIA e `prefers-reduced-motion`. Cada port é listado em
[`NOTICE`](../NOTICE), com a licença do ui-lab, e as decisões estão no [`ADR.md`](../ADR.md).

| Componente | Arquivo | Usado em | Diferenças do original |
|---|---|---|---|
| `number-stepper` | `aco/stepper` + `js/aco/stepper.js` | séries e descanso, dias da fase, duração e semanas do atendimento | número rola inteiro; tamanho `sm` para linhas densas |
| `reorder-list` | `aco/reorder-list`, `reorder-handle` + `js/aco/reorder-list.js` | exercícios do treino, treinos do cronograma | arraste é o `wire:sort` do Livewire; teclado e anúncios portados |
| `status-picker` (só o badge) | `aco/status-icon` | status de atendimentos e treinos registrados | forma + cor por status |

Substituídos por primitivas do Flux na migração: `segmented-control` → `aco.segmented`
(`flux:radio.group variant="segmented"`), `toggle-switch` → `flux:switch`, `combobox` →
biblioteca do montador de treino (resultados sempre visíveis).
