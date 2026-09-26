# Componentes de UI: port do ui-lab

Referência visual e de interação do KronoFit: [xevrion/ui-lab](https://github.com/xevrion/ui-lab)
(demo em <https://lab.xevrion.dev>), MIT, © 2026 Yash Bavadiya.

O ui-lab é React + Next + Motion. O KronoFit é Livewire + Blade + Alpine, então
**não instalamos o ui-lab**: portamos os componentes que a tela precisa.

## Regra

Ao criar ou mudar uma tela:

1. Liste os componentes que ela precisa (lista, botão, abas, stepper...).
2. Para cada um, procure no ui-lab (`src/lab/components/<slug>.tsx`, inventário abaixo).
3. **Existe:** porte para `resources/views/components/lab/<slug>.blade.php` e registre em *Portados*.
4. **Não existe:** use Flux e ajuste ao estilo do ui-lab (tokens abaixo); crie componente próprio só se o Flux não resolver.
5. Um componente já portado é sempre reusado, nunca reportado.

Flux continua sendo a base de formulários, modais, toasts e layout: é acessível e
já integrado ao Livewire. O ui-lab entra onde a interação importa.

## Como portar

- **Comportamento primeiro.** Leia o `.tsx` inteiro: os comentários explicam a intenção
  (tempos, aceleração, foco). Preserve teclado, ARIA e `prefers-reduced-motion`.
- **Estado:** `useState` vira `x-data` do Alpine; props viram `@props` do Blade;
  `onChange` vira `x-modelable` para funcionar com `wire:model`.
- **Animação:** molas do Motion viram `transition` CSS com `var(--ease-lab)` (classe `ease-lab`)
  (`cubic-bezier(0.23, 1, 0.32, 1)`, a mesma curva do ui-lab). Sem dependência nova.
- **Cores:** a paleta `zinc` do kit é a mesma escala neutra do ui-lab:

  | ui-lab | KronoFit |
  |---|---|
  | `background` | `bg-white dark:bg-zinc-950` |
  | `surface` | `bg-zinc-100 dark:bg-zinc-900` |
  | `border` | `border-zinc-200 dark:border-zinc-800` |
  | `muted` | `text-zinc-500` |
  | `foreground` | `text-zinc-900 dark:text-zinc-100` |
  | `shadow-raised` | `shadow-raised` (token em `resources/css/app.css`) |

- **Cabeçalho obrigatório** no arquivo portado (licença MIT):

  ```blade
  {{-- Ported from xevrion/ui-lab (<slug>), MIT © 2026 Yash Bavadiya. --}}
  ```

- **Textos** passam por `__()` como o resto do app.

## Inventário por necessidade do KronoFit

| Necessidade | ui-lab |
|---|---|
| Séries, reps, carga, descanso | `number-stepper`, `scrub-input` |
| Reordenar exercícios | `reorder-list`, `sortable-grid` |
| Abas de treino A/B/C | `segmented-control`, `sliding-tabs`, `overflow-tabs` |
| Adicionar exercício | `combobox`, `command-palette` |
| Excluir com segurança | `confirm-popover`, `hold-to-delete`, `undo-toast` |
| Tags e restrições | `tag-input`, `radio-cards`, `status-picker` |
| Histórico do aluno | `activity-timeline` |
| Validade e agenda | `mini-calendar`, `date-range-picker`, `relative-time` |
| Navegação no celular | `tab-bar`, `sheet`, `pull-to-refresh` |
| Dashboard e progressão | `stat-counter`, `sparkline`, `gauge`, `bar-chart`, `contribution-heatmap` |
| Listas e busca | `filter-list`, `data-table`, `expanding-search` |
| Estados | `skeleton-loader`, `loader-set`, `autosave-status`, `promise-toast` |
| Onboarding | `onboarding-checklist`, `progress-stepper`, `multi-step-form` |

Lista completa: `gh api 'repos/xevrion/ui-lab/git/trees/main?recursive=1' --jq '.tree[].path' | grep src/lab/components/`

## Portados

| Componente | Arquivo | Usado em | Diferenças do original |
|---|---|---|---|
| `number-stepper` | `components/lab/number-stepper.blade.php` + `js/lab/number-stepper.js` | séries e descanso do treino, dias do programa | número rola inteiro (não dígito a dígito); compacto abaixo de `sm` |
| `segmented-control` | `components/lab/segmented-control.blade.php` + `js/lab/segmented-control.js` | abas A/B/C, validade da fase, treino e esforço no registro de treino, visão da agenda (mês/semana/lista) | molas viram transições CSS por borda via `@property --seg-*`; sem valor escolhido, a primeira opção recebe o Tab |
| `reorder-list` | `components/lab/reorder-list.blade.php`, `reorder-handle.blade.php` + `js/lab/reorder-list.js` | exercícios do treino | arraste é o `wire:sort` do Livewire; teclado e anúncios portados |
| `combobox` | `components/lab/combobox.blade.php` + `js/lab/combobox.js` | adicionar exercício ao treino | resultados vêm do servidor; sem a animação do avatar |
| `status-picker` (só o badge) | `components/lab/status-badge.blade.php` | status dos atendimentos (agenda em mês, semana e lista) e dos treinos realizados | só a ideia de forma + cor por status; a escolha usa botões em grade; treino parcial é meio círculo, "não fez" usa o traço de "faltou" |
| `toggle-switch` | `components/lab/toggle-switch.blade.php` + `js/lab/toggle-switch.js` | repetir atendimento toda semana, exercício feito no registro de treino | sem arrastar o botão; inclinação e assentamento em CSS |

## Avaliados e adiados

| Componente | Motivo |
|---|---|
| `mini-calendar` | no celular o seletor de data nativo é melhor; candidato para navegar a agenda por mês no polimento |

Validação no navegador: roteiro Playwright (login, abas por clique e teclado, stepper
persistindo após reload, reordenação por teclado com anúncio, combobox com setas + Enter,
viewport 390px sem rolagem horizontal).
