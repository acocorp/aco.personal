const source = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';

let script;

const load = () => {
    script ??= new Promise((resolve, reject) => {
        const tag = document.createElement('script');
        tag.src = source;
        tag.async = true;
        tag.onload = resolve;
        tag.onerror = reject;
        document.head.append(tag);
    });

    return script;
};

export default (sitekey) => ({
    token: '',
    solved: false,
    widget: null,

    async init() {
        this.$watch('token', (token) => {
            if (token === '' && this.solved) this.refresh();
        });

        await load();

        this.widget = window.turnstile.render(this.$refs.box, {
            sitekey,
            size: 'flexible',
            language: document.documentElement.lang.toLowerCase(),
            theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
            callback: (token) => {
                this.solved = true;
                this.token = token;
            },
            'expired-callback': () => this.clear(),
            'error-callback': () => this.clear(),
        });
    },

    clear() {
        this.solved = false;
        this.token = '';
    },

    refresh() {
        this.solved = false;
        window.turnstile.reset(this.widget);
    },

    destroy() {
        if (this.widget !== null) window.turnstile.remove(this.widget);
    },
});
