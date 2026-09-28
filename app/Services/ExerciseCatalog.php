<?php

namespace App\Services;

use App\Data\CatalogExercise;
use App\Enums\EquipmentFilter;
use App\Enums\ExerciseLevel;
use App\Enums\ExerciseMechanic;
use App\Models\CustomExercise;
use App\Models\ExerciseAlias;
use BackedEnum;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Searches the gym API catalog together with the current team's custom
 * exercises and aliases, understanding Brazilian gym jargon.
 */
class ExerciseCatalog
{
    public const DEFAULT_LIMIT = 30;

    /** Words that carry no meaning in an exercise search. */
    private const STOPWORDS = ['a', 'o', 'e', 'de', 'da', 'do', 'das', 'dos', 'com', 'na', 'no', 'em', 'para'];

    /** @var Collection<int, CatalogExercise>|null */
    private ?Collection $exercises = null;

    /** @var Collection<string, CatalogExercise>|null */
    private ?Collection $exercisesByRef = null;

    /** @var Collection<string, list<string>>|null */
    private ?Collection $aliases = null;

    public function __construct(private KronofitGymApi $api)
    {
        //
    }

    /**
     * Filters narrow by the main muscles (a muscle group from the API, or body map
     * areas), equipment, mechanic and level; within each filter any picked value
     * is enough. Exercises that work more of the picked areas come first, then the
     * popular ones, then the team's own. Custom exercises have no equipment type,
     * mechanic or level, so those filters leave them out.
     *
     * @param  list<EquipmentFilter>  $equipment
     * @param  list<string>  $areas
     * @param  list<ExerciseMechanic>  $mechanics
     * @param  list<ExerciseLevel>  $levels
     * @param  array<string, int>  $popularity  weight by exercise key, e.g. how often the team did it
     * @return Collection<int, CatalogExercise>
     */
    public function search(
        string $query,
        ?string $muscleGroup = null,
        int $limit = self::DEFAULT_LIMIT,
        array $equipment = [],
        array $areas = [],
        array $mechanics = [],
        array $levels = [],
        array $popularity = [],
    ): Collection {
        $normalized = self::normalize($query);
        $tokens = $this->tokens($normalized);
        $types = array_merge(...array_map(fn (EquipmentFilter $filter) => $filter->types(), $equipment));
        $values = fn (array $cases) => array_map(fn (BackedEnum $case) => $case->value, $cases);

        return $this->all()
            ->when($muscleGroup, fn (Collection $all) => $all->filter(
                fn (CatalogExercise $exercise) => collect($exercise->primaryMuscles)->contains('group', $muscleGroup)
            ))
            ->when($types !== [], fn (Collection $all) => $all->filter(
                fn (CatalogExercise $exercise) => array_intersect($exercise->equipmentTypes, $types) !== []
            ))
            ->when($mechanics !== [], fn (Collection $all) => $all->filter(
                fn (CatalogExercise $exercise) => in_array($exercise->mechanic, $values($mechanics), true)
            ))
            ->when($levels !== [], fn (Collection $all) => $all->filter(
                fn (CatalogExercise $exercise) => in_array($exercise->level, $values($levels), true)
            ))
            ->map(fn (CatalogExercise $exercise) => [
                'exercise' => $exercise,
                'score' => $this->score($exercise, $normalized, $tokens),
                'areas' => count(array_intersect($areas, BodyMap::regions($exercise->primaryMuscles)['primary'])),
                'popularity' => $popularity[$exercise->key()] ?? 0,
            ])
            ->filter(fn (array $hit) => $hit['score'] !== null && ($areas === [] || $hit['areas'] > 0))
            ->sortBy([
                fn (array $a, array $b) => $a['score'] <=> $b['score'],
                fn (array $a, array $b) => $b['areas'] <=> $a['areas'],
                fn (array $a, array $b) => $b['popularity'] <=> $a['popularity'],
                fn (array $a, array $b) => $b['exercise']->isCustom() <=> $a['exercise']->isCustom(),
                fn (array $a, array $b) => strlen($a['exercise']->name) <=> strlen($b['exercise']->name),
            ])
            ->take($limit)
            ->pluck('exercise')
            ->values();
    }

    /**
     * What to swap in when the machine is taken or the student cannot do it:
     * exercises sharing a main muscle, ranked by how close they are. Each shared
     * main muscle counts most, then the auxiliary muscles they also work, the same
     * mechanic and the same kind of equipment; extra main muscles count against.
     *
     * @return Collection<int, CatalogExercise>
     */
    public function alternativesFor(CatalogExercise $exercise, int $limit = 6): Collection
    {
        $primary = array_column($exercise->primaryMuscles, 'slug');
        $aux = array_column($exercise->auxMuscles, 'slug');

        if ($primary === []) {
            return collect();
        }

        return $this->all()
            ->reject(fn (CatalogExercise $other) => $other->key() === $exercise->key())
            ->map(function (CatalogExercise $other) use ($exercise, $primary, $aux) {
                $theirs = array_column($other->primaryMuscles, 'slug');
                $shared = count(array_intersect($primary, $theirs));
                $worked = [...$theirs, ...array_column($other->auxMuscles, 'slug')];

                $score = 3 * $shared
                    + count(array_intersect($aux, $worked))
                    + ($exercise->mechanic !== null && $exercise->mechanic === $other->mechanic ? 1 : 0)
                    + (array_intersect($exercise->equipmentTypes, $other->equipmentTypes) !== [] ? 1 : 0)
                    - (count($theirs) - $shared);

                return ['exercise' => $other, 'shared' => $shared, 'score' => $score];
            })
            ->filter(fn (array $hit) => $hit['shared'] > 0)
            ->sortBy([
                fn (array $a, array $b) => $b['score'] <=> $a['score'],
                fn (array $a, array $b) => strlen($a['exercise']->name) <=> strlen($b['exercise']->name),
            ])
            ->take($limit)
            ->pluck('exercise')
            ->values();
    }

    public function find(string $key): ?CatalogExercise
    {
        [$source, $ref] = array_pad(explode(':', $key, 2), 2, '');

        return match ($source) {
            CatalogExercise::SOURCE_CUSTOM => CustomExercise::find((int) $ref)?->toCatalogExercise(),
            CatalogExercise::SOURCE_API => $this->findApiExercise($ref),
            default => null,
        };
    }

    /**
     * The catalog merged its duplicates, so an old ref leads to the exercise that stayed.
     */
    private function findApiExercise(string $ref): ?CatalogExercise
    {
        $byRef = $this->exercisesByRef ??= $this->apiExercises()->keyBy('ref');

        if (($exercise = $byRef->get($ref)) !== null) {
            return $exercise;
        }

        $current = $this->api->redirects()->get($ref);

        return $current !== null ? $byRef->get($current) : null;
    }

    /**
     * The current reference picture for an exercise, which may come from a snapshot:
     * pictures are looked up live, so a workout shows the catalog's latest ones.
     * Custom exercises have no pictures.
     */
    public function thumbnailFor(CatalogExercise $exercise): ?string
    {
        return $exercise->isCustom() ? null : ($this->find($exercise->key()) ?? $exercise)->thumbnailUrl();
    }

    public function animationFor(CatalogExercise $exercise): ?string
    {
        return $exercise->isCustom() ? null : ($this->find($exercise->key()) ?? $exercise)->animationUrl();
    }

    /**
     * @return list<string>
     */
    public function aliasesFor(string $key): array
    {
        return $this->aliases()->get($key, []);
    }

    /**
     * Drop the memoized aliases after they change within the same request.
     */
    public function forgetAliases(): void
    {
        $this->aliases = null;
    }

    public static function normalize(string $value): string
    {
        return Str::of($value)->ascii()->lower()->squish()->toString();
    }

    /**
     * @return Collection<int, CatalogExercise>
     */
    private function all(): Collection
    {
        return CustomExercise::query()->orderBy('name')->get()
            ->map(fn (CustomExercise $exercise) => $exercise->toCatalogExercise())
            ->concat($this->apiExercises());
    }

    /**
     * @return Collection<int, CatalogExercise>
     */
    private function apiExercises(): Collection
    {
        return $this->exercises ??= $this->api->exercises();
    }

    /**
     * @return Collection<string, list<string>>
     */
    private function aliases(): Collection
    {
        if ($this->aliases === null) {
            /** @var Collection<string, list<string>> $aliases */
            $aliases = ExerciseAlias::query()->get(['exercise_key', 'alias'])
                ->groupBy('exercise_key')
                ->map(fn (Collection $rows) => $rows->pluck('alias')->values()->all());

            $this->aliases = $aliases;
        }

        return $this->aliases;
    }

    /**
     * Each token is a list of alternatives; an exercise matches a token when it
     * contains any of them. Multi-word jargon ("barra fixa") is one token.
     *
     * @return list<list<string>>
     */
    private function tokens(string $query): array
    {
        /** @var array<string, list<string>> $synonyms */
        $synonyms = config('exercise_synonyms', []);
        $tokens = [];
        $rest = " {$query} ";

        $phrases = array_values(array_filter(array_keys($synonyms), fn (string $key) => str_contains($key, ' ')));
        usort($phrases, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        foreach ($phrases as $phrase) {
            if (str_contains($rest, " {$phrase} ")) {
                $tokens[] = [$phrase, ...array_map(self::normalize(...), $synonyms[$phrase])];
                $rest = str_replace(" {$phrase} ", ' ', $rest);
            }
        }

        $words = array_diff(array_filter(explode(' ', trim($rest))), self::STOPWORDS);

        foreach ($words as $word) {
            $tokens[] = [$word, ...array_map(self::normalize(...), $synonyms[$word] ?? [])];
        }

        return $tokens;
    }

    /**
     * Lower is better; null means no match.
     *
     * @param  list<list<string>>  $tokens
     */
    private function score(CatalogExercise $exercise, string $query, array $tokens): ?int
    {
        if ($tokens === []) {
            return 3;
        }

        $name = self::normalize($exercise->name);
        $aliases = self::normalize(implode(' | ', $this->aliasesFor($exercise->key())));
        $haystack = $name.' | '.self::normalize((string) $exercise->nameEn).' | '.$aliases;

        foreach ($tokens as $alternatives) {
            if (! collect($alternatives)->contains(fn (string $alternative) => str_contains($haystack, $alternative))) {
                return null;
            }
        }

        return match (true) {
            str_starts_with($name, $query) => 0,
            $aliases !== '' && str_contains($aliases, $query) => 1,
            str_contains($name, $query) => 2,
            default => 3,
        };
    }
}
