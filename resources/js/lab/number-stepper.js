// Ported from xevrion/ui-lab (number-stepper), MIT © 2026 Yash Bavadiya.
//
// Holding a button waits before repeating, then repeats faster and faster, so
// a long hold covers big ranges without overshooting small ones. Hitting a
// limit nudges the value toward the wall instead of silently doing nothing.

const HOLD_DELAY = 400;
const FIRST_REPEAT = 150;
const ACCELERATION = 0.85;
const FASTEST = 40;

const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

export default ({ min = 0, max = 99, step = 1 } = {}) => ({
    value: min,
    draft: null,
    direction: 1,
    timer: null,

    get editing() {
        return this.draft !== null;
    },

    clamp(target) {
        return Math.min(Math.max(target, min), max);
    },

    bump(direction) {
        if (reducedMotion()) return;
        // A 3px nudge toward the wall it hit: felt more than seen.
        this.$refs.value.animate(
            { translate: ['0', `${direction * 3}px`, '0'] },
            { duration: 200, easing: 'cubic-bezier(0.23, 1, 0.32, 1)' },
        );
    },

    setTo(target, direction) {
        const next = this.clamp(target);
        if (next !== target) this.bump(direction);
        if (next === this.value) return false;
        this.direction = next > this.value ? 1 : -1;
        this.value = next;
        this.roll();
        return true;
    },

    stepBy(delta) {
        return this.setTo(Number(this.value) + delta, delta > 0 ? 1 : -1);
    },

    // Increasing rolls up: the new number rises from below. Decreasing mirrors it.
    roll() {
        if (reducedMotion() || !this.$refs.display) return;
        this.$refs.display.animate(
            [
                { transform: `translateY(${this.direction * 60}%)`, opacity: 0 },
                { transform: 'translateY(0)', opacity: 1 },
            ],
            { duration: 180, easing: 'cubic-bezier(0.23, 1, 0.32, 1)' },
        );
    },

    hold(delta) {
        this.stop();
        if (!this.stepBy(delta)) return;
        let interval = FIRST_REPEAT;
        const repeat = () => {
            if (!this.stepBy(delta)) return;
            interval = Math.max(FASTEST, interval * ACCELERATION);
            this.timer = setTimeout(repeat, interval);
        };
        this.timer = setTimeout(repeat, HOLD_DELAY);
    },

    stop() {
        clearTimeout(this.timer);
    },

    commitDraft() {
        if (this.draft === null) return;
        const parsed = Number.parseInt(this.draft, 10);
        this.draft = null;
        if (!Number.isNaN(parsed)) this.setTo(parsed, parsed > this.value ? 1 : -1);
    },

    onKeydown(event) {
        const deltas = { ArrowUp: step, ArrowDown: -step, PageUp: step * 10, PageDown: -step * 10 };

        if (event.key in deltas) {
            event.preventDefault();
            this.draft = null;
            this.stepBy(deltas[event.key]);
        } else if (event.key === 'Home' || event.key === 'End') {
            event.preventDefault();
            this.draft = null;
            this.setTo(event.key === 'Home' ? min : max, event.key === 'Home' ? -1 : 1);
        } else if (event.key === 'Enter') {
            this.commitDraft();
        } else if (event.key === 'Escape') {
            this.draft = null;
        }
    },
});
