/**
 * Multi-step request form: chips, conditional questions, required fields per step and a draft
 * kept in this browser. The server checks everything again on submit.
 */
export default ({ key, fields, steps, old, messages }) => ({
    step: 0,
    data: {},
    missing: [],
    draftKey: `request-draft:${key}`,
    init() {
        let draft = {};
        try {
            draft = JSON.parse(localStorage.getItem(this.draftKey) || '{}');
        } catch (e) {
            draft = {};
        }
        const start = old && Object.keys(old).length ? old : draft;
        for (const f of fields) {
            const v = start[f.key];
            this.data[f.key] = f.type === 'multi' ? (Array.isArray(v) ? v : []) : (v ?? '');
        }
        this.$watch('data', () => this.save(), { deep: true });
    },
    save() {
        try {
            localStorage.setItem(this.draftKey, JSON.stringify(this.data));
        } catch (e) {
            /* private mode */
        }
    },
    field(k) {
        return fields.find((f) => f.key === k);
    },
    applies(k) {
        const w = this.field(k)?.when;
        if (!w) return true;
        const raw = this.data[w.field];
        const values = (Array.isArray(raw) ? raw : raw === '' || raw == null ? [] : [raw]).map(String);
        if (w.in) return values.some((v) => w.in.includes(v));
        return values.length > 0 && !values.some((v) => (w.not || []).includes(v));
    },
    empty(k) {
        const v = this.data[k];
        return Array.isArray(v) ? v.length === 0 : String(v ?? '').trim() === '';
    },
    missingIn(i) {
        return fields.filter((f) => f.step === i && f.required && this.applies(f.key) && this.empty(f.key)).map((f) => f.key);
    },
    done(i) {
        return this.missingIn(i).length === 0;
    },
    go(i) {
        this.step = i;
        this.missing = [];
        window.scrollTo({ top: 0, behavior: 'smooth' });
    },
    next() {
        this.missing = this.missingIn(this.step);
        if (this.missing.length) return this.toast();
        this.go(this.step + 1);
    },
    submit(e) {
        for (let i = 0; i < steps; i++) {
            const m = this.missingIn(i);
            if (m.length) {
                e.preventDefault();
                this.step = i;
                this.missing = m;
                this.toast();
                return;
            }
        }
        try {
            localStorage.removeItem(this.draftKey);
        } catch (err) {
            /* ignore */
        }
    },
    clear() {
        if (!window.confirm(messages.confirmClear)) return;
        for (const f of fields) this.data[f.key] = f.type === 'multi' ? [] : '';
        this.go(0);
    },
    toast() {
        const labels = this.missing.map((k) => this.field(k).label).join(' · ');
        window.dispatchEvent(new CustomEvent('toast', { detail: `${messages.missing}: ${labels}` }));
    },
});
