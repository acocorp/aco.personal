// A date typed as dd/mm/aaaa whatever language the browser speaks: a native date
// input formats by the browser's language (11/28/2026 in an English Chrome), never
// by the page's. The value stays ISO (2026-11-28) for Livewire; a hidden native
// input only lends its calendar to the button.

const pad = (number) => String(number).padStart(2, '0');

// 28/11/2026 → 2026-11-28. Null while incomplete or impossible (31/02).
const toIso = (text) => {
    const digits = text.replace(/\D/g, '');
    if (digits.length !== 8) return null;

    const [day, month, year] = [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4)].map(Number);
    const date = new Date(year, month - 1, day);
    const real = year >= 1000 && date.getFullYear() === year && date.getMonth() === month - 1 && date.getDate() === day;

    return real ? `${year}-${pad(month)}-${pad(day)}` : null;
};

// 2026-11-28 → 28/11/2026.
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

    // A value set from outside (Livewire, the calendar) into the field.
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

    // Leaving a half-typed or impossible date brings back the last good one.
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
