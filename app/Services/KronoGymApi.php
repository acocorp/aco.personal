<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Client for kronos_gym_api, the exercise catalog service.
 *
 * Catalog data changes rarely, so responses are cached. Failures return an
 * empty collection instead of breaking the page; callers decide how to degrade.
 */
class KronoGymApi
{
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
        $cacheKey = "kronos_gym_api:{$key}";

        if (($cached = Cache::get($cacheKey)) !== null) {
            return $cached;
        }

        try {
            $data = $this->request()->get($path)->throw()->json();
        } catch (ConnectionException|RequestException $e) {
            Log::warning('kronos_gym_api request failed', ['path' => $path, 'error' => $e->getMessage()]);

            return [];
        }

        $data = is_array($data) ? $data : [];

        Cache::put($cacheKey, $data, (int) config('services.kronos_gym_api.cache_ttl'));

        return $data;
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl((string) config('services.kronos_gym_api.url'))
            ->acceptJson()
            ->timeout((int) config('services.kronos_gym_api.timeout'))
            ->retry(2, 200, throw: false);
    }
}
