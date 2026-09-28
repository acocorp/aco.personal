{{--
    A centered modal for short forms and decisions. A Flux modal: open it with
    Flux::modal($name)->show() or flux:modal.trigger. End the content with
    kronofit.form-actions (the main action last), inside the <form> when it submits.
    size xl: a wide working modal (the exercise picker), full screen on phones.
--}}
@props([
    'name',
    'title' => null,
    'description' => null,
    'size' => 'md',
])

@php
    $modalAttributes = $attributes->class([
        'w-full',
        match ($size) {
            'sm' => 'max-w-sm',
            'lg' => 'max-w-2xl',
            'xl' => 'max-w-6xl max-sm:min-h-dvh max-sm:max-w-none max-sm:rounded-none',
            default => 'max-w-lg',
        },
    ]);
@endphp

<flux:modal :name="$name" :closable="false" data-kf-dialog :attributes="$modalAttributes">
    <div class="flex items-start gap-3 px-5 pt-5">
        <div class="min-w-0 flex-1">
            <h2 class="text-base font-semibold text-ink">{{ $title }}</h2>
            @if ($description)
                <p class="mt-1 text-sm text-ink-muted">{{ $description }}</p>
            @endif
        </div>

        <flux:modal.close>
            <flux:button variant="ghost" size="sm" icon="x-mark" class="-me-1.5 -mt-1" :aria-label="__('Close')" />
        </flux:modal.close>
    </div>

    <div class="px-5 pt-4 pb-5">
        {{ $slot }}
    </div>
</flux:modal>
