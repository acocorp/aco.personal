{{--
    A day at a glance, leading a row of a dated list (logged workouts, sessions):
    the short weekday over dd/mm, so the eye runs down the dates before the text.
--}}
@props(['date'])

<div {{ $attributes->class('flex w-11 flex-col items-center rounded-md bg-surface-2 py-1 leading-none ring-1 ring-line') }}>
    <span class="text-2xs font-medium text-ink-subtle uppercase">{{ Illuminate\Support\Str::of($date->translatedFormat('D'))->trim('.') }}</span>
    <span class="mt-1 text-xs font-semibold tabular-nums text-ink">{{ $date->format('d/m') }}</span>
</div>
