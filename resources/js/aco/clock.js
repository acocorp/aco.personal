export default (since) => ({
    now: Date.now(),
    ticker: null,

    init() {
        this.ticker = setInterval(() => (this.now = Date.now()), 1000);
    },

    destroy() {
        clearInterval(this.ticker);
    },

    get clock() {
        const seconds = Math.max(0, Math.floor((this.now - since) / 1000));
        const hours = Math.floor(seconds / 3600);
        const minutes = String(Math.floor((seconds % 3600) / 60)).padStart(2, '0');

        return `${hours ? `${hours}:` : ''}${minutes}:${String(seconds % 60).padStart(2, '0')}`;
    },
});
