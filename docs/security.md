# Segurança e privacidade

O aço.personal guarda dados de saúde de alunos. As regras abaixo explicam por que o código é como é; mudar qualquer uma delas é uma decisão, não um refactor.

## Escopo de time

- `TeamScope` é a fronteira entre times e falha fechado: uma request HTTP sem usuário autenticado não vê nada. Comandos e jobs não têm escopo e filtram por time explicitamente. Os testes se comportam como HTTP, para o caminho fechado continuar coberto.
- O escopo só é levantado em três lugares: `ShareLink` (o token é a credencial), `SharedLinkController` (só o que o link ativo aponta) e `StudentUserProvider` (login do aluno).
- Fases não têm `team_id` e dependem do escopo do aluno.

## Links compartilhados

- A URL leva um token aleatório de 32 bytes (base64url), nunca um id. A busca compara o hash SHA-256, que tem o índice único; o token também fica criptografado com a chave do app, só para o personal copiar o link de novo (`ShareLink`).
- Um link abre por `ShareLink::LIFETIME_HOURS` (o de consentimento, por `CONSENT_LIFETIME_DAYS`). Depois disso, compartilhar gera outro token, e o vencido é apagado após `KEEP_EXPIRED_DAYS`.
- As páginas públicas de treino (`SharedLinkController`) só mostram conteúdo de modelo: a fase ou o treino de um aluno não pode ser compartilhado, e nada ali lê alunos. O link de consentimento é o único que aponta para um aluno.
- Token errado, expirado ou digitado errado recebem o mesmo 404.
- As páginas de link mantêm o token fora do Referer (as fotos dos exercícios vêm de outro host), fora dos buscadores e fora de caches compartilhados (`PrivateLinkHeaders`).

## Dados de saúde

- Anexos de tarefa podem ter exames e laudos: ficam criptografados no disco privado e só saem pela rota de download, que checa a policy da tarefa, sempre como download (nunca abertos no navegador) e sem cache (`TaskAttachment`, `TaskAttachmentController`).
- `TaskAttachment::MAX_KB` acompanha o limite de 10 MB por request do nginx. As extensões aceitas são imagens, PDFs e documentos de escritório, nada que um navegador execute.
- Ficam fora do histórico (activity log): objetivo e notas do aluno, e a descrição da tarefa, que também é criptografada (`Student`, `Task`).
- O termo de saúde é aceito pelo aluno, ou pelo responsável abaixo de `Student::ADULT_AGE`. Ao mudar qualquer texto de consentimento (o diálogo do personal ou o do cadastro), suba `Students\RecordHealthConsent::TERMS_VERSION`, para cada registro dizer qual texto foi aceito.
- Revogar o termo impede registrar dado de saúde novo; o que já existe fica para o personal revisar e remover.
- Questão em aberto: se a revogação obriga a apagar os dados já registrados é uma decisão jurídica ainda não tomada.
- No cadastro pelo link do aluno, a autorização tem passo próprio, antes da pergunta de saúde, e é registrada como dada pelo aluno, mesmo que o personal já tenha confirmado ao cadastrá-lo.

## Sessões

- A sessão guarda o hash da senha do personal (`authenticateSessions()` em `bootstrap/app.php`). Quando a senha muda, toda outra sessão daquela conta cai no próximo request, inclusive a de quem tinha cadastrado o e-mail de outra pessoa antes do dono redefinir a senha. A sessão que fez a troca continua, porque grava o hash novo no fim do próprio request. As sessões ficam no redis, que não deixa listar as sessões de um usuário para apagar; por isso a checagem é por request.

## Link do aluno

- O personal cadastra o aluno, com um telefone ou um e-mail, e manda o link dele: `/aluno/acesso/{ulid}/{token}`. O token é o da troca de senha do Laravel (broker `students`): aleatório, guardado só como hash, de uso único, vence em 7 dias, e um link novo cancela o anterior. Não existe link de cadastro aberto, então ninguém cria aluno sem o personal.
- Sem senha, o link abre o cadastro em passos; com senha, só a troca de senha. Concluir o cadastro consome o token e trava a linha do aluno (`Students\Onboard`), então o mesmo link aberto em duas abas só vale numa.
- O aluno entra com o WhatsApp, o telefone ou o e-mail, e a senha (`FindByLogin`). Um mesmo contato pode abrir mais de um aluno (personais diferentes), e o login oferece a escolha de perfil.

## Abuso e IP do cliente

- O código limita o que custa caro; o volume (DDoS) fica na borda (Cloudflare na frente, `limit_req` no nginx), porque chega antes do PHP.
- As páginas de link abrem com `throttle:60,1` por IP. Os cliques do link do aluno vão pelo endpoint do Livewire, fora desse throttle, então a página limita por IP: 60 passos e 10 envios por minuto, contados antes da validação.
- Todos os limites usam `request()->ip()`. Atrás de proxy (Cloudflare, balanceador), `TRUSTED_PROXIES` lista os IPs ou faixas dele, separados por vírgula (as da Cloudflare estão em https://www.cloudflare.com/ips/); sem isso, todo mundo vira o IP do proxy e divide o mesmo limite. Nunca `*` com o servidor acessível direto: qualquer um forjaria o `X-Forwarded-For` e escaparia dos limites por IP.

## Login do personal

- A 2FA por app autenticador é obrigatória para entrar no app. Conta nova passa pelo onboarding (`EnsureOnboarded`, `OnboardingStep`): ativa a 2FA, guarda os códigos de recuperação e só então cria ou entra numa equipe. Até lá, app e configurações redirecionam para `/onboarding`; quem desativa a 2FA depois volta para lá e precisa guardar os códigos novos. Passkey não substitui o código: o login com senha só pede o código do app, então quem tivesse só passkey entraria com um fator.
- Login (senha, passkey, código da 2FA, Google) e cadastro contam como senha confirmada: a pessoa acabou de provar quem é, e o onboarding não para no meio pedindo a senha de novo. Depois de `auth.password_timeout`, Segurança e onboarding voltam a pedir.
- O captcha (Cloudflare Turnstile) falha fechado: sem chave, sem token, token recusado ou Cloudflare fora do ar, o formulário não passa (`Turnstile`). Cobre login, cadastro e esqueci a senha do personal (`VerifyTurnstile`) e o login do aluno. O link do aluno não tem captcha: o token secreto e de uso único já é a credencial. O token vale uma verificação; as telas Livewire o zeram depois de validar.
- O login com Google só confia no e-mail que o Google marca como confirmado (`Users\FromGoogle`):
  - Conta nova nasce com o e-mail verificado e sem senha. Ela confirma identidade pelo Google nas telas que pedem senha e só desconecta o Google depois de criar uma senha.
  - Conta existente com o mesmo e-mail é ligada ao Google só se o e-mail dela já foi confirmado. Uma conta nunca confirmada pode ter sido criada por outra pessoa com o e-mail da vítima; ligar o Google a ela daria a essa pessoa uma conta verificada.
  - Quem já tem 2FA passa pelo desafio do código depois do Google, como no login com senha.
  - Ligar o Google a uma conta logada exige senha confirmada há pouco (`GoogleController`); confirmar com o Google só vale para a conta do Google já ligada. Assim uma sessão roubada não liga o Google de outra pessoa para passar pela confirmação de senha.
