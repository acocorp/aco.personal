<?php

use App\Actions\Students\CreateSignupLink;
use App\Livewire\Forms\Signup;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->in('Feature');

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

function fakeAcoApi(): void
{
    $muscle = fn (string $slug, string $name, string $group) => ['id' => $slug, 'nome' => $name, 'nomeEn' => null, 'slug' => $slug, 'grupo' => $group];
    $lombar = $muscle('lombar', 'Lombar', 'costas');
    $dorsal = $muscle('latissimo-dorso', 'Latíssimo do Dorso', 'costas');
    $quadriceps = $muscle('quadriceps', 'Quadríceps', 'pernas');

    $equipment = [
        'cabo' => ['nome' => 'Cabo / Polia', 'slug' => 'cabo', 'tipo' => 'cabo'],
        'maquina' => ['nome' => 'Máquina', 'slug' => 'maquina', 'tipo' => 'maquina'],
        'barra' => ['nome' => 'Barra', 'slug' => 'barra', 'tipo' => 'barra'],
    ];

    $exercise = fn (string $slug, string $name, string $nameEn, array $primary, array $aux = [], bool $image = false, bool $gif = false, string $gear = 'maquina', string $level = 'iniciante', ?string $mechanic = null) => [
        'id' => $slug, 'slug' => $slug, 'nome' => $name, 'nome_en' => $nameEn, 'nivel' => $level, 'mecanica' => $mechanic,
        'musculos_primarios' => $primary, 'musculos_auxiliares' => $aux,
        'equipamentos' => [$equipment[$gear]],
        'imagem_url' => $image ? "https://cdn.test/images/{$slug}.jpg" : null,
        'gif_url' => $gif ? "https://cdn.test/gifs/{$slug}.gif" : null,
    ];

    Http::fake([
        '*/api/v1/musculos' => Http::response([$lombar, $dorsal, $quadriceps]),
        '*/api/v1/redirecionamentos' => Http::response(['dados' => [['de' => 'wide-grip-lat-pulldown', 'para' => 'lat-pulldown']]]),
        '*/api/v1/exercicios?limite=100&pagina=1' => Http::response([
            'total' => 4, 'pagina' => 1, 'paginas' => 2, 'limite' => 100,
            'dados' => [
                $exercise('lat-pulldown', 'Puxar para baixo', 'Wide-Grip Lat Pulldown', [$dorsal], image: true, gif: true, gear: 'cabo', mechanic: 'composto'),
                $exercise('leg-extensions', 'Extensões de pernas', 'Leg Extensions', [$quadriceps], image: true, mechanic: 'isolamento'),
            ],
        ]),
        '*/api/v1/exercicios?limite=100&pagina=2' => Http::response([
            'total' => 4, 'pagina' => 2, 'paginas' => 2, 'limite' => 100,
            'dados' => [
                $exercise('barbell-squat', 'Agachamento com barra', 'Barbell Squat', [$quadriceps], [$lombar], gif: true, gear: 'barra', level: 'intermediario', mechanic: 'composto'),
                $exercise('stiff-legged-deadlift', 'Levantamento terra', 'Stiff-Legged Barbell Deadlift', [$lombar], gear: 'barra'),
            ],
        ]),
    ]);
}

function turnstile(bool $passes = true): string
{
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => $passes])]);

    return 'turnstile-token';
}

function signupCodeOf(User $user): string
{
    $membership = $user->teamMemberships()->where('team_id', $user->current_team_id)->sole();
    app(CreateSignupLink::class)->handle($membership);

    return (string) $membership->signup_code;
}

/**
 * @param  array<string, mixed>  $fields
 */
function signupAt(string $code, string $step, array $fields = []): Testable
{
    $page = Livewire::test('pages::shared.signup', ['code' => $code]);

    foreach (['name' => 'João Silva', 'phone' => '(11) 98888-7777', 'consent' => true, 'injuries' => 'no', ...$fields] as $field => $value) {
        $page->set('form.'.$field, $value);
    }

    foreach (array_keys(Signup::STEPS) as $name) {
        if ($name === $step) {
            break;
        }

        $page->call('next')->assertHasNoErrors();
    }

    return $page->assertSet('step', $step);
}
