@props([
    'options' => [],
    'label',
    'name' => null,
])

@php($name ??= 'toggle-'.Str::random(8))

<div role="radiogroup" aria-label="{{ $label }}" {{ $attributes->only(['class', 'data-test'])->class('flex h-5 w-fit gap-0.5 rounded-md bg-selected p-0.5') }}>
    @foreach ($options as $value => $text)
        <label class="grid cursor-pointer place-items-center rounded px-1.5 text-[10px] leading-none font-semibold tracking-wider text-ink-subtle uppercase transition-colors duration-150 ease-fluid hover:text-ink has-checked:bg-surface has-checked:text-ink has-checked:shadow-raised has-focus-visible:outline-2 has-focus-visible:outline-offset-1 has-focus-visible:outline-focus">
            <input type="radio" name="{{ $name }}" value="{{ $value }}" class="sr-only" {{ $attributes->except(['class', 'data-test']) }} />
            {{ $text }}
        </label>
    @endforeach
</div>
