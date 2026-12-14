@props([
    'tabs' => [],
    'label',
    'live' => [],
])

@php
    $keys = array_map('strval', array_keys($tabs));
    $default = $keys[0] ?? '';
    $counts = collect($tabs)->filter(fn ($tab) => is_array($tab))->map(fn ($tab) => (int) $tab[1])->all();
@endphp

<div
    x-data="{
        keys: @js($keys),
        tab: @js($default),
        counts: @js((object) $counts),
        init() {
            this.fromHash();
        },
        fromHash() {
            const hash = window.location.hash.slice(1);
            if (this.keys.includes(hash)) this.tab = hash;
        },
        select(key, focus = false) {
            this.tab = key;
            history.replaceState(history.state, '', '#' + key);
            if (focus) this.$nextTick(() => this.$refs['tab-' + key]?.focus());
        },
        move(offset) {
            const index = (this.keys.indexOf(this.tab) + offset + this.keys.length) % this.keys.length;
            this.select(this.keys[index], true);
        },
    }"
    x-on:hashchange.window="fromHash()"
    x-on:aco-tab-count.window="if ($event.detail.tab in counts) counts[$event.detail.tab] = $event.detail.count"
    {{ $attributes }}
>
    <div
        role="tablist"
        aria-label="{{ $label }}"
        x-on:keydown.right.prevent="move(1)"
        x-on:keydown.left.prevent="move(-1)"
        x-on:keydown.home.prevent="select(keys[0], true)"
        x-on:keydown.end.prevent="select(keys[keys.length - 1], true)"
        class="-mx-4 flex gap-1 overflow-x-auto px-4 pb-1 scrollbar-none sm:mx-0 sm:px-0"
    >
        @foreach ($tabs as $key => $tab)
            @php [$text, $count] = is_array($tab) ? $tab : [$tab, null]; @endphp
            <button
                type="button"
                role="tab"
                id="tab-{{ $key }}"
                x-ref="tab-{{ $key }}"
                aria-controls="panel-{{ $key }}"
                :aria-selected="tab === @js((string) $key)"
                :tabindex="tab === @js((string) $key) ? 0 : -1"
                x-on:click="select(@js((string) $key))"
                class="group flex h-9 shrink-0 items-center gap-1.5 rounded-full px-3.5 text-sm font-semibold whitespace-nowrap text-ink-muted transition-colors duration-150 ease-fluid hover:bg-hover hover:text-ink focus-ring aria-selected:bg-ink aria-selected:text-surface aria-selected:hover:bg-ink aria-selected:hover:text-surface"
                data-test="tab-{{ $key }}"
            >
                {{ $text }}
                @if (in_array($key, $live, true))
                    <span x-show="counts[@js((string) $key)] > 0" x-text="counts[@js((string) $key)]" @unless ($count) x-cloak @endunless class="rounded-full bg-selected px-1.5 text-2xs font-semibold tabular-nums text-ink-muted group-aria-selected:bg-surface/20 group-aria-selected:text-surface" data-test="tab-{{ $key }}-count">{{ $count ?: '' }}</span>
                @elseif ($count !== null)
                    <span class="rounded-full bg-selected px-1.5 text-2xs font-semibold tabular-nums text-ink-muted group-aria-selected:bg-surface/20 group-aria-selected:text-surface">{{ $count }}</span>
                @endif
            </button>
        @endforeach
    </div>

    {{ $slot }}
</div>
