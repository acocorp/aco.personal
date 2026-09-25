// Ported from xevrion/ui-lab (combobox), MIT © 2026 Yash Bavadiya.
//
// Results are rendered by Livewire; this handles the listbox: one highlight
// for the whole list gliding from row to row (so arrowing reads as a single
// thing moving), keyboard navigation, and picking without losing focus.

const ROW = 56;

export default ({ handler }) => ({
    open: false,
    active: 0,
    // True once the highlight reflects intent, so tabbing past a list opened
    // by a click never picks the first row.
    engaged: false,
    jump: true,

    options() {
        return [...this.$refs.listbox.querySelectorAll('[role="option"]')];
    },

    get activeId() {
        return this.open ? this.options()[this.active]?.id ?? null : null;
    },

    show() {
        this.open = true;
        this.jump = true;
    },

    hide() {
        this.open = false;
        this.engaged = false;
    },

    // Called after each Livewire render of the results.
    reset() {
        this.active = 0;
        this.jump = true;
        this.placePill();
    },

    placePill() {
        const pill = this.$refs.pill;
        if (!pill) return;
        const jump = this.jump || window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        this.jump = false;
        pill.style.transition = jump ? 'none' : '';
        pill.style.transform = `translateY(${this.active * ROW}px)`;
        if (jump) {
            void pill.offsetHeight;
            pill.style.transition = '';
        }
        this.options()[this.active]?.scrollIntoView({ block: 'nearest' });
    },

    moveTo(index) {
        const count = this.options().length;
        if (!count) return;
        this.engaged = true;
        this.active = (index + count) % count;
        this.placePill();
    },

    choose(option) {
        if (!option) return;
        this.$wire.call(handler, option.dataset.value);
        this.hide();
    },

    onKeydown(event) {
        const count = this.options().length;
        const keys = {
            ArrowDown: () => (this.open ? this.moveTo(this.active + 1) : this.show()),
            ArrowUp: () => (this.open ? this.moveTo(this.active - 1) : this.show()),
            Home: () => this.open && this.moveTo(0),
            End: () => this.open && this.moveTo(count - 1),
            Enter: () => this.open && count && this.choose(this.options()[this.active]),
            Escape: () => this.hide(),
        };
        const run = keys[event.key];
        if (!run) return;
        if (event.key !== 'Home' && event.key !== 'End' || this.open) event.preventDefault();
        run();
    },

    onPointerMove(event, index) {
        if (event.pointerType === 'touch' || index === this.active) return;
        this.engaged = true;
        this.active = index;
        this.placePill();
    },
});
