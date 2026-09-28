<?php

use App\Data\CatalogExercise;
use App\Enums\RestrictionSeverity;
use App\Enums\RestrictionTarget;
use App\Models\CustomExercise;
use App\Models\ExerciseAlias;
use App\Models\StudentRestriction;
use App\Models\User;
use App\Services\ExerciseCatalog;
use App\Services\KronofitGymApi;
use App\Services\RestrictionChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeKronofitGymApi();
    $this->actingAs($this->user = User::factory()->create());
});

/**
 * Replace the default fake: Http::fake() appends stubs, so earlier ones would still answer first.
 *
 * @param  array<string, mixed>  $stubs
 */
function freshHttpFake(array $stubs): void
{
    Http::swap(new Factory);
    Http::fake($stubs);
    Cache::flush();
    app()->forgetScopedInstances();
}

function searchNames(string $query, ?string $group = null): array
{
    return app(ExerciseCatalog::class)->search($query, $group)->pluck('name')->all();
}

describe('catalog loading', function () {
    it('reads every page of the catalog and caches it', function () {
        expect(app(KronofitGymApi::class)->exercises())->toHaveCount(4);

        app()->forgetScopedInstances();
        app(KronofitGymApi::class)->exercises();

        Http::assertSentCount(2);
    });

    it('caches nothing when a page fails', function () {
        freshHttpFake([
            '*/api/v1/exercicios?limite=100&pagina=1' => Http::response(['paginas' => 2, 'dados' => []]),
            '*/api/v1/exercicios?limite=100&pagina=2' => Http::response(null, 500),
        ]);

        expect(app(KronofitGymApi::class)->exercises())->toBeEmpty()
            ->and(Cache::has(KronofitGymApi::EXERCISES_CACHE_KEY))->toBeFalse();
    });

    it('warms the cache from the command line', function () {
        $this->artisan('catalog:warm')
            ->expectsOutputToContain('Cached 4 exercises and 3 muscles.')
            ->assertSuccessful();
    });

    it('fails the warm command when the API is down', function () {
        freshHttpFake(['*' => Http::response(null, 503)]);

        $this->artisan('catalog:warm')->assertFailed();
    });
});

describe('search', function () {
    it('understands Brazilian gym jargon through the English name', function () {
        expect(searchNames('puxada'))->toBe(['Puxar para baixo'])
            ->and(searchNames('cadeira extensora'))->toBe(['Extensões de pernas'])
            ->and(searchNames('stiff'))->toBe(['Levantamento terra']);
    });

    it('ignores accents, case and filler words', function () {
        expect(searchNames('AGACHAMENTO com BARRA'))->toBe(['Agachamento com barra'])
            ->and(searchNames('extensoes'))->toBe(['Extensões de pernas']);
    });

    it('filters by muscle region', function () {
        expect(searchNames('', 'pernas'))->toBe(['Extensões de pernas', 'Agachamento com barra']);
    });

    it('finds exercises by the team aliases, only for that team', function () {
        ExerciseAlias::create(['exercise_key' => 'api:lat-pulldown', 'alias' => 'pulley frente']);

        expect(searchNames('pulley frente'))->toBe(['Puxar para baixo']);

        $this->actingAs(User::factory()->create());
        app()->forgetScopedInstances();

        expect(searchNames('pulley frente'))->toBe([]);
    });

    it('includes the team custom exercises, and only those', function () {
        CustomExercise::create([
            'name' => 'Agachamento no banco',
            'primary_muscles' => [['slug' => 'quadriceps', 'name' => 'Quadríceps', 'group' => 'pernas']],
            'aux_muscles' => [],
        ]);

        expect(searchNames('agachamento'))->toBe(['Agachamento no banco', 'Agachamento com barra']);

        $this->actingAs(User::factory()->create());
        app()->forgetScopedInstances();

        expect(searchNames('agachamento'))->toBe(['Agachamento com barra']);
    });

    it('finds an exercise by key and hides other teams custom exercises', function () {
        $catalog = app(ExerciseCatalog::class);
        $foreign = CustomExercise::factory()->create();

        expect($catalog->find('api:barbell-squat')?->name)->toBe('Agachamento com barra')
            ->and($catalog->find('custom:'.$foreign->id))->toBeNull()
            ->and($catalog->find('nonsense'))->toBeNull();
    });
});

describe('restriction checker', function () {
    function restriction(RestrictionTarget $type, string $slug): StudentRestriction
    {
        return new StudentRestriction([
            'target_type' => $type, 'target_slug' => $slug, 'target_name' => $slug, 'severity' => RestrictionSeverity::Avoid,
        ]);
    }

    it('flags an auxiliary muscle hit and tells it apart from a primary one', function () {
        $squat = app(ExerciseCatalog::class)->find('api:barbell-squat');
        $lowerBack = restriction(RestrictionTarget::Muscle, 'lombar');
        $checker = app(RestrictionChecker::class);

        expect($checker->conflicts($squat, [$lowerBack]))->toHaveCount(1)
            ->and($checker->hitsPrimary($squat, $lowerBack))->toBeFalse()
            ->and($checker->hitsPrimary(app(ExerciseCatalog::class)->find('api:stiff-legged-deadlift'), $lowerBack))->toBeTrue();
    });

    it('flags a whole-region restriction', function () {
        $pulldown = app(ExerciseCatalog::class)->find('api:lat-pulldown');

        expect(app(RestrictionChecker::class)->conflicts($pulldown, [restriction(RestrictionTarget::MuscleGroup, 'costas')]))->toHaveCount(1)
            ->and(app(RestrictionChecker::class)->conflicts($pulldown, [restriction(RestrictionTarget::MuscleGroup, 'pernas')]))->toBeEmpty();
    });

    it('round-trips an exercise through its snapshot', function () {
        $squat = app(ExerciseCatalog::class)->find('api:barbell-squat');

        expect(CatalogExercise::fromSnapshot($squat->toSnapshot()))->toEqual($squat);
    });
});
