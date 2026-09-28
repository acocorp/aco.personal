<?php

use App\Services\KronofitGymApi;
use Illuminate\Support\Facades\Http;

function fakeMuscles(): void
{
    Http::fake([
        '*/api/v1/musculos' => Http::response([
            ['id' => '1', 'nome' => 'Lombar', 'nomeEn' => 'Lower Back', 'slug' => 'lombar', 'grupo' => 'costas'],
            ['id' => '2', 'nome' => 'Quadríceps', 'nomeEn' => 'Quadriceps', 'slug' => 'quadriceps', 'grupo' => 'pernas'],
        ]),
    ]);
}

describe('gym api client', function () {
    it('caches the catalog', function () {
        fakeMuscles();
        $api = app(KronofitGymApi::class);

        $api->muscles();
        $api->muscles();

        Http::assertSentCount(1);
        expect($api->muscleGroups()->all())->toBe(['costas' => 'Costas', 'pernas' => 'Pernas']);
    });

    it('returns an empty list and does not cache a failure', function () {
        Http::fake([
            '*/api/v1/musculos' => Http::sequence()
                ->push(null, 500)
                ->push(null, 500)
                ->push([['id' => '1', 'nome' => 'Lombar', 'slug' => 'lombar', 'grupo' => 'costas']]),
        ]);
        $api = app(KronofitGymApi::class);

        expect($api->muscles())->toBeEmpty()
            ->and($api->muscles())->toHaveCount(1);
    });
});
