@props(['date'])

<div {{ $attributes->class('flex w-12 flex-col items-center rounded-xl bg-surface-2 py-1.5 leading-none') }}>
    <span class="text-2xs font-semibold tracking-wider text-ink-subtle uppercase">{{ Illuminate\Support\Str::of($date->translatedFormat('D'))->trim('.') }}</span>
    <span class="mt-1 headline text-base text-ink">{{ $date->format('d/m') }}</span>
</div>
