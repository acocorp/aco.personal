<?php

namespace App\Data;

/**
 * An exercise from either the gym API catalog or a team's custom exercises.
 *
 * Muscles are arrays of ['slug' => ..., 'name' => ..., 'group' => ...].
 */
readonly class CatalogExercise
{
    public const SOURCE_API = 'api';

    public const SOURCE_CUSTOM = 'custom';

    /**
     * @param  list<array{slug: string, name: string, group: string}>  $primaryMuscles
     * @param  list<array{slug: string, name: string, group: string}>  $auxMuscles
     * @param  list<string>  $equipment
     */
    public function __construct(
        public string $source,
        public string $ref,
        public string $name,
        public ?string $nameEn,
        public array $primaryMuscles,
        public array $auxMuscles = [],
        public array $equipment = [],
        public ?string $level = null,
    ) {
        //
    }

    /**
     * Stable identifier across sources, e.g. "api:leg-press" or "custom:12".
     */
    public function key(): string
    {
        return $this->source.':'.$this->ref;
    }

    public function isCustom(): bool
    {
        return $this->source === self::SOURCE_CUSTOM;
    }

    /**
     * @return list<array{slug: string, name: string, group: string}>
     */
    public function muscles(): array
    {
        return [...$this->primaryMuscles, ...$this->auxMuscles];
    }

    /**
     * Frozen copy stored on a workout item, so old workouts survive catalog changes.
     *
     * @return array<string, mixed>
     */
    public function toSnapshot(): array
    {
        return [
            'source' => $this->source,
            'ref' => $this->ref,
            'name' => $this->name,
            'name_en' => $this->nameEn,
            'primary_muscles' => $this->primaryMuscles,
            'aux_muscles' => $this->auxMuscles,
            'equipment' => $this->equipment,
            'level' => $this->level,
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public static function fromSnapshot(array $snapshot): self
    {
        return new self(
            source: $snapshot['source'],
            ref: (string) $snapshot['ref'],
            name: $snapshot['name'],
            nameEn: $snapshot['name_en'] ?? null,
            primaryMuscles: $snapshot['primary_muscles'] ?? [],
            auxMuscles: $snapshot['aux_muscles'] ?? [],
            equipment: $snapshot['equipment'] ?? [],
            level: $snapshot['level'] ?? null,
        );
    }
}
