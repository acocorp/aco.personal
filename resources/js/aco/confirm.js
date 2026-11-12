// aço.personal's confirmation dialog, in place of the browser's confirm().
//
// A Livewire action asks first with wire:aco-confirm, the way wire:confirm does:
//
//   <flux:button wire:click="delete(3)" wire:aco-confirm="Delete Maria?" data-confirm-body="…" />
//
// data-confirm-body adds a second line and data-confirm-label names the button;
// the .safe modifier is for a confirmation that destroys nothing (neutral button).
// Alpine code asks with $acoConfirm({ title, body, label, danger }), a promise of a boolean.
//
// The dialog is components/aco/confirm-dialog, rendered once by the app layout.

const ask = (options) =>
    new Promise((resolve) => window.dispatchEvent(new CustomEvent('aco-confirm', { detail: { ...options, resolve } })));

const dialog = () => ({
    title: '',
    body: '',
    label: '',
    danger: true,
    resolve: null,

    // In methods, $el is the element that called them (a button); keep the dialog itself.
    init() {
        this.dialog = this.$el;
    },

    open({ title, body = '', label = '', danger = true, resolve }) {
        this.resolve?.(false);
        Object.assign(this, { title, body, label: label || this.dialog.dataset.label, danger, resolve });
        this.dialog.showModal();
        // The way out is the default, so Enter never destroys anything by accident.
        this.$nextTick(() => this.$refs.cancel.focus());
    },

    settle(confirmed) {
        const resolve = this.resolve;
        this.resolve = null;
        if (this.dialog.open) this.dialog.close();
        resolve?.(confirmed);
    },
});

export default function registerConfirm() {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('acoConfirmDialog', dialog);
        window.Alpine.magic('acoConfirm', () => ask);
    });

    // Livewire calls el.__livewire_confirm(run) before any wire: action on the element.
    document.addEventListener('livewire:init', () => {
        window.Livewire.directive('aco-confirm', ({ el, directive }) => {
            el.__livewire_confirm = (run) => {
                ask({
                    title: directive.expression,
                    body: el.dataset.confirmBody,
                    label: el.dataset.confirmLabel,
                    danger: !directive.modifiers.includes('safe'),
                }).then((confirmed) => confirmed && run());
            };
        });
    });
}
