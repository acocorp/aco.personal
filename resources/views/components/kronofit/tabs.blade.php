{{--
    Tabs over one context (the student's profile): every panel is rendered and the
    tabs only switch which one shows, so switching is instant and nothing reloads.
    The open tab lives in the URL hash (#historico), so it survives a reload and can
    be linked. tabs: [key => label] or [key => [label, count]]. Panels: kronofit.tab-panel.
    live: keys whose count follows the kf-tab-count window event ({ tab, count }) and
    hides at zero, for counts that change on the page (pending items).
--}}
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
    x-on:kf-tab-count.window="if ($event.detail.tab in counts) counts[$event.detail.tab] = $event.detail.count"
    {{ $attributes }}
>
    <div
        role="tablist"
        aria-label="{{ $label }}"
        x-on:keydown.right.prevent="move(1)"
        x-on:keydown.left.prevent="move(-1)"
        x-on:keydown.home.prevent="select(keys[0], true)"
        x-on:keydown.end.prevent="select(keys[keys.length - 1], true)"
        class="-mx-4 flex gap-1 overflow-x-auto border-b border-line px-4 scrollbar-none sm:mx-0 sm:px-0"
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
                class="relative -mb-px flex h-10 shrink-0 items-center gap-1.5 px-3 text-sm font-medium whitespace-nowrap text-ink-subtle transition-colors duration-150 ease-fluid hover:text-ink focus-ring after:absolute after:inset-x-2 after:bottom-0 after:h-0.5 after:rounded-full aria-selected:text-ink aria-selected:after:bg-ink"
                data-test="tab-{{ $key }}"
            >
                {{ $text }}
                @if (in_array($key, $live, true))
                    <span x-show="counts[@js((string) $key)] > 0" x-text="counts[@js((string) $key)]" @unless ($count) x-cloak @endunless class="rounded bg-selected px-1 text-2xs tabular-nums text-ink-muted" data-test="tab-{{ $key }}-count">{{ $count ?: '' }}</span>
                @elseif ($count !== null)
                    <span class="rounded bg-selected px-1 text-2xs tabular-nums text-ink-muted">{{ $count }}</span>
                @endif
            </button>
        @endforeach
    </div>

    {{ $slot }}
</div>
