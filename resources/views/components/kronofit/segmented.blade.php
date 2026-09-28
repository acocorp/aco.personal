{{--
    One choice among a few, all visible: views, periods, days, effort. Flux's segmented
    radio group (keyboard and ARIA included). options: [value => label], or
    [value => [icon, label]] for icons only (the label is announced, not shown).
    full: spans the row, options sharing it equally.
--}}
@props([
    'options' => [],
    'label',
    'size' => 'sm',
    'full' => false,
])

<flux:radio.group variant="segmented" :size="$size" aria-label="{{ $label }}" :attributes="$attributes->class([$full ? 'w-full' : 'w-fit max-w-full', 'overflow-x-auto'])">
    @foreach ($options as $value => $option)
        @if (is_array($option))
            <flux:radio :value="$value" :icon="$option[0]" :aria-label="$option[1]" />
        @else
            <flux:radio :value="$value" :label="$option" />
        @endif
    @endforeach
</flux:radio.group>
