<h1 align="center">aço.personal</h1>

<p align="center">Gestão de alunos e treinos para personal trainers: agenda, fases de treino, registro de sessões, tarefas automáticas e uma área onde o aluno entra para ver o próprio treino.</p>

<p align="center"><a href="https://github.com/acocorp/aco.personal/actions/workflows/ci.yml"><img src="https://github.com/acocorp/aco.personal/actions/workflows/ci.yml/badge.svg" alt="CI"></a></p>

## O que faz

- **Alunos**: cadastro pelo personal, completado pelo aluno no link dele, objetivos, restrições, termo de saúde, acompanhamento e histórico.
- **Área do aluno**: login próprio para ver o treino e aceitar o termo de saúde.
- **Agenda**: mês, semana e lista; um atendimento pode ser agendado de qualquer página.
- **Fases e treinos**: fases por aluno, treinos por dia e modelos reaproveitáveis.
- **Registro de sessões**: cargas e progressão por exercício.
- **Exercícios**: catálogo vindo da aco.api, com busca por sinônimos.
- **Tarefas**: quadro de tarefas e automações que avisam quando um aluno some, a fase acaba, falta registrar presença ou um treino está vazio.
- **Equipes**: o aluno é da equipe e tem um personal responsável, que pode ficar vazio até o dono alocar. O dono vê todos os alunos; os demais, só os seus. A página da equipe mostra quem está nela e a carga de cada um (alunos, atendimentos da semana, tarefas abertas); quem sai ou é removido deixa os alunos sem responsável ou passa para outro membro.

## Desenvolvimento

Requer Docker, [just](https://just.systems) e o repositório da aco.api em `../aco.api` (ou no caminho de `ACO_API_PATH`), que o compose sobe junto.

```sh
cp .env.example .env
just up
just composer setup
just dev
```

O app fica em `http://localhost:8090`.

| Tarefa | O que roda |
|---|---|
| `just check` | Pint e PHPStan (`composer check`) |
| `just test` | Pest (`composer test`) |
| `just artisan test --filter=...` | um teste só |
| `just fresh` | recria o banco do zero com os seeders (`migrate:fresh --seed`); apaga os dados locais |
| `just build` | build dos assets |
| `just logs` | logs do app e da fila |
| `just gym-api-restore` | restaura o dump de exercícios da aco.api no Postgres do compose (roda no host) |

O CI roda os mesmos `composer check` e `composer test`.

## Docs

- [Design system](docs/design-system.md)
- [Segurança e privacidade](docs/security.md)
- [Armadilhas de desenvolvimento](docs/development.md)
- [Migração da UI](docs/ui-migration.md)
- [Decisões de arquitetura](ADR.md)
