@props(['feeling'])

@if ($feeling === App\Enums\Feeling::Pain)
    <flux:icon.exclamation-circle {{ $attributes->class('size-6 text-danger') }} />
@else
    <span aria-hidden="true" {{ $attributes->class('flex h-5 items-end gap-[3px]') }}>
        @foreach ([2, 3, 4, 5] as $index => $height)
            <span @class(['w-1 rounded-sm bg-current', 'opacity-20' => $index >= $feeling->level()]) style="height: {{ $height * 4 }}px"></span>
        @endforeach
    </span>
@endif
