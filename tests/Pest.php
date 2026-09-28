<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
 // ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Fakes kronofit_gym_api with a tiny catalog: three muscles and four exercises,
 * split across two pages to exercise pagination. Pictures cover every case:
 * the pulldown has both, the squat only a GIF, the leg extension only a still
 * image and the deadlift none. Equipment: cable, machine and two barbells.
 * The squat is intermediate, the rest beginner; the deadlift has no mechanic.
 * The catalog merged "wide-grip-lat-pulldown" into the pulldown.
 */
function fakeKronofitGymApi(): void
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
