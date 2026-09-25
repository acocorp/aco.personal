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
 * Fakes kronos_gym_api with a tiny catalog: three muscles and four exercises,
 * split across two pages to exercise pagination.
 */
function fakeKronoGymApi(): void
{
    $muscle = fn (string $slug, string $name, string $group) => ['id' => $slug, 'nome' => $name, 'nomeEn' => null, 'slug' => $slug, 'grupo' => $group];
    $lombar = $muscle('lombar', 'Lombar', 'costas');
    $dorsal = $muscle('latissimo-dorso', 'Latíssimo do Dorso', 'costas');
    $quadriceps = $muscle('quadriceps', 'Quadríceps', 'pernas');

    $exercise = fn (string $slug, string $name, string $nameEn, array $primary, array $aux = []) => [
        'id' => $slug, 'slug' => $slug, 'nome' => $name, 'nome_en' => $nameEn, 'nivel' => 'iniciante',
        'musculos_primarios' => $primary, 'musculos_auxiliares' => $aux,
        'equipamentos' => [['nome' => 'Máquina', 'slug' => 'maquina']],
    ];

    Http::fake([
        '*/api/v1/musculos' => Http::response([$lombar, $dorsal, $quadriceps]),
        '*/api/v1/exercicios?limite=100&pagina=1' => Http::response([
            'total' => 4, 'pagina' => 1, 'paginas' => 2, 'limite' => 100,
            'dados' => [
                $exercise('lat-pulldown', 'Puxar para baixo', 'Wide-Grip Lat Pulldown', [$dorsal]),
                $exercise('leg-extensions', 'Extensões de pernas', 'Leg Extensions', [$quadriceps]),
            ],
        ]),
        '*/api/v1/exercicios?limite=100&pagina=2' => Http::response([
            'total' => 4, 'pagina' => 2, 'paginas' => 2, 'limite' => 100,
            'dados' => [
                $exercise('barbell-squat', 'Agachamento com barra', 'Barbell Squat', [$quadriceps], [$lombar]),
                $exercise('stiff-legged-deadlift', 'Levantamento terra', 'Stiff-Legged Barbell Deadlift', [$lombar]),
            ],
        ]),
    ]);
}
