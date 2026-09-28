# Migração da UI para o KronoFit Design System

Registro da auditoria da interface anterior e das decisões da migração. O design
system em si está em [`design-system.md`](design-system.md).

## 1. Auditoria da UI anterior (28/09/2026)

### Rotas e páginas

| Área | Rota | Componente | Observação |
|---|---|---|---|
| Painel | `dashboard` | `dashboard.blade.php` (view) | placeholder do starter kit (padrões listrados), sem dado nenhum |
| Agenda | `agenda.index` | `pages::agenda.index` (+ `month`, `week`, `list`) | mês/semana/lista, camadas, renovações, modal de atendimento |
| Alunos | `students.index/create/show/edit` | `pages::students.*` | lista simples; perfil = pilha de 8 cards; criar/editar em página |
| Aluno (painéis) | — | `students.sessions-panel`, `restrictions-panel`, `profile-panel`, `timeline-panel`, `summary` | cada um é um `flux:card` com cabeçalho próprio |
| Fases | `programs.create/show` | `pages::programs.*` | formulário em página; lista de treinos por dia |
| Treino | `workouts.show` | `pages::workouts.show` + `programs.workout-item` | combobox de busca + lista reordenável |
| Registro de treino | `sessions.create` | `pages::sessions.create` | formulário longo, sem barra de ação fixa no celular |
| Exercícios | `exercises.index` | `pages::exercises.index` | referência da nova direção (biblioteca), WIP não commitado |
| Perfis | `profiles.index` | `pages::profiles.index` | lista + modal |
| Configurações | `profile/security/appearance/teams.*` | `pages::settings.*`, `pages::teams.*` | starter kit, paleta `stone` misturada com `zinc` |
| Auth | Fortify | `pages::auth.*` | starter kit |
| Início | `/` | `welcome.blade.php` | página padrão do Laravel ("Let's get started", logo Laravel) |

### Layouts e casca

- `layouts/app/sidebar.blade.php`: `flux:sidebar` padrão; um grupo só ("Platform") com 5 itens; menu do usuário duplicado (desktop e celular com markup diferente).
- `layouts/app/header.blade.php`: layout alternativo do starter kit **sem uso**, com links para o repositório e a documentação do Laravel.
- `layouts/auth/card.blade.php` e `split.blade.php`: **sem uso** (só `simple` é usado). `split` sorteia citações do `Inspiring`.
- `flux/icon/{book-open-text,folder-git-2,layout-grid}`: só usados pelo header sem uso. `flux/navlist/group.blade.php`: override do starter kit.
- Logo (`app-logo-icon`) e `favicon.svg` são os do starter kit do Laravel. Mantidos (não trocar identidade sem decisão), mas sinalizados.

### Padrões repetidos (candidatos a componente)

| Padrão | Ocorrências | Problema |
|---|---|---|
| Cabeçalho de página (`flux:heading xl` + `subheading` + ações) | 14 páginas | cada página monta à mão; ações ora à direita, ora abaixo |
| Estado vazio (`border-dashed ... p-8/p-10 text-center`) | 9 | padding, raio e texto variam |
| Linha de lista clicável (`rounded-lg border p-3/p-4 hover:border-...`) | 12 | cada lista é um bloco de cards soltos, sem densidade |
| Card de seção (`flux:card` com heading + text + botão) | 8 | "cards dentro de cards" no perfil do aluno |
| Badge de status (`flux:badge :color="$x->color()"`) | 11 | mapeamento de cor espalhado entre enums e views |
| Confirmação (`wire:confirm`) | 13 | `confirm()` nativo do navegador, fora da identidade |
| Pílula de filtro (`rounded-full border ... aria-pressed`) | 3 | classes copiadas entre exercícios e agenda |
| Painel lateral que vira gaveta (`max-lg:fixed max-lg:translate-x-full`) | 2 | implementado duas vezes (exercícios, detalhes do aluno) |
| Meta "a · b · c" (`collect([...])->filter()->implode(' · ')`) | 10 | ok, mas sem hierarquia tipográfica |

### Componentes portados do ui-lab (`components/lab`)

| Componente | Decisão |
|---|---|
| `number-stepper` | **reaproveitar** (sem equivalente no Flux) → `kronofit/stepper` |
| `reorder-list` + handle | **reaproveitar** (`wire:sort` + teclado) → `kronofit/reorder-list` |
| `status-badge` | **reaproveitar** (forma + cor por status) → `kronofit/status-icon` |
| `segmented-control` | **substituir** por `flux:radio.group variant="segmented"` (acessível, sem JS nem `@property` próprios) |
| `toggle-switch` | **substituir** por `flux:switch` |
| `combobox` | **remover**: a busca do treino vira um painel de biblioteca (resultados visíveis, filtros por grupo) |

### Acoplado à UI antiga / removível

- Placeholder do dashboard, `placeholder-pattern`, header alternativo, layouts de auth sem uso, ícones extras, override do navlist.
- CSS: `@property --seg-*` (só do segmented), `--ease-lab`/`shadow-raised` (renomeados para tokens do DS), regra `[data-flux-label] !mb-0` e foco com `ring-offset` (substituídos por tokens).
- Paleta `stone` nos modais de 2FA e cores cruas (`bg-[#FDFDFC]`, `neutral-*`) no welcome e no auth.

### Dados que a nova UI usa e já existem

Tudo que o painel, a lista de alunos e a aba de evolução mostram sai de queries sobre
tabelas existentes: atendimentos do dia (`appointments`), fases a renovar (`Program::needsRenewal`),
alunos sem fase (`students` sem `programs`), treinos sem exercícios (`workouts` sem `workout_items`),
último treino (`workout_sessions.performed_on`), próximo atendimento, frequência e cargas
(`session_item_logs.load_kg`). Nenhuma métrica inventada.

### Dado que não existia

- **Favoritos de exercícios**: pedido pela especificação da biblioteca. Exige tabela nova
  (`exercise_favorites`, por usuário e equipe). Migração aditiva, sem tocar em tabelas existentes.

## 2. Decisões

- Flux continua como camada de primitivas (botão, input, select, checkbox, radio, switch, modal, dropdown, tooltip, toast).
  O tema vem dos pontos de extensão oficiais dele (`--color-accent*`, escala `zinc`), sem overrides nem `!important`.
- A identidade atual é preservada: Instrument Sans, escala neutra, ação primária monocromática (branco no escuro).
  Cores de status seguem o que já existia (lima = ativo/em dia, âmbar = atenção, vermelho = evitar, azul-céu = agendado, violeta = aluno novo).
- A casca deixa de usar `flux:sidebar`: sidebar completa no desktop, trilho de ícones no tablet, barra inferior no celular.
- Contrato preservado: nomes dos componentes Livewire, métodos públicos, propriedades e `data-test` usados pelos testes.

## 3. Resultado (28/09/2026)

### O que mudou por área

| Área | Antes | Agora |
|---|---|---|
| Casca | `flux:sidebar` com um grupo | sidebar agrupada (Dia a dia · Treinos · Gestão), trilho no tablet, barra inferior + "Mais" no celular, link "pular para o conteúdo" |
| Painel | placeholder | Livewire novo: atendimentos de hoje com marcar realizado/faltou e registrar treino, pendências (fase a renovar, sem fase, treino sem exercício, sem treino há 14+ dias), próximos dias, últimos treinos |
| Agenda | mês/semana/lista, modal | + modo **Dia** (padrão no celular), marcar status na linha, detalhes em drawer, novo atendimento em dialog, camadas como chips |
| Alunos | lista de cards | lista de trabalho: fase atual, último treino, próximo atendimento, ações na linha; filtros "Fase a renovar / Sem fase / Ausente" e por personal |
| Aluno | 8 cards empilhados | perfil com abas: Resumo (fase + semana, próximos, restrições), Treinos, Histórico, Agenda, **Evolução** (frequência, presença, carga por exercício), Informações |
| Fase | lista | semana visual + treinos, dados do aluno ao lado (gaveta abaixo de lg) |
| Treino | combobox + cards | montador: exercícios à esquerda (linhas densas que salvam sozinhas), biblioteca à direita (busca, grupos, "mais usados", conflitos, já no treino) |
| Registro de treino | formulário longo | fluxo para o celular, ação de salvar fixa |
| Exercícios | WIP | + favoritos, seleção múltipla e "Adicionar a um treino", detalhes em drawer com alternativas e uso da equipe, formulário em drawer |
| Perfis, Configurações, Equipes, Auth, Início | starter kit | mesmo DS; página inicial própria no lugar da do Laravel |

### Backend tocado (mínimo necessário)

- Migração aditiva `exercise_favorites` + `ExerciseFavorite` (favoritos por personal e equipe).
- Rota `dashboard` passa de `Route::view` para `Route::livewire` (mesmo nome e URL).
- Somente leitura, para a UI: escopos `Student::withoutPhase/withPhaseToRenew/absent` e
  `Student::whatsappUrl()`; Actions `SummarizeFrequency` (extraída do summary) e
  `SummarizeLoadProgression`; `ExerciseCatalog::alternativesFor()`.
- `tone()` nos enums de status no lugar de `color()` (cor do Flux badge).
- Trait `MarksAppointments` (marcar status pela linha, com Policy).

### Pendências que precisam de backend ou decisão

- **Modelos de treino** (treinos reutilizáveis entre alunos) e uma página global de **Treinos**: não existem no domínio.
- **Logo e favicon** ainda são os do starter kit do Laravel (`kronofit/logo-mark`).
- Seletor de aluno com busca no novo atendimento e date picker próprio exigem Flux Pro ou componente novo; hoje são `select`/`input date` nativos.
- Foto do aluno: não há campo.
- Container sem ICU completo: números saem com ponto em vez de vírgula em pt_BR (falha pré-existente em `SessionActionsTest`).
