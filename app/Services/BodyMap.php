<?php

namespace App\Services;

final class BodyMap
{
    public const SPRITE = 'images/body-map.svg';

    public const REGIONS = [
        'abdominais' => ['abdominals'],
        'abdutores' => ['glutes'],
        'adutores' => ['quads'],
        'antebraco' => ['forearms'],
        'biceps-braquial' => ['biceps'],
        'braquial' => ['biceps'],
        'braquiorradial' => ['forearms'],
        'core' => ['abdominals', 'obliques', 'lowerback'],
        'deltoide-anterior' => ['front-shoulders'],
        'deltoides' => ['front-shoulders', 'rear-shoulders'],
        'dorso-superior' => ['traps-middle', 'rear-shoulders'],
        'estabilizadores-tornozelo' => ['calves'],
        'extensores-punho' => ['forearms'],
        'flexores-punho' => ['forearms'],
        'flexores-quadril' => ['quads'],
        'gluteos' => ['glutes'],
        'isquiotibiais' => ['hamstrings'],
        'latissimo-dorso' => ['lats'],
        'lombar' => ['lowerback'],
        'manguito-rotador' => ['rear-shoulders'],
        'maos' => ['hands'],
        'medio-dorso' => ['traps-middle'],
        'obliquos' => ['obliques'],
        'panturrilha' => ['calves'],
        'peitoral-maior' => ['chest'],
        'pescoco' => ['traps'],
        'punhos' => ['forearms'],
        'quadriceps' => ['quads'],
        'romboides' => ['traps-middle'],
        'soleo' => ['calves'],
        'tornozelos' => ['calves'],
        'trapezio' => ['traps', 'traps-middle'],
        'triceps-braquial' => ['triceps'],
    ];

    private static ?string $spriteUrl = null;

    /** @var array<string, string> */
    private static array $markup = [];

    /**
     * @return array<string, string>
     */
    public static function areas(): array
    {
        $areas = [
            'abdominals' => __('Abs'),
            'biceps' => __('Biceps'),
            'calves' => __('Calves'),
            'chest' => __('Chest'),
            'forearms' => __('Forearms'),
            'front-shoulders' => __('Front shoulders'),
            'glutes' => __('Glutes'),
            'hamstrings' => __('Hamstrings'),
            'hands' => __('Hands'),
            'lats' => __('Lats'),
            'lowerback' => __('Lower back'),
            'obliques' => __('Obliques'),
            'quads' => __('Quads'),
            'rear-shoulders' => __('Rear shoulders'),
            'traps' => __('Traps'),
            'traps-middle' => __('Mid back'),
            'triceps' => __('Triceps'),
        ];

        asort($areas, SORT_NATURAL | SORT_FLAG_CASE);

        return $areas;
    }

    /**
     * @param  list<array{slug: string}>  $primary
     * @param  list<array{slug: string}>  $auxiliary
     * @return array{primary: list<string>, secondary: list<string>}
     */
    public static function regions(array $primary, array $auxiliary = []): array
    {
        $lit = fn (array $muscles): array => array_values(array_unique(array_merge(
            ...array_map(fn (array $muscle) => self::REGIONS[$muscle['slug']] ?? [], $muscles),
        )));

        $main = $lit($primary);

        return [
            'primary' => $main,
            'secondary' => array_values(array_diff($lit($auxiliary), $main)),
        ];
    }

    /**
     * @param  array{primary: list<string>, secondary: list<string>}  $regions
     */
    public static function style(array $regions): string
    {
        return collect($regions['primary'])->map(fn (string $region) => "--m-{$region}:var(--bm-primary)")
            ->concat(collect($regions['secondary'])->map(fn (string $region) => "--m-{$region}:var(--bm-secondary)"))
            ->implode(';');
    }

    public static function markup(string $side): string
    {
        if (! isset(self::$markup[$side])) {
            preg_match('#<symbol id="'.preg_quote($side, '#').'"[^>]*>(.*?)</symbol>#s', (string) file_get_contents(public_path(self::SPRITE)), $match);

            self::$markup[$side] = preg_replace('#<g style="fill:var\(--m-([a-z-]+),#', '<g data-region="$1" style="fill:var(--m-$1,', $match[1] ?? '') ?? '';
        }

        return self::$markup[$side];
    }

    /**
     * @return list<string>
     */
    public static function areasOn(string $side): array
    {
        preg_match_all('#data-region="([a-z-]+)"#', self::markup($side), $matches);

        return array_values(array_unique($matches[1]));
    }

    public static function spriteUrl(): string
    {
        return self::$spriteUrl ??= '/'.self::SPRITE.'?v='.substr((string) md5_file(public_path(self::SPRITE)), 0, 8);
    }
}
