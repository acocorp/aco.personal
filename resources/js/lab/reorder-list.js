// Ported from xevrion/ui-lab (reorder-list), MIT © 2026 Yash Bavadiya.
//
// Pointer dragging is Livewire's wire:sort. This adds what the ui-lab list does
// beyond dragging: focus a handle, Space (or Enter) picks the row up, arrows /
// Home / End move it, Space drops it and Escape puts it back. Without a row
// held, the arrows move between handles. Every step is announced.

export default ({ handler, messages }) => ({
    grabbed: null,
    before: null,
    announcement: '',
    // A server round trip re-renders the rows and briefly blurs the handle;
    // that blur must not drop the row.
    moving: false,

    rows() {
        return [...this.$refs.list.querySelectorAll(':scope > [data-reorder-id]')];
    },

    indexOf(id) {
        return this.rows().findIndex((row) => row.dataset.reorderId === id);
    },

    nameOf(id) {
        return this.rows().find((row) => row.dataset.reorderId === id)?.dataset.reorderLabel ?? '';
    },

    say(template, id, index = this.indexOf(id)) {
        this.announcement = template
            .replace(':name', this.nameOf(id))
            .replace(':position', index + 1)
            .replace(':total', this.rows().length);
    },

    focusHandle(id) {
        this.$nextTick(() => {
            this.rows().find((row) => row.dataset.reorderId === id)
                ?.querySelector('[wire\\:sort\\:handle]')
                ?.focus({ preventScroll: true });
        });
    },

    pickUp(id) {
        this.grabbed = id;
        this.before = this.indexOf(id);
        this.say(messages.picked, id);
    },

    drop() {
        if (this.grabbed === null) return;
        this.say(messages.dropped, this.grabbed);
        this.grabbed = null;
    },

    async cancel() {
        if (this.grabbed === null) return;
        const id = this.grabbed;
        await this.moveTo(id, this.before, false);
        this.grabbed = null;
        this.say(messages.cancelled, id, this.before);
    },

    async moveTo(id, to, announce = true) {
        const from = this.indexOf(id);
        const target = Math.max(0, Math.min(to, this.rows().length - 1));
        if (target === from) return;

        this.moving = true;
        try {
            await this.$wire.call(handler, Number(id), target);
        } finally {
            this.focusHandle(id);
            this.$nextTick(() => (this.moving = false));
        }
        if (announce) this.say(messages.moved, id, target);
    },

    onHandleKeydown(event) {
        const id = event.currentTarget.closest('[data-reorder-id]').dataset.reorderId;
        const index = this.indexOf(id);
        const held = this.grabbed === id;
        const focusRow = (offset) => this.focusHandle(this.rows()[index + offset]?.dataset.reorderId);

        const keys = {
            ' ': () => (held ? this.drop() : this.pickUp(id)),
            Enter: () => (held ? this.drop() : this.pickUp(id)),
            Escape: held ? () => this.cancel() : undefined,
            ArrowUp: () => (held ? this.moveTo(id, index - 1) : focusRow(-1)),
            ArrowDown: () => (held ? this.moveTo(id, index + 1) : focusRow(1)),
            Home: held ? () => this.moveTo(id, 0) : undefined,
            End: held ? () => this.moveTo(id, this.rows().length - 1) : undefined,
        };

        const run = keys[event.key];
        if (!run) return;
        event.preventDefault();
        run();
    },

    // Tabbing or clicking away sets the row down where it is. Checked a frame
    // later, because a reorder can blur the handle before focus is restored.
    onHandleBlur(event) {
        const id = event.currentTarget.closest('[data-reorder-id]')?.dataset.reorderId;
        requestAnimationFrame(() => {
            if (this.moving || this.grabbed !== id) return;
            if (document.activeElement?.closest('[data-reorder-id]')?.dataset.reorderId === id) return;
            this.drop();
        });
    },
});
