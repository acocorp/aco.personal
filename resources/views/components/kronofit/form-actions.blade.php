{{--
    The buttons that end a form: secondary ones first, the main one last, on the right.
    In pages (divided) a hairline separates them from the fields; on phones they stick
    above the bottom navigation so the save button is always at hand. Inside dialogs, plain.
--}}
@props(['divided' => false])

<div {{ $attributes->class([
    'flex flex-wrap items-center justify-end gap-2',
    'mt-6' => ! $divided,
    'mt-8 border-t border-line pt-5 max-md:sticky max-md:bottom-[calc(4rem+env(safe-area-inset-bottom))] max-md:z-20 max-md:-mx-4 max-md:bg-canvas max-md:px-4 max-md:pb-3' => $divided,
]) }}>
    {{ $slot }}
</div>
