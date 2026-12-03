@props([
    'icon',
    'label',
    'variant' => 'ghost',
    'size' => 'sm',
])

<flux:tooltip :content="$label">
    <flux:button :variant="$variant" :size="$size" :icon="$icon" :aria-label="$label" :attributes="$attributes" />
</flux:tooltip>
