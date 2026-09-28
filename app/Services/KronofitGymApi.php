<?php

namespace App\Services;

use App\Data\CatalogExercise;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Client for kronofit_gym_api, the exercise catalog service.
 *
 * Catalog data changes rarely, so responses are cached. Failures return an
 * empty collection instead of breaking the page; callers decide how to degrade.
 */
class KronofitGymApi
{
    /** Versioned: bump it when the compacted row shape changes, so stale rows are not reused. */
    public const EXERCISES_CACHE_KEY = 'kronofit_gym_api:exercises:v3';

    /**
     * @return Collection<int, array{slug: string, name: string, group: string}>
     */
    public function muscles(): Collection
    {
        /** @var list<array{slug: string, nome: string, grupo: string}> $muscles */
        $muscles = $this->cached('muscles', '/api/v1/musculos');

        return collect($muscles)
            ->map(fn (array $muscle) => [
                'slug' => $muscle['slug'],
                'name' => $muscle['nome'],
                'group' => $muscle['grupo'],
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * The whole exercise catalog, compacted (no instructions) and cached.
     *
     * The API has no name search and pages at most 100 items, so the catalog is
     * fetched page by page and searched locally. A partial failure caches nothing.
     *
     * @return Collection<int, CatalogExercise>
     */
    public function exercises(): Collection
    {
        $cacheKey = self::EXERCISES_CACHE_KEY;

        /** @var list<array<string, mixed>> $rows */
        $rows = Cache::get($cacheKey) ?? $this->fetchExercises();

        if ($rows !== [] && ! Cache::has($cacheKey)) {
            Cache::put($cacheKey, $rows, (int) config('services.kronofit_gym_api.cache_ttl'));
        }

        return collect($rows)->map(fn (array $row) => CatalogExercise::fromSnapshot($row));
    }

    /**
     * Old slug => current slug, for exercises the catalog merged into another one
     * (duplicates across its sources). Stored keys may still carry the old slug.
     *
     * @return Collection<string, string>
     */
    public function redirects(): Collection
    {
        /** @var array{dados?: list<array{de: string, para: string}>} $data */
        $data = $this->cached('redirects', '/api/v1/redirecionamentos');

        return collect($data['dados'] ?? [])->mapWithKeys(fn (array $row) => [$row['de'] => $row['para']]);
    }

    /**
     * Drop cached catalog data so the next read fetches fresh data.
     */
    public function flush(): void
    {
        Cache::forget('kronofit_gym_api:muscles');
        Cache::forget('kronofit_gym_api:redirects');
        Cache::forget(self::EXERCISES_CACHE_KEY);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchExercises(): array
    {
        $rows = [];
        $page = 1;

        try {
            do {
                $response = $this->request()
                    ->get('/api/v1/exercicios', ['limite' => 100, 'pagina' => $page])
                    ->throw()
                    ->json();

                foreach ($response['dados'] ?? [] as $exercise) {
                    $rows[] = $this->compact($exercise)->toSnapshot();
                }

                $pages = (int) ($response['paginas'] ?? 1);
                $page++;
            } while ($page <= $pages);
        } catch (ConnectionException|RequestException $e) {
            Log::warning('kronofit_gym_api catalog fetch failed', ['page' => $page, 'error' => $e->getMessage()]);

            return [];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $exercise
     */
    private function compact(array $exercise): CatalogExercise
    {
        $muscles = fn (array $list) => array_values(array_map(fn (array $muscle) => [
            'slug' => $muscle['slug'],
            'name' => $muscle['nome'],
            'group' => $muscle['grupo'],
        ], $list));

        return new CatalogExercise(
            source: CatalogExercise::SOURCE_API,
            ref: $exercise['slug'],
            name: $exercise['nome'],
            nameEn: $exercise['nome_en'] ?? null,
            primaryMuscles: $muscles($exercise['musculos_primarios'] ?? []),
            auxMuscles: $muscles($exercise['musculos_auxiliares'] ?? []),
            equipment: array_values(array_map(fn (array $item) => $item['nome'], $exercise['equipamentos'] ?? [])),
            level: $exercise['nivel'] ?? null,
            imageUrl: $exercise['imagem_url'] ?? null,
            gifUrl: $exercise['gif_url'] ?? null,
            equipmentTypes: array_values(array_unique(array_map(fn (array $item) => $item['tipo'] ?? 'outro', $exercise['equipamentos'] ?? []))),
            mechanic: $exercise['mecanica'] ?? null,
        );
    }

    /**
     * Muscle groups derived from the muscle list, keyed by slug.
     *
     * @return Collection<string, string>
     */
    public function muscleGroups(): Collection
    {
        return $this->muscles()
            ->pluck('group')
            ->unique()
            ->mapWithKeys(fn (string $group) => [$group => self::groupLabel($group)])
            ->sort();
    }

    public static function groupLabel(string $group): string
    {
        return match ($group) {
            'bracos' => 'Braços',
            'costas' => 'Costas',
            'core' => 'Core',
            'gluteos' => 'Glúteos',
            'ombros' => 'Ombros',
            'panturrilha' => 'Panturrilha',
            'peitoral' => 'Peitoral',
            'pernas' => 'Pernas',
            'pescoco' => 'Pescoço',
            default => ucfirst($group),
        };
    }

    /**
     * @return array<mixed>
     */
    private function cached(string $key, string $path): array
    {
        $cacheKey = "kronofit_gym_api:{$key}";

        if (($cached = Cache::get($cacheKey)) !== null) {
            return $cached;
        }

        try {
            $data = $this->request()->get($path)->throw()->json();
        } catch (ConnectionException|RequestException $e) {
            Log::warning('kronofit_gym_api request failed', ['path' => $path, 'error' => $e->getMessage()]);

            return [];
        }

        $data = is_array($data) ? $data : [];

        Cache::put($cacheKey, $data, (int) config('services.kronofit_gym_api.cache_ttl'));

        return $data;
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl((string) config('services.kronofit_gym_api.url'))
            ->acceptJson()
            ->timeout((int) config('services.kronofit_gym_api.timeout'))
            ->retry(2, 200, throw: false);
    }
}
