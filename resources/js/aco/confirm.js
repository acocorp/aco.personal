const ask = (options) =>
    new Promise((resolve) => window.dispatchEvent(new CustomEvent('aco-confirm', { detail: { ...options, resolve } })));

const dialog = () => ({
    title: '',
    body: '',
    label: '',
    danger: true,
    resolve: null,

    init() {
        this.dialog = this.$el;
    },

    open({ title, body = '', label = '', danger = true, resolve }) {
        this.resolve?.(false);
        Object.assign(this, { title, body, label: label || this.dialog.dataset.label, danger, resolve });
        this.dialog.showModal();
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
