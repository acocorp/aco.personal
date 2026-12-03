# Decisões de arquitetura

## ADR-001: Campo de data próprio

### Contexto

`type="date"` e `type="time"` seguem o idioma do navegador: um Chrome em inglês mostra 11/28/2026 e 07:00 AM. O Flux gratuito instalado (2.20) não tem date picker; o dele é do Flux Pro.

### Decisão

`aco.date-input`: o usuário digita dd/mm/aaaa, e um botão (ou Alt + ↓) abre o calendário. O `wire:model` continua em Y-m-d, e `min`/`max` limitam o calendário. Horário usa `flux:input mask="99:99"`.

### Consequências

As datas aparecem no mesmo formato em qualquer navegador. O componente e o calendário dele são mantidos aqui, cobertos por `DateInputTest`.

## ADR-002: Stepper numérico portado do ui-lab

### Contexto

Séries, descanso, dias da fase, duração e semanas do atendimento pedem um campo de número com mais e menos, usável no celular. O Flux gratuito não tem stepper.

### Decisão

Portar o `number-stepper` do [xevrion/ui-lab](https://github.com/xevrion/ui-lab) (React, MIT) para Blade + Alpine: `aco/stepper` e `js/aco/stepper.js`, mantendo teclado, ARIA e `prefers-reduced-motion`.

### Consequências

A licença fica em `NOTICE`. Correções do original não chegam sozinhas: o port é mantido aqui.

## ADR-003: Lista reordenável portada do ui-lab

### Contexto

Exercícios do treino e treinos do cronograma são reordenados por arraste e por teclado. O Livewire 4 traz o arraste (`wire:sort`), mas não traz teclado nem anúncios para leitor de tela.

### Decisão

Usar o `wire:sort` para o arraste e portar do `reorder-list` do ui-lab o teclado e os anúncios: `aco/reorder-list`, `aco/reorder-handle` e `js/aco/reorder-list.js`.

### Consequências

A licença fica em `NOTICE`. O arraste continua sendo do Livewire; só a camada de acessibilidade é mantida aqui.

## ADR-004: Ícone de status baseado no ui-lab

### Contexto

Status nunca pode ser só cor, e o `flux:badge` dá rótulo e tom, mas não uma forma por status.

### Decisão

`aco/status-icon`, baseado no badge do `status-picker` do ui-lab: forma e cor por status, usado em atendimentos e treinos registrados.

### Consequências

A licença fica em `NOTICE`.
