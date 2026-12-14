export default ({ key = null, event = null } = {}) => ({
    total: 0,
    ends: null,
    left: 0,
    ticker: null,

    init() {
        const saved = key ? JSON.parse(localStorage.getItem(key) ?? 'null') : null;

        if (saved && saved.ends > Date.now()) {
            this.total = saved.total;
            this.ends = saved.ends;
            this.run();
        }
    },

    destroy() {
        clearInterval(this.ticker);
    },

    get running() {
        return this.ends !== null;
    },

    get percent() {
        return this.total ? Math.min(100, (this.left / this.total) * 100) : 0;
    },

    get clock() {
        const seconds = Math.ceil(this.left / 1000);

        return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
    },

    start(seconds) {
        if (!seconds) return;
        this.total = seconds * 1000;
        this.ends = Date.now() + this.total;
        this.run();
    },

    add(seconds) {
        if (!this.running) return;
        this.ends = Math.max(Date.now() + 1000, this.ends + seconds * 1000);
        this.total = Math.max(this.total, this.ends - Date.now());
        this.run();
    },

    reset() {
        if (!this.total) return;
        this.ends = Date.now() + this.total;
        this.run();
    },

    stop() {
        clearInterval(this.ticker);
        this.ends = null;
        this.left = 0;
        this.save();
    },

    run() {
        clearInterval(this.ticker);
        this.save();
        this.update();
        this.ticker = setInterval(() => this.update(), 250);
    },

    update() {
        this.left = Math.max(0, this.ends - Date.now());
        if (this.left > 0) return;
        this.stop();
        navigator.vibrate?.([200, 100, 200]);
        if (event) this.$dispatch(event);
    },

    save() {
        if (!key) return;
        this.ends ? localStorage.setItem(key, JSON.stringify({ total: this.total, ends: this.ends })) : localStorage.removeItem(key);
    },
});
