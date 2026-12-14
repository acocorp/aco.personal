@props([
    'place' => null,
    'summary' => null,
    'row' => '',
])

<li {{ $attributes->class([
    'relative bg-surface',
    'px-2 sm:px-2.5' => $place,
    'pt-2 sm:pt-2.5' => $place === 'first',
    'pb-2 sm:pb-2.5' => $place === 'last',
    'border-b-0' => in_array($place, ['first', 'middle'], true),
]) }}>
    <div @class([
        'border-x border-line bg-surface-2' => $place,
        'rounded-t-xl border-t' => $place === 'first',
        'rounded-b-xl border-b' => $place === 'last',
    ])>
        @if ($place === 'first')
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1 px-3 pt-2.5 text-xs text-ink-muted" data-test="superset">
                <x-aco.badge tone="solid" icon="link">{{ __('Superset') }}</x-aco.badge>
                <span>{{ $summary }}</span>
            </div>
        @endif

        <div @class([
            'flex',
            $row,
            'border-b border-line' => in_array($place, ['first', 'middle'], true),
        ])>
            {{ $slot }}
        </div>
    </div>

    {{ $after ?? '' }}
</li>
