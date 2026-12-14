<?php

use App\Models\Client;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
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

/**
 * @return array{client: string, token: string}
 */
function accessParams(Client $client): array
{
    return ['client' => $client->ulid, 'token' => Password::broker('clients')->createToken($client)];
}

/**
 * @param  array<string, mixed>  $fields
 */
function onboardingAt(Client $client, string $step, array $fields = []): Testable
{
    $page = Livewire::test('pages::client.access', accessParams($client));

    foreach (['consent' => true, 'injuries' => 'no', ...$fields] as $field => $value) {
        $page->set('form.'.$field, $value);
    }

    foreach (range(1, 4) as $i) {
        if ($page->get('step') === $step) {
            break;
        }

        $page->call('next')->assertHasNoErrors();
    }

    return $page->assertSet('step', $step);
}
