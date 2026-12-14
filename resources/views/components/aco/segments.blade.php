@props([
    'done' => 0,
    'total' => 1,
    'label',
    'tone' => 'success',
])

@php($tone = App\Enums\Tone::of($tone) ?? App\Enums\Tone::Success)

<span role="img" aria-label="{{ $label }}" {{ $attributes->class('flex gap-[3px]') }}>
    @foreach (range(1, max(1, $total)) as $week)
        <span aria-hidden="true" @class(['h-1.5 flex-1 rounded-full', $week <= $done ? $tone->bar() : 'bg-selected'])></span>
    @endforeach
</span>
