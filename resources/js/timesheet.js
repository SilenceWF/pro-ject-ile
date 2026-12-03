import { send, toast } from './http';

const fmt = (m) => (m ? `${Math.floor(m / 60)}:${String(m % 60).padStart(2, '0')}` : '');

/** "My time": a week of tasks × days. Each cell sets that day's total for the task. */
export default ({ rows, candidates, days, url, messages }) => ({
    rows,
    candidates,
    days,
    pick: '',
    saving: {},
    fmt,
    value(row, date) {
        return fmt(row.cells[date] || 0);
    },
    dayTotal(date) {
        return this.rows.reduce((t, r) => t + (r.cells[date] || 0), 0);
    },
    rowTotal(row) {
        return Object.values(row.cells).reduce((t, m) => t + m, 0);
    },
    get weekTotal() {
        return this.rows.reduce((t, r) => t + this.rowTotal(r), 0);
    },
    get available() {
        return this.candidates.filter((c) => !this.rows.some((r) => r.task_id === c.task_id));
    },
    addRow() {
        const c = this.candidates.find((x) => String(x.task_id) === String(this.pick));
        if (c) this.rows.push({ ...c, cells: {} });
        this.pick = '';
        this.$nextTick(() => this.$root.querySelector('tbody tr:last-child input:not([disabled])')?.focus());
    },
    async save(row, date, input) {
        const text = input.value.trim();
        const before = row.cells[date] || 0;
        if (text === fmt(before)) return;
        const key = `${row.task_id}:${date}`;
        this.saving[key] = true;
        try {
            const res = await send(url, 'PUT', { task_id: row.task_id, date, duration: text });
            row.cells = { ...row.cells, [date]: res.minutes };
            input.value = res.text;
        } catch (e) {
            input.value = fmt(before);
            toast(e.message || messages.error);
        } finally {
            delete this.saving[key];
        }
    },
});
