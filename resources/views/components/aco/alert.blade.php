@props([
    'tone' => 'info',
    'title' => null,
    'icon' => null,
])

@php
    $tone = App\Enums\Tone::of($tone) ?? App\Enums\Tone::Info;
    $icon ??= match ($tone) {
        App\Enums\Tone::Warning, App\Enums\Tone::Danger => 'exclamation-triangle',
        App\Enums\Tone::Success => 'check-circle',
        default => 'information-circle',
    };
@endphp

<div role="{{ in_array($tone, [App\Enums\Tone::Warning, App\Enums\Tone::Danger], true) ? 'alert' : 'status' }}" {{ $attributes->class([
    'flex gap-3 rounded-xl border px-4 py-3 text-sm',
    $tone->alert(),
]) }}>
    <flux:icon :icon="$icon" variant="mini" :class="'mt-px size-4 shrink-0 '.$tone->text()" />

    <div class="min-w-0 flex-1 space-y-1">
        @if ($title)
            <p class="font-medium text-ink">{{ $title }}</p>
        @endif
        @if ($slot->isNotEmpty())
            <div class="text-ink-muted">{{ $slot }}</div>
        @endif
    </div>

    @isset($actions)
        <div class="flex shrink-0 flex-wrap items-start gap-2">{{ $actions }}</div>
    @endisset
</div>
