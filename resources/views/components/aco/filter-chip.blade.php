@props([
    'active' => false,
    'as' => 'button',
    'choice' => false,
    'count' => null,
    'icon' => null,
    'size' => 'sm',
])

@php
    $card = ($icon !== null || isset($figure)) && $size === 'lg';
    $classes = 'inline-flex shrink-0 cursor-pointer items-center gap-1.5 border font-semibold select-none transition-[color,background-color,border-color,box-shadow,scale] duration-150 ease-fluid '
        .match (true) {
            $card => 'group relative min-h-24 flex-col bg-surface justify-center gap-2.5 rounded-2xl px-3 py-4 text-center text-sm leading-tight hover:shadow-raised active:scale-[0.97] motion-reduce:active:scale-100',
            $size === 'lg' => 'min-h-11 justify-center rounded-xl px-3 py-2 text-center text-sm leading-tight',
            default => 'h-8 rounded-full px-3 text-[13px] whitespace-nowrap',
        };
    $off = 'border-line text-ink-muted hover:border-line-strong hover:text-ink';
    $on = 'border-transparent bg-ink text-surface';
    $glyph = $card
        ? 'size-7 opacity-70 transition-[opacity,scale] duration-150 ease-fluid group-hover:scale-110 group-hover:opacity-100 group-has-checked:opacity-100 motion-reduce:group-hover:scale-100'
        : 'size-3.5';
@endphp

@if ($as === 'checkbox' || $as === 'radio')
    <label {{ $attributes->only(['class', 'wire:key', 'data-test'])->class([
        $classes,
        'has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-focus',
        'border-dashed border-line text-ink-subtle opacity-70 hover:opacity-100 has-checked:border-solid has-checked:border-line-strong has-checked:bg-surface has-checked:text-ink has-checked:opacity-100' => $as === 'checkbox' && ! $choice,
        $off.' has-checked:border-transparent has-checked:bg-ink has-checked:text-surface has-checked:hover:border-transparent has-checked:hover:text-surface' => $as === 'radio' || $choice,
    ]) }}>
        <input type="{{ $as }}" class="peer sr-only" {{ $attributes->except(['class', 'wire:key', 'data-test']) }} />
        @if ($card)
            <flux:icon.check-circle variant="mini" class="absolute end-2 top-2 hidden size-4 peer-checked:block" />
        @endif
        @isset($figure)
            <span {{ $figure->attributes->class('grid size-7 place-items-center') }}>{{ $figure }}</span>
        @elseif ($icon)
            <flux:icon :icon="$icon" :variant="$card ? 'outline' : 'micro'" :class="$glyph" />
        @endisset
        {{ $slot }}
        @if ($count !== null)
            <span class="tabular-nums opacity-60">{{ $count }}</span>
        @endif
    </label>
@else
    <button type="button" aria-pressed="{{ $active ? 'true' : 'false' }}" {{ $attributes->class([$classes, 'focus-ring', $active ? $on : $off]) }}>
        @if ($icon)
            <flux:icon :icon="$icon" :variant="$card ? 'outline' : 'micro'" :class="$glyph" />
        @endif
        {{ $slot }}
        @if ($count !== null)
            <span class="tabular-nums opacity-60">{{ $count }}</span>
        @endif
    </button>
@endif
