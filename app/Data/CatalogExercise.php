<?php

namespace App\Data;

readonly class CatalogExercise
{
    public const SOURCE_API = 'api';

    public const SOURCE_CUSTOM = 'custom';

    /**
     * @param  list<array{slug: string, name: string, group: string}>  $primaryMuscles
     * @param  list<array{slug: string, name: string, group: string}>  $auxMuscles
     * @param  list<string>  $equipment
     * @param  list<string>  $equipmentTypes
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
    ) {}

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

    public function thumbnailUrl(): ?string
    {
        return $this->imageUrl ?? $this->gifUrl;
    }

    public function animationUrl(): ?string
    {
        return $this->gifUrl ?? $this->imageUrl;
    }

    /**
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
