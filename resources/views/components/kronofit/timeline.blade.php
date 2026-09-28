{{-- A vertical history, newest first. Items are kronofit.timeline-item. --}}
<ol {{ $attributes->class('relative space-y-5 before:absolute before:inset-y-2 before:inset-s-[4.5px] before:w-px before:bg-line') }}>
    {{ $slot }}
</ol>
