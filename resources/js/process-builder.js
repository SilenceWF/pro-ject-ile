import Sortable from 'sortablejs';
import { send, toast } from './http';
import { defaultNext, TERMINALS } from './flow-diagram';

/**
 * Admin → Processes → builder. Edits the draft definition in the browser, saves it a moment after
 * every change and shows what the server's check (App\Processes\Schema) still finds wrong.
 */

const GREEK = {
    α: 'a', ά: 'a', β: 'v', γ: 'g', δ: 'd', ε: 'e', έ: 'e', ζ: 'z', η: 'i', ή: 'i', θ: 'th', ι: 'i', ί: 'i', ϊ: 'i', ΐ: 'i',
    κ: 'k', λ: 'l', μ: 'm', ν: 'n', ξ: 'x', ο: 'o', ό: 'o', π: 'p', ρ: 'r', σ: 's', ς: 's', τ: 't', υ: 'y', ύ: 'y', ϋ: 'y',
    ΰ: 'y', φ: 'f', χ: 'ch', ψ: 'ps', ω: 'o', ώ: 'o',
};

/** "Ημερομηνία παράδοσης" → "imerominia_paradosis" */
export function slug(text, max = 40) {
    const s = String(text ?? '')
        .toLowerCase()
        .replace(/ου|ού/g, 'ou')
        .replace(/([αε])[υύ](?=[αάεέηήιίοόυύωώβγδζλμνρ])/g, (m, v) => `${GREEK[v]}v`)
        .replace(/([αε])[υύ]/g, (m, v) => `${GREEK[v]}f`)
        .split('')
        .map((c) => GREEK[c] ?? c)
        .join('')
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^_+|_+$/g, '');
    return s.slice(0, max).replace(/_+$/, '');
}

let seq = 0;
const uid = () => `u${Date.now().toString(36)}${(seq++).toString(36)}`;

const tx = (v) => {
    if (v && typeof v === 'object' && !Array.isArray(v)) return { el: v.el ?? '', en: v.en ?? '', ...v };
    return { el: v == null ? '' : String(v), en: '' };
};

const clean = (o) => JSON.parse(JSON.stringify(o, (k, v) => (k.startsWith('_') && k !== '_id' ? undefined : v)));

export default ({ draft, rev, issues, published, departments, urls, messages, openRequests }) => ({
    d: null,
    rev,
    issues,
    published,
    departments,
    openRequests,
    tab: 'form',
    sel: null, // { step, field } or { stage } or null
    stepSel: 0,
    status: 'saved', // saved | dirty | saving | error | conflict
    savedAt: '',
    timer: null,
    showIssues: false,
    showMatrix: false,
    preview: { open: false, html: '', loading: false },
    publishing: false,

    init() {
        this.d = this.shape(draft);
        this.$watch('d', () => this.changed(), { deep: true });
        window.addEventListener('beforeunload', (e) => {
            if (['dirty', 'saving'].includes(this.status)) e.preventDefault();
        });
    },

    /** Fill in every property the editor binds to, so inputs never see undefined. */
    shape(raw) {
        const d = JSON.parse(JSON.stringify(raw || {}));
        d.name = tx(d.name);
        d.description = tx(d.description);
        d.numbering ??= 'REQ-{YYYY}-{###}';
        d.color ??= '#F08A24';
        d.due_days ??= 7;
        d.attachments ??= true;
        d.departments = (d.departments || []).map((x) => (typeof x === 'string' ? { key: x } : x)).map((x) => ({
            key: x.key,
            default: !!x.default,
            tasks: (x.tasks || []).map((t) => ({ _id: uid(), ...tx(t) })),
        }));
        d.steps = (d.steps || []).map((s) => ({
            _id: uid(),
            name: tx(s.name),
            fields: (s.fields || []).map((f) => this.shapeField(f)),
        }));
        d.stages = (d.stages || []).map((s) => {
            const out = { _id: uid(), key: s.key ?? '', name: tx(s.name), ref: tx(s.ref), owners: [...(s.owners || [])] };
            if (s.when) out.when = { field: s.when.field ?? '', in: s.when.in ?? null, not: s.when.not ?? null };
            if (s.next && s.next.length) out.next = [...s.next];
            if (s.join) out.join = true;
            if (s.requires) out.requires = { decision: !!s.requires.decision, tasks_done: [...(s.requires.tasks_done || [])] };
            if (s.routes && Object.keys(s.routes).length) out.routes = { ...s.routes };
            return out;
        });
        d.layout = d.layout && typeof d.layout === 'object' && !Array.isArray(d.layout) ? d.layout : null;
        d.decisions = (d.decisions || ['accepted', 'accepted_with_changes', 'rejected']).map((x) =>
            typeof x === 'string' ? { _id: uid(), key: x, label: tx(messages.decisions[x] ?? x), rejects: x === 'rejected' } : { _id: uid(), key: x.key, label: tx(x.label), rejects: !!x.rejects },
        );
        d.record = { title: tx(d.record?.title), signatures: (d.record?.signatures || []).map((s) => ({ _id: uid(), ...tx(s) })) };
        delete d.coordinators;
        return d;
    },

    shapeField(f) {
        const options = (f.options || []).map((o) =>
            o && typeof o === 'object' && 'value' in o ? { _id: uid(), value: String(o.value), label: tx(o.label ?? o.value) } : { _id: uid(), value: String(typeof o === 'object' ? o.el ?? '' : o), label: tx(o) },
        );
        return {
            _id: uid(),
            key: f.key ?? '',
            type: f.type ?? 'text',
            label: tx(f.label),
            hint: tx(f.hint),
            required: !!f.required,
            half: !!f.half,
            options,
            when: f.when ? { field: f.when.field ?? '', in: f.when.in ?? null, not: f.when.not ?? null } : null,
            departments: f.departments ?? 'all',
        };
    },

    // ── Saving ──────────────────────────────────────────────────────────────
    changed() {
        if (this.status === 'conflict') return;
        this.status = 'dirty';
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.save(), 1200);
    },

    async save() {
        if (this.status === 'conflict') return false;
        clearTimeout(this.timer);
        this.status = 'saving';
        try {
            const res = await send(urls.draft, 'PUT', { definition: clean(this.d), rev: this.rev });
            this.rev = res.rev;
            this.issues = res.issues;
            this.savedAt = res.saved_at;
            this.status = 'saved';
            return true;
        } catch (e) {
            if (e.status === 409) {
                this.status = 'conflict';
            } else {
                this.status = 'error';
            }
            toast(e.message);
            return false;
        }
    },

    get statusText() {
        return {
            saved: this.savedAt ? messages.savedAt.replace(':time', this.savedAt) : messages.draft,
            dirty: messages.unsaved,
            saving: messages.saving,
            error: messages.saveError,
            conflict: messages.conflict,
        }[this.status];
    },

    // ── Problems ────────────────────────────────────────────────────────────
    issuesAt(prefix) {
        return this.issues.filter((i) => i.path === prefix || i.path.startsWith(`${prefix}.`));
    },
    goTo(issue) {
        const p = issue.path.split('.');
        this.showIssues = false;
        if (p[0] === 'steps') {
            this.tab = 'form';
            this.stepSel = +p[1] || 0;
            this.sel = p[2] === 'fields' ? { step: +p[1], field: +p[3] } : null;
        } else if (p[0] === 'stages') {
            this.tab = 'stages';
            this.sel = p[1] !== undefined ? { stage: +p[1] } : null;
        } else if (p[0] === 'departments') {
            this.tab = 'departments';
        } else if (p[0] === 'decisions') {
            this.tab = 'decisions';
        } else {
            this.tab = 'general';
        }
    },

    // ── General ─────────────────────────────────────────────────────────────
    get numberExample() {
        const y = String(new Date().getFullYear());
        return (this.d.numbering || '').replace('{YYYY}', y).replace('{YY}', y.slice(-2)).replace(/\{(#+)\}/, (m, h) => '1'.padStart(h.length, '0'));
    },
    get allFields() {
        return this.d.steps.flatMap((s, si) => s.fields.map((f, fi) => ({ f, si, fi })));
    },

    // ── Steps and fields ────────────────────────────────────────────────────
    addStep() {
        this.d.steps.push({ _id: uid(), name: { el: messages.newStep.replace(':n', this.d.steps.length + 1), en: '' }, fields: [] });
        this.stepSel = this.d.steps.length - 1;
    },
    removeStep(i) {
        if (this.d.steps[i].fields.length && !window.confirm(messages.confirmStep)) return;
        this.d.steps.splice(i, 1);
        this.sel = null;
        this.stepSel = Math.max(0, Math.min(this.stepSel, this.d.steps.length - 1));
    },
    moveStep(i, by) {
        const j = i + by;
        if (j < 0 || j >= this.d.steps.length) return;
        const [s] = this.d.steps.splice(i, 1);
        this.d.steps.splice(j, 0, s);
        this.stepSel = j;
        this.sel = null;
    },
    addField(type, step = this.stepSel) {
        if (!this.d.steps.length) this.addStep();
        step = Math.min(step, this.d.steps.length - 1);
        const label = messages.types[type];
        const f = this.shapeField({ type, label: { el: label, en: '' } });
        f._new = true;
        f.key = this.uniqueKey(slug(label) || 'field');
        if (['choice', 'multi'].includes(type)) {
            f.options = [1, 2].map((n) => ({ _id: uid(), _new: true, value: `option_${n}`, label: { el: `${messages.option} ${n}`, en: '' } }));
        }
        this.d.steps[step].fields.push(f);
        this.sel = { step, field: this.d.steps[step].fields.length - 1 };
    },
    uniqueKey(base, except = null) {
        const taken = this.allFields.map((x) => x.f).filter((f) => f !== except).map((f) => f.key);
        let key = /^[a-z]/.test(base) ? base : `f_${base}`;
        key = key.slice(0, 36);
        let n = 2;
        const root = key;
        while (taken.includes(key)) key = `${root}_${n++}`;
        return key;
    },
    get field() {
        return this.sel && this.sel.field !== undefined ? this.d.steps[this.sel.step]?.fields[this.sel.field] : null;
    },
    select(step, field) {
        this.sel = { step, field };
        this.stepSel = step;
    },
    labelChanged(f) {
        if (f._new && !f._keyTouched) f.key = this.uniqueKey(slug(f.label.el || f.label.en) || 'field', f);
    },
    duplicateField() {
        const f = JSON.parse(JSON.stringify(this.field));
        f._id = uid();
        f._new = true;
        f.key = this.uniqueKey(`${f.key}_2`);
        f.options.forEach((o) => (o._id = uid()));
        this.d.steps[this.sel.step].fields.splice(this.sel.field + 1, 0, f);
        this.sel = { step: this.sel.step, field: this.sel.field + 1 };
    },
    removeField() {
        const key = this.field.key;
        const used = this.allFields.filter((x) => x.f.when?.field === key);
        if (used.length && !window.confirm(messages.confirmFieldUsed.replace(':n', used.length))) return;
        used.forEach((x) => (x.f.when = null));
        this.d.steps[this.sel.step].fields.splice(this.sel.field, 1);
        this.sel = null;
    },
    setType(f, type) {
        f.type = type;
        if (['choice', 'multi'].includes(type) && !f.options.length) {
            f.options = [{ _id: uid(), _new: true, value: 'option_1', label: { el: `${messages.option} 1`, en: '' } }];
        }
        if (type === 'multi' || type === 'choice' || type === 'textarea') f.half = false;
    },
    addOption(f) {
        const n = f.options.length + 1;
        f.options.push({ _id: uid(), _new: true, value: `option_${n}`, label: { el: '', en: '' } });
        this.$nextTick(() => this.$root.querySelector('[data-option-input]:last-of-type')?.focus());
    },
    optionChanged(f, o) {
        if (!o._new) return;
        let v = slug(o.label.el || o.label.en, 40) || `option_${f.options.indexOf(o) + 1}`;
        const taken = f.options.filter((x) => x !== o).map((x) => x.value);
        let n = 2;
        const root = v;
        while (taken.includes(v)) v = `${root}_${n++}`;
        o.value = v;
    },
    moveOption(f, i, by) {
        const j = i + by;
        if (j < 0 || j >= f.options.length) return;
        const [o] = f.options.splice(i, 1);
        f.options.splice(j, 0, o);
    },
    /** Earlier choice fields a condition can depend on. */
    conditionSources() {
        const out = [];
        for (const x of this.allFields) {
            if (x.f === this.field) break;
            if (['choice', 'multi'].includes(x.f.type)) out.push(x.f);
        }
        return out;
    },
    fieldByKey(key) {
        return this.allFields.find((x) => x.f.key === key)?.f;
    },
    toggleCondition(f, on) {
        const src = this.conditionSources()[this.conditionSources().length - 1];
        f.when = on && src ? { field: src.key, in: [], not: null } : null;
    },
    whenOp(f) {
        return f.when?.not ? 'not' : 'in';
    },
    setWhenOp(f, op) {
        const values = f.when.in ?? f.when.not ?? [];
        f.when = { field: f.when.field, in: op === 'in' ? values : null, not: op === 'not' ? values : null };
    },
    whenValues(f) {
        return f.when?.in ?? f.when?.not ?? [];
    },
    toggleWhenValue(f, v) {
        const op = this.whenOp(f);
        const values = [...this.whenValues(f)];
        const i = values.indexOf(v);
        i === -1 ? values.push(v) : values.splice(i, 1);
        f.when = { field: f.when.field, in: op === 'in' ? values : null, not: op === 'not' ? values : null };
    },
    whenText(f) {
        if (!f.when) return '';
        const src = this.fieldByKey(f.when.field);
        const labels = this.whenValues(f).map((v) => this.tr(src?.options.find((o) => o.value === v)?.label) || v);
        return `${this.tr(src?.label) || f.when.field} ${this.whenOp(f) === 'not' ? '≠' : '='} ${labels.join(' / ') || '…'}`;
    },
    visMode(f) {
        return f.departments === 'all' ? 'all' : f.departments.length ? 'some' : 'coordinator';
    },
    setVisMode(f, mode) {
        f.departments = mode === 'all' ? 'all' : mode === 'coordinator' ? [] : this.d.departments.slice(0, 1).map((x) => x.key);
    },
    toggleVis(f, key) {
        const list = Array.isArray(f.departments) ? [...f.departments] : [];
        const i = list.indexOf(key);
        i === -1 ? list.push(key) : list.splice(i, 1);
        f.departments = list;
    },
    sees(f, deptKey) {
        return f.departments === 'all' || (Array.isArray(f.departments) && f.departments.includes(deptKey));
    },

    // ── Departments ─────────────────────────────────────────────────────────
    dept(key) {
        return this.departments.find((x) => x.key === key) ?? { key, label: key, color: '#64748B' };
    },
    inProcess(key) {
        return this.d.departments.some((x) => x.key === key);
    },
    toggleDept(key) {
        const i = this.d.departments.findIndex((x) => x.key === key);
        if (i === -1) {
            this.d.departments.push({ key, default: false, tasks: [] });
            return;
        }
        const used = this.allFields.filter((x) => Array.isArray(x.f.departments) && x.f.departments.includes(key));
        if (used.length && !window.confirm(messages.confirmDeptUsed.replace(':n', used.length))) return;
        used.forEach((x) => (x.f.departments = x.f.departments.filter((k) => k !== key)));
        this.d.departments.splice(i, 1);
    },
    addTask(dep) {
        dep.tasks.push({ _id: uid(), el: '', en: '' });
    },

    // ── Stages ──────────────────────────────────────────────────────────────
    addStage() {
        const n = this.d.stages.length + 1;
        this.d.stages.push({ _id: uid(), _new: true, key: this.stageKey(`stage_${n}`), name: { el: '', en: '' }, ref: { el: '', en: '' }, owners: [] });
        this.sel = { stage: this.d.stages.length - 1 };
    },
    stageKey(base, except = null) {
        const taken = this.d.stages.filter((s) => s !== except).map((s) => s.key);
        let k = base || 'stage';
        let n = 2;
        const root = k;
        while (taken.includes(k)) k = `${root}_${n++}`;
        return k;
    },
    get stage() {
        return this.sel && this.sel.stage !== undefined ? this.d.stages[this.sel.stage] : null;
    },
    stageNameChanged(s) {
        if (!s._new) return;
        const old = s.key;
        s.key = this.stageKey(slug(s.name.el || s.name.en, 40) || 'stage', s);
        if (old === s.key) return;
        for (const o of this.d.stages) {
            if (o.next) o.next = o.next.map((k) => (k === old ? s.key : k));
            if (o.routes) for (const [dk, t] of Object.entries(o.routes)) if (t === old) o.routes[dk] = s.key;
        }
        if (this.d.layout && this.d.layout[old]) {
            this.d.layout[s.key] = this.d.layout[old];
            delete this.d.layout[old];
        }
    },
    removeStage(i) {
        const key = this.d.stages[i].key;
        // Arrows into the removed stage now point where it pointed.
        const after = defaultNext(this.d.stages, i);
        for (const s of this.d.stages) {
            if (s.next) s.next = [...new Set(s.next.flatMap((k) => (k === key ? after : [k])))].filter((k) => k !== s.key);
            if (s.routes) for (const [dk, t] of Object.entries(s.routes)) if (t === key) delete s.routes[dk];
        }
        if (this.d.layout) delete this.d.layout[key];
        this.d.stages.splice(i, 1);
        this.sel = null;
    },

    // ── Flow (diagram) ──────────────────────────────────────────────────────
    flowSource() {
        const stages = this.d.stages.map((s, i) => ({ ...s, _issue: this.issuesAt('stages.' + i).length > 0 }));
        return { stages, layout: this.d.layout, decisions: this.d.decisions };
    },
    flowChange(change) {
        if (change.layout) this.d.layout = change.layout;
        if (change.connect) {
            const [from, to] = change.connect;
            const i = this.d.stages.findIndex((s) => s.key === from);
            if (i === -1 || from === to) return;
            const s = this.d.stages[i];
            const next = s.next && s.next.length ? [...s.next] : defaultNext(this.d.stages, i);
            if (!next.includes(to)) next.push(to);
            s.next = next;
            this.sel = { stage: i };
        }
    },
    flowSelect(sel) {
        if (!sel) this.sel = null;
        else if (sel.type === 'stage') this.sel = { stage: this.d.stages.findIndex((s) => s.key === sel.key) };
        else if (sel.type === 'edge') this.sel = { edge: sel.edge };
        else this.sel = null;
    },
    nextOf(i) {
        return defaultNext(this.d.stages, i);
    },
    targets(except) {
        return [...this.d.stages.filter((s) => s.key !== except).map((s) => ({ key: s.key, label: this.tr(s.name) || s.key })), ...TERMINALS.map((t) => ({ key: t, label: messages.terminals[t] }))];
    },
    toggleNext(i, key) {
        const s = this.d.stages[i];
        const next = s.next && s.next.length ? [...s.next] : [...this.nextOf(i)];
        const at = next.indexOf(key);
        if (at === -1) next.push(key);
        else if (next.length > 1) next.splice(at, 1);
        else return toast(messages.oneNext);
        s.next = next;
    },
    resetNext(i) {
        delete this.d.stages[i].next;
    },
    setRoute(s, decision, target) {
        s.routes = { ...(s.routes || {}) };
        if (target) s.routes[decision] = target;
        else delete s.routes[decision];
        if (!Object.keys(s.routes).length) delete s.routes;
    },
    removeEdge(e) {
        const i = this.d.stages.findIndex((s) => s.key === e.from);
        if (i === -1) return;
        const s = this.d.stages[i];
        if (e.kind === 'route') this.setRoute(s, e.decision, '');
        else {
            const next = (s.next && s.next.length ? [...s.next] : [...this.nextOf(i)]).filter((k) => k !== e.to);
            if (!next.length) return toast(messages.oneNext);
            s.next = next;
        }
        this.sel = null;
    },
    edgeToRoute(e, decision) {
        const s = this.d.stages.find((x) => x.key === e.from);
        if (!s || !decision) return;
        this.removeEdge(e);
        this.setRoute(s, decision, e.to);
        this.sel = { stage: this.d.stages.indexOf(s) };
    },
    toggleGate(s, kind, value = null) {
        s.requires = { decision: !!s.requires?.decision, tasks_done: [...(s.requires?.tasks_done || [])] };
        if (kind === 'decision') s.requires.decision = !s.requires.decision;
        else {
            const at = s.requires.tasks_done.indexOf(value);
            at === -1 ? s.requires.tasks_done.push(value) : s.requires.tasks_done.splice(at, 1);
        }
        if (!s.requires.decision && !s.requires.tasks_done.length) delete s.requires;
    },
    choiceFields() {
        return this.allFields.map((x) => x.f).filter((f) => ['choice', 'multi'].includes(f.type));
    },
    toggleStageWhen(s, on) {
        const src = this.choiceFields()[0];
        if (on && src) s.when = { field: src.key, in: [], not: null };
        else delete s.when;
    },
    toggleOwner(s, key) {
        const i = s.owners.indexOf(key);
        i === -1 ? s.owners.push(key) : s.owners.splice(i, 1);
    },

    // ── Decisions and record ────────────────────────────────────────────────
    addDecision() {
        this.d.decisions.push({ _id: uid(), _new: true, key: '', label: { el: '', en: '' }, rejects: false });
    },
    removeDecision(i) {
        const key = this.d.decisions[i].key;
        for (const s of this.d.stages) if (s.routes && s.routes[key]) this.setRoute(s, key, '');
        this.d.decisions.splice(i, 1);
    },
    decisionChanged(x) {
        if (!x._new) return;
        let k = slug(x.label.el || x.label.en, 40) || 'decision';
        const taken = this.d.decisions.filter((y) => y !== x).map((y) => y.key);
        let n = 2;
        const root = k;
        while (taken.includes(k)) k = `${root}_${n++}`;
        x.key = k;
    },
    addSignature() {
        this.d.record.signatures.push({ _id: uid(), el: '', en: '' });
    },

    // ── Lists: drag to reorder ──────────────────────────────────────────────
    /**
     * Sortable moves DOM nodes, but Alpine owns them: put the node back where it was and change
     * the array instead, so Alpine re-renders. `list(el)` returns the array an element shows.
     */
    sortable(el, list, group = null) {
        Sortable.create(el, {
            group: group ?? undefined,
            handle: '[data-handle]',
            draggable: '[data-sort]',
            animation: 150,
            ghostClass: 'opacity-40',
            onEnd: (e) => {
                const { from, to, item, oldDraggableIndex: oldIndex, newDraggableIndex: newIndex } = e;
                if (from === to && oldIndex === newIndex) return;
                to.removeChild(item);
                const ref = [...from.querySelectorAll(':scope > [data-sort]')][oldIndex] ?? null;
                from.insertBefore(item, ref);
                const source = list(from);
                const target = list(to);
                const [moved] = source.splice(oldIndex, 1);
                target.splice(newIndex, 0, moved);
                this.afterSort(moved);
            },
        });
    },
    afterSort(moved) {
        // Keep the selection on whatever was moved.
        for (const [si, s] of this.d.steps.entries()) {
            const fi = s.fields.indexOf(moved);
            if (fi !== -1) {
                this.sel = { step: si, field: fi };
                this.stepSel = si;
                return;
            }
        }
        const st = this.d.stages.indexOf(moved);
        if (st !== -1) this.sel = { stage: st };
    },

    // ── Preview ─────────────────────────────────────────────────────────────
    async openPreview() {
        this.preview = { open: true, html: '', loading: true };
        try {
            const res = await fetch(urls.preview, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'text/html', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                body: JSON.stringify({ definition: clean(this.d) }),
            });
            this.preview.html = res.ok ? await res.text() : `<p class="text-bad">HTTP ${res.status}</p>`;
        } catch (e) {
            this.preview.html = `<p class="text-bad">${messages.saveError}</p>`;
        }
        this.preview.loading = false;
    },

    // ── Publishing ──────────────────────────────────────────────────────────
    get changes() {
        if (!this.published) return null;
        const keys = (steps) => steps.flatMap((s) => s.fields.map((f) => f.key));
        const now = keys(this.d.steps);
        const before = keys(this.published.steps || []);
        const stagesNow = this.d.stages.map((s) => s.key);
        const stagesBefore = (this.published.stages || []).map((s) => s.key);
        return {
            fieldsAdded: now.filter((k) => !before.includes(k)).length,
            fieldsRemoved: before.filter((k) => !now.includes(k)).length,
            stagesAdded: stagesNow.filter((k) => !stagesBefore.includes(k)).length,
            stagesRemoved: stagesBefore.filter((k) => !stagesNow.includes(k)).length,
        };
    },
    async publish(form) {
        this.publishing = true;
        if (this.status !== 'saved' && !(await this.save())) {
            this.publishing = false;
            return;
        }
        if (this.issues.length) {
            this.publishing = false;
            this.showIssues = true;
            return;
        }
        this.status = 'saved';
        form.submit();
    },

    tr(v) {
        if (!v) return '';
        return (typeof v === 'string' ? v : v[messages.locale] || v.el || v.en || Object.values(v).find(Boolean)) || '';
    },
});
