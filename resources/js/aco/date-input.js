const pad = (number) => String(number).padStart(2, '0');

const toIso = (text) => {
    const digits = text.replace(/\D/g, '');
    if (digits.length !== 8) return null;

    const [day, month, year] = [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4)].map(Number);
    const date = new Date(year, month - 1, day);
    const real = year >= 1000 && date.getFullYear() === year && date.getMonth() === month - 1 && date.getDate() === day;

    return real ? `${year}-${pad(month)}-${pad(day)}` : null;
};

const toBrazilian = (iso) => {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso ?? '');
    return match ? `${match[3]}/${match[2]}/${match[1]}` : '';
};

export default () => ({
    value: '',

    init() {
        this.$watch('value', () => this.show());
        this.$nextTick(() => this.show());
    },

    show() {
        const field = this.$refs.text;
        if (toIso(field.value) !== (this.value || null)) field.value = toBrazilian(this.value);
    },

    typed() {
        const text = this.$refs.text.value;
        const iso = toIso(text);
        if (text === '') this.value = '';
        else if (iso !== null) this.value = iso;
    },

    settle() {
        const field = this.$refs.text;
        if (field.value !== '' && toIso(field.value) === null) field.value = toBrazilian(this.value);
    },

    openCalendar() {
        const native = this.$refs.native;
        native.value = this.value;
        try {
            native.showPicker();
        } catch {
            native.focus();
            native.click();
        }
    },

    picked() {
        this.value = this.$refs.native.value;
        this.$refs.text.value = toBrazilian(this.value);
    },
});
