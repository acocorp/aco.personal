const alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';

let held = null;

const generate = () => {
    const chars = Array.from(crypto.getRandomValues(new Uint32Array(12)), (pick) => alphabet[pick % alphabet.length]);

    return [0, 4, 8].map((start) => chars.slice(start, start + 4).join('')).join('-');
};

const store = async () => {
    const credential = held;
    held = null;

    if (credential === null || !('PasswordCredential' in window)) return;

    try {
        await navigator.credentials.store(new window.PasswordCredential(credential));
    } catch {}
};

const field = () => ({
    value: '',
    suggested: '',

    init() {
        this.$el.closest('form')?.addEventListener('submit', () => this.hold());
    },

    suggest() {
        this.suggested = generate();
        this.value = this.suggested;
    },

    hold() {
        const id = this.$refs.username.value;
        held = id !== '' && this.value !== '' ? { id, password: this.value } : null;
    },
});

export default function registerNewPassword() {
    document.addEventListener('alpine:init', () => window.Alpine.data('acoNewPassword', field));
    window.addEventListener('password-saved', store);
}
