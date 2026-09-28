<?php

namespace App\Data;

/**
 * An exercise from either the gym API catalog or a team's custom exercises.
 *
 * Muscles are arrays of ['slug' => ..., 'name' => ..., 'group' => ...]. Pictures
 * come from the gym API for now (a still image and/or an animated GIF).
 */
readonly class CatalogExercise
{
    public const SOURCE_API = 'api';

    public const SOURCE_CUSTOM = 'custom';

    /**
     * @param  list<array{slug: string, name: string, group: string}>  $primaryMuscles
     * @param  list<array{slug: string, name: string, group: string}>  $auxMuscles
     * @param  list<string>  $equipment
     * @param  list<string>  $equipmentTypes  gym API types (livre, barra, maquina...); empty for custom exercises
     * @param  string|null  $mechanic  ExerciseMechanic value; null when untagged and for custom exercises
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
        public ?string $imageUrl = null,
        public ?string $gifUrl = null,
        public array $equipmentTypes = [],
        public ?string $mechanic = null,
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
     * Small reference picture for lists: the still image is lighter, the GIF is the fallback.
     * This and animationUrl() are the one place to change when pictures move elsewhere.
     */
    public function thumbnailUrl(): ?string
    {
        return $this->imageUrl ?? $this->gifUrl;
    }

    /**
     * Large reference picture: the GIF shows the whole movement, the still image is the fallback.
     */
    public function animationUrl(): ?string
    {
        return $this->gifUrl ?? $this->imageUrl;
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
            'image_url' => $this->imageUrl,
            'gif_url' => $this->gifUrl,
            'equipment_types' => $this->equipmentTypes,
            'mechanic' => $this->mechanic,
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
            imageUrl: $snapshot['image_url'] ?? null,
            gifUrl: $snapshot['gif_url'] ?? null,
            equipmentTypes: $snapshot['equipment_types'] ?? [],
            mechanic: $snapshot['mechanic'] ?? null,
        );
    }
}
