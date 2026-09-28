{{--
    Activation map of a workout: the body map (front and back) with each area shaded by
    how many of its exercises train it as a main muscle, 1, 2 or 3+, and the faintest
    shade for areas reached only as auxiliary. Pointing at or tapping an area shows its
    exercises; the chips below say the same in words and are the keyboard route.
    Pass the workout's exercises (CatalogExercise), or an activation already summarized.
--}}
@props(['exercises' => [], 'activation' => null])

@php
    $activation ??= app(App\Actions\Programs\SummarizeActivation::class)->handle($exercises);
    $areas = App\Services\BodyMap::areas();
    $chip = 'inline-flex h-7 items-center gap-1.5 rounded-md border border-line px-2 text-[13px] font-medium text-ink-muted transition-colors duration-150 ease-fluid hover:border-line-strong hover:text-ink focus-ring data-current:border-line-strong data-current:bg-selected data-current:text-ink';
@endphp

{{-- Sized by its container, not the screen: side by side when there is room, stacked in a narrow column. --}}
<div
    x-data="{ hover: null, pinned: null, get shown() { return this.hover ?? this.pinned }, pick(area) { this.pinned = this.pinned === area ? null : area } }"
    {{ $attributes->class('@container') }}
    data-test="activation-map"
>
    <div class="grid items-start gap-5 @xl:grid-cols-[minmax(0,16rem)_minmax(0,1fr)]">
        {{-- A pointer shortcut, hidden from assistive tech: the chips below cover the same ground. --}}
        <div
            aria-hidden="true"
            style="{{ $activation->style() }}"
            x-on:mouseover="hover = $event.target.closest('[data-region]')?.dataset.region ?? null"
            x-on:mouseleave="hover = null"
            x-on:click="const area = $event.target.closest('[data-region]')?.dataset.region; if (area) pick(area)"
            x-effect="$el.toggleAttribute('data-picking', shown !== null); $el.querySelectorAll('[data-region]').forEach(g => g.toggleAttribute('data-active', g.dataset.region === shown))"
            class="mx-auto grid w-full max-w-64 grid-cols-2 gap-[6%] select-none [&_[data-region]]:cursor-pointer [&_[data-region]]:transition-opacity [&_[data-region]]:duration-150 [&[data-picking]_[data-region]:not([data-active])]:opacity-35"
            data-test="activation-figure"
        >
            <svg viewBox="0 0 660.46 1206.46" class="h-auto w-full">{!! App\Services\BodyMap::markup('front') !!}</svg>
            <svg viewBox="0 0 660.46 1206.46" class="h-auto w-full">{!! App\Services\BodyMap::markup('back') !!}</svg>
        </div>

        <div class="min-w-0 space-y-4">
            <div class="min-h-28 rounded-lg bg-surface-2 p-3" aria-live="polite">
                <p x-show="shown === null" class="text-sm text-ink-subtle">
                    {{ $activation->isEmpty() ? __('No exercise with muscles on record yet.') : __('Point to or tap an area to see its exercises.') }}
                </p>

                @foreach ($areas as $area => $name)
                    @php $region = $activation->regions[$area] ?? null; @endphp
                    <div x-show="shown === '{{ $area }}'" x-cloak class="space-y-2" data-test="activation-detail" data-region-detail="{{ $area }}">
                        <div>
                            <div class="eyebrow">{{ $name }}</div>
                            <p class="text-sm font-medium tabular-nums text-ink">{{ trans_choice(':count exercise|:count exercises', count($region?->primary ?? [])) }}</p>
                        </div>

                        @if ($region?->primary)
                            <div>
                                <p class="text-xs text-ink-subtle">{{ __('Main activation in:') }}</p>
                                <ul class="mt-0.5 list-inside list-disc text-sm text-ink-muted">
                                    @foreach ($region->primary as $exercise)
                                        <li>{{ $exercise }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        @if ($region?->secondary)
                            <div>
                                <p class="text-xs text-ink-subtle">{{ __('Auxiliary in:') }}</p>
                                <ul class="mt-0.5 list-inside list-disc text-sm text-ink-subtle">
                                    @foreach ($region->secondary as $exercise)
                                        <li>{{ $exercise }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        @if ($region === null)
                            <p class="text-xs text-ink-subtle">{{ __('No exercise of this workout works this area.') }}</p>
                        @endif
                    </div>
                @endforeach
            </div>

            @unless ($activation->isEmpty())
                <ul class="flex flex-wrap gap-1.5" aria-label="{{ __('Areas worked') }}" data-test="activation-areas">
                    @foreach ([...$activation->primary(), ...$activation->secondaryOnly()] as $region)
                        <li>
                            <button
                                type="button"
                                x-on:click="pick('{{ $region->region }}')"
                                x-bind:aria-pressed="pinned === '{{ $region->region }}' ? 'true' : 'false'"
                                x-bind:data-current="shown === '{{ $region->region }}'"
                                class="{{ $chip }}"
                                data-test="activation-area"
                            >
                                <span class="size-2.5 shrink-0 rounded-sm" style="background: {{ $region->color() }}" aria-hidden="true"></span>
                                {{ $region->name }}
                                @if ($region->isSecondaryOnly())
                                    <span class="text-xs font-normal text-ink-subtle">{{ __('auxiliary') }}</span>
                                @else
                                    <span class="tabular-nums text-ink-subtle">{{ count($region->primary) }}</span>
                                @endif
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endunless

            <div class="space-y-1.5">
                <ul class="flex flex-wrap gap-x-3 gap-y-1 text-xs text-ink-subtle" aria-label="{{ __('Legend') }}">
                    @foreach ([
                        ['var(--bm-idle)', __('0 · no exercise')],
                        ['var(--am-1)', __('1 · 1 exercise')],
                        ['var(--am-2)', __('2 · 2 exercises')],
                        ['var(--am-3)', __('3 · 3+ exercises')],
                        ['var(--am-secondary)', __('Auxiliary only')],
                    ] as [$color, $label])
                        <li class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm" style="background: {{ $color }}" aria-hidden="true"></span>{{ $label }}</li>
                    @endforeach
                </ul>
                <p class="text-xs text-ink-subtle">{{ __('Each shade counts the exercises that train the area as a main muscle. Auxiliary muscles are shown apart and do not add to the count.') }}</p>
            </div>
        </div>
    </div>
</div>
