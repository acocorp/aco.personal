// Ported from xevrion/ui-lab (segmented-control), MIT © 2026 Yash Bavadiya.
//
// The pill travels like an inchworm: the edge facing the move leaves and lands
// first, the trailing edge follows on a softer curve with a touch of give.
// The pill is an inverted copy of the row clipped to the selected option, so
// each label recolors exactly as the pill's edge crosses it.

const LEAD = '180ms cubic-bezier(0.23, 1, 0.32, 1)';
const TRAIL = '360ms cubic-bezier(0.34, 1.2, 0.64, 1)';
const KEYS = '150ms cubic-bezier(0.23, 1, 0.32, 1)';

const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

export default ({ value = null } = {}) => ({
    value,
    mode: 'place',
    ready: false,
    left: 0,

    init() {
        this.$nextTick(() => this.measure('place'));
        this.$watch('value', () => this.$nextTick(() => this.measure(this.mode)));
        this.observer = new ResizeObserver(() => this.measure('place'));
        this.observer.observe(this.$refs.list);
        // Labels can change width after a Livewire render (e.g. a renamed workout).
        this.$wire?.$hook?.('morphed', () => this.$nextTick(() => this.measure('place')));
    },

    // wire:navigate tears the element down while the observer can still fire.
    destroy() {
        this.observer?.disconnect();
    },

    tabs() {
        return [...this.$refs.list.querySelectorAll('[role="radio"]')];
    },

    measure(how) {
        const list = this.$refs.list;
        const overlay = this.$refs.overlay;
        if (!list || !overlay) return;

        const tab = this.tabs().find((el) => el.dataset.value === String(this.value));
        if (!tab) return;

        const nextLeft = tab.offsetLeft;
        const nextRight = list.clientWidth - nextLeft - tab.offsetWidth;

        if (how === 'place' || reducedMotion()) {
            overlay.style.transition = 'none';
        } else if (how === 'key') {
            overlay.style.transition = `--seg-l ${KEYS}, --seg-r ${KEYS}`;
        } else {
            // Moving right, the right edge leads; moving left, the left does.
            const toRight = nextLeft > this.left;
            overlay.style.transition = `--seg-l ${toRight ? TRAIL : LEAD}, --seg-r ${toRight ? LEAD : TRAIL}`;
        }

        overlay.style.setProperty('--seg-t', `${tab.offsetTop}px`);
        overlay.style.setProperty('--seg-b', `${list.clientHeight - tab.offsetTop - tab.offsetHeight}px`);
        overlay.style.setProperty('--seg-l', `${nextLeft}px`);
        overlay.style.setProperty('--seg-r', `${nextRight}px`);

        this.left = nextLeft;
        this.ready = true;
        this.mode = 'place';
    },

    select(next, fromKeyboard = false) {
        this.mode = fromKeyboard ? 'key' : 'click';
        // data-value is always a string; keep numeric ids numeric for typed Livewire properties.
        this.value = /^\d+$/.test(next) ? Number(next) : next;
    },

    onKeydown(event) {
        const tabs = this.tabs();
        const index = tabs.findIndex((el) => el.dataset.value === String(this.value));
        const target = { ArrowRight: index + 1, ArrowDown: index + 1, ArrowLeft: index - 1, ArrowUp: index - 1, Home: 0, End: tabs.length - 1 }[event.key];
        if (target === undefined) return;

        event.preventDefault();
        const tab = tabs[(target + tabs.length) % tabs.length];
        this.select(tab.dataset.value, true);
        tab.focus();
    },
});
