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

## ADR-005: Campo de senha nova com sugestão

### Contexto

O cadastro do aluno pelo link dele pede uma senha, e o aluno entra depois com o WhatsApp, o telefone ou o e-mail e ela. O Flux não sugere senha, e o `Str::password()` do Laravel mistura maiúsculas, minúsculas e símbolos, ruim de digitar no celular. O navegador só oferece salvar quando reconhece o par usuário e senha, e o formulário do Livewire não navega ao enviar.

### Decisão

`aco.new-password` e `js/aco/new-password.js`: "Sugerir uma senha" gera no aparelho (`crypto.getRandomValues`) três blocos de 4 letras minúsculas e números sem os ambíguos (0, o, 1, l, i), como `k7mp-q3vx-8hrt`, e mostra a senha num `flux:input copyable` pedindo para copiar. Um campo oculto `autocomplete="username"` leva o WhatsApp junto da senha. A página dispara `password-saved` quando a conta existe, e o componente guarda o par com `navigator.credentials.store` onde o navegador tem `PasswordCredential` (Chrome e Android); nos outros fica o pedido de salvar do próprio navegador.

### Consequências

A senha sugerida nunca passa pelo servidor antes do envio. Safari e Firefox dependem do gerenciador de senhas deles.

## ADR-006: Tema único, branco com blocos pretos

### Contexto

O produto era escuro por padrão, com claro e "Sistema" em Aparência, e a ação primária era a única cor de marca (branco no escuro). A direção nova (blend v3 da ideia "aço.personal — casca Laravel Cloud" no Mocha) é monocromática e fica no meio: base branca, com alguns blocos em preto para destacar, e identidade de academia pelo tipo condensado (Barlow Condensed) e pelas peças de treino (anel de frequência, semana treinada, semanas da fase, boneco de músculos).

### Decisão

Um tema só. `:root` é o claro; a classe `.dark` deixa de ir no `<html>` e passa a marcar o **bloco preto**: qualquer elemento com `dark` troca os tokens `--aco-*` e as variantes `dark:` do Flux só dentro dele (`card dark` é o card preto). A página Aparência, a rota `appearance.edit` e o script do `@fluxAppearance` saem. Cor fica só para atenção (âmbar) e problema (vermelho); "feito", "ativo" e o acento passam a ser tinta.

### Consequências

Não existe mais modo escuro para o usuário escolher. Toda peça nova precisa funcionar nos dois contextos (branco e bloco preto), o que vem de graça usando só os tokens. O mapa de ativação troca a escala vermelha por uma escala de tinta.

## ADR-007: Sem equipe pessoal automática; onboarding antes do app

### Contexto

Toda conta nascia com uma equipe pessoal com o nome do personal, que não podia ser apagada e servia de volta para quem saía ou era removido de outra equipe. Quem chegava por convite ficava com uma equipe vazia além da que o convidou, e o 2FA obrigatório só aparecia depois, como um aviso na Segurança.

### Decisão

A conta nasce sem equipe. Na primeira entrada, `/onboarding` leva por quatro passos em ordem: ativar 2FA, guardar os códigos de recuperação, criar uma equipe ou aceitar um convite pendente, e o primeiro aluno (pode pular). O passo atual não é guardado: `OnboardingStep::current()` deduz do estado da conta (2FA ativo, `recovery_saved_at`, equipe atual, `onboarded_at`), e só os passos sem rastro próprio ganham uma data. `EnsureOnboarded` substitui o `RequireTwoFactor` no app e nas configurações. Quem sai da última equipe fica sem equipe (`resetTeam()`) e volta ao passo da equipe.

### Consequências

O progresso não se perde nem desincroniza: sair no meio, ativar o 2FA por outro caminho ou perder a equipe depois cai sempre no passo certo. As equipes pessoais que já existem continuam como estão (`is_personal`). Uma conta pode existir sem equipe, então tudo que supõe `currentTeam` fica atrás do `EnsureOnboarded`.

## ADR-008: Foto de perfil recortada no navegador

### Contexto

A foto enviada pelo Perfil aparece como avatar pequeno em todo o app, e a de celular chega com vários MB e fora do quadrado. O servidor não tem GD nem Imagick, e nenhuma dependência instalada recorta ou reduz imagem.

### Decisão

`aco.avatar-input` e `js/aco/avatar-input.js`: o navegador lê a imagem com `createImageBitmap`, recorta o centro num canvas de 256×256 e envia um webp (png onde o navegador não gera webp) por `$wire.upload`. O servidor só aceita jpg, png ou webp de até 1 MB e 512×512 (`Users\Avatar` salva e apaga a anterior), o que barra quem tentar mandar o original sem passar pelo recorte.

### Consequências

Sem dependência nova e sem mexer no Dockerfile. O enquadramento é sempre o centro; ajustar a área fica para quando fizer falta. Imagem que o navegador não lê (HEIC fora do Safari) pede JPG, PNG ou WebP.


## ADR-009: O aluno é da equipe; o personal é o responsável

### Contexto

`students.trainer_id` era obrigatório e restrito: todo aluno pertencia a um personal, uma conta com alunos não podia ser apagada e quem saía da equipe deixava alunos presos a alguém de fora. O dono e os admins viam todos os alunos; os outros, só os seus.

### Decisão

O aluno pertence à equipe (`team_id`). O vínculo com o personal é `clients.responsible_id`, que pode ficar vazio. O banco garante a regra sozinho: a FK composta `(team_id, responsible_id) → team_members (team_id, user_id)` só aceita como responsável um membro da equipe do aluno, e `ON DELETE SET NULL (responsible_id)` (Postgres 15+) deixa o aluno sem responsável quando o membro sai da equipe ou apaga a conta.

Só o dono (`TeamPermission::ManageClients`) vê todos os alunos e aloca o responsável; admin e personal veem os alunos pelos quais respondem. Quem cadastra sem ser dono fica como responsável. Atendimento de aluno sem responsável fica com o dono (`Client::trainerId()`), porque `appointments.trainer_id` continua obrigatório: é quem dá a aula. Ao sair ou ser removido, os alunos ficam sem responsável ou passam para quem o dono escolher, e os próximos atendimentos, as tarefas abertas e as regras vão para essa pessoa ou para o dono (`Teams\RemoveMember`). A regra de tarefa "responsável pelo aluno" passou a se chamar `responsible`.

### Consequências

Aluno sem responsável aparece só para o dono: no Painel, no filtro "Sem responsável" de Alunos e na página da equipe. Admin perdeu a visão de todos os alunos. O histórico antigo (`activity_log`) foi renomeado de `trainer_id` para `responsible_id`, e alunos cujo personal já não era da equipe ficaram sem responsável na migração.

## ADR-010: Cliente no código, aluno na tela

### Contexto

O código chamava de `student` quem contrata o personal, tradução literal de "aluno". No inglês do ramo, o termo é `client`; `student` lembra escola e curso.

### Decisão

Todo identificador passou a usar `client`: tabelas (`clients`, `client_notes`, `client_tags`, `client_restrictions`), colunas `client_id`, modelos, enums, policies, ações, guard e provider de autenticação (`client`), rotas (`clients.*` e `client.*`), componentes e o alias de morph. A migração renomeia também índices, constraints, sequências e o tipo `student` em `activity_log` e `share_links`. A tela continua em português com "aluno", e os caminhos públicos que já foram enviados (`/aluno/...`) não mudaram.

### Consequências

O guard novo desloga uma vez quem estava logado na área do aluno. Endereços salvos em `/{equipe}/students/...` deixam de abrir; o caminho agora é `/{equipe}/clients/...`. Jobs `ReconcileStudentTasks` que estiverem na fila no deploy falham, então a fila precisa estar vazia antes de migrar.

