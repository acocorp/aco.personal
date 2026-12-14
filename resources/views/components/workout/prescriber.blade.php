@props(['user' => null])

@if ($user)
    <p {{ $attributes->class('flex items-center gap-1.5 text-sm text-ink-muted') }} data-test="prescriber">
        <flux:icon.identification variant="micro" class="size-4 shrink-0 text-ink-subtle" />
        <x-aco.meta :items="[__('Prescribed by :name', ['name' => $user->name]), $user->cref ? 'CREF '.$user->cref : null]" />
    </p>
@endif
