@props(['fixed' => false])

<div {{ $attributes->class([
    'z-20 bg-linear-to-t from-canvas from-70% to-transparent pt-5 pb-[max(1.25rem,env(safe-area-inset-bottom))]',
    'fixed inset-x-0 bottom-0' => $fixed,
    'sticky bottom-0 px-4' => ! $fixed,
]) }}>
    <div @class(['flex items-center gap-2', 'mx-auto w-full max-w-xl px-4 sm:px-6' => $fixed])>
        {{ $slot }}
    </div>
</div>
