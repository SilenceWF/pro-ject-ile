/**
 * The stage flow of a process as a diagram: boxes (HTML) and arrows (SVG), no library.
 *
 * Read-only on a request (with each stage's state) or editable in the builder: drag a box to
 * move it, drag from its ● handle onto another box (or End / Rejection) to add an arrow, click an
 * arrow to select it. The builder owns the data; this component only reads `source()` and calls
 * back `onChange()` / `onSelect()`.
 */

const W = 172;
const H = 68;
const GAP_X = 52;
const GAP_Y = 24;
const PAD = 24;
export const TERMINALS = ['end', 'close'];

const svgEl = (name, attrs = {}) => {
    const el = document.createElementNS('http://www.w3.org/2000/svg', name);
    for (const [k, v] of Object.entries(attrs)) el.setAttribute(k, v);
    return el;
};

const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

/** Default next of a stage: its `next`, or the following stage, or the end. */
export function defaultNext(stages, i) {
    const s = stages[i];
    if (s.next && s.next.length) return s.next;
    return [stages[i + 1]?.key ?? 'end'];
}

/** Every arrow: { from, to, kind: 'next' | 'implicit' | 'route', decision } */
export function edgesOf(stages) {
    const out = [];
    stages.forEach((s, i) => {
        const explicit = !!(s.next && s.next.length);
        for (const to of defaultNext(stages, i)) out.push({ from: s.key, to, kind: explicit ? 'next' : 'implicit' });
        for (const [decision, to] of Object.entries(s.routes || {})) if (to) out.push({ from: s.key, to, kind: 'route', decision });
    });
    return out;
}

/** Columns by distance from the first stage (breadth first); terminals in the last column. */
export function autoLayout(stages) {
    const layout = {};
    if (!stages.length) return layout;
    const edges = edgesOf(stages);
    const depth = { [stages[0].key]: 0 };
    const queue = [stages[0].key];
    while (queue.length) {
        const k = queue.shift();
        for (const e of edges.filter((x) => x.from === k && !TERMINALS.includes(x.to))) {
            if (depth[e.to] === undefined) {
                depth[e.to] = depth[k] + 1;
                queue.push(e.to);
            }
        }
    }
    let max = 0;
    stages.forEach((s, i) => {
        if (depth[s.key] === undefined) depth[s.key] = i; // unreachable: keep list order
        max = Math.max(max, depth[s.key]);
    });
    const rows = {};
    for (const s of stages) {
        const col = depth[s.key];
        rows[col] = (rows[col] ?? -1) + 1;
        layout[s.key] = [PAD + col * (W + GAP_X), PAD + rows[col] * (H + GAP_Y)];
    }
    layout.end = [PAD + (max + 1) * (W + GAP_X), PAD];
    layout.close = [PAD + (max + 1) * (W + GAP_X), PAD + H + GAP_Y];
    return layout;
}

export default ({ editable = false, source, states = {}, labels = {}, onChange = () => {}, onSelect = () => {} }) => ({
    zoom: 1,
    selected: null, // { type: 'stage', key } | { type: 'edge', index }
    _drag: null,

    init() {
        this.src = typeof source === 'function' ? source.bind(this) : () => source;
        this.render();
        if (editable) this.$watch(() => JSON.stringify(this.src()), () => this.render());
        window.addEventListener('pointermove', (e) => this.move(e));
        window.addEventListener('pointerup', (e) => this.drop(e));
    },

    positions() {
        const { stages, layout } = this.src();
        const auto = autoLayout(stages);
        const pos = {};
        for (const k of [...stages.map((s) => s.key), ...TERMINALS]) pos[k] = (layout && layout[k]) || auto[k];
        return pos;
    },

    relayout() {
        const { stages } = this.src();
        onChange({ layout: autoLayout(stages) });
    },

    setZoom(z) {
        this.zoom = Math.min(1.5, Math.max(0.5, Math.round(z * 10) / 10));
        this.$refs.canvas.style.zoom = this.zoom;
    },

    render() {
        const { stages, decisions = [] } = this.src();
        const canvas = this.$refs.canvas;
        if (!canvas) return;
        const pos = this.positions();
        const edges = edgesOf(stages);
        const used = new Set(edges.map((e) => e.to));
        const nodes = [...stages.map((s) => ({ ...s, terminal: false })), ...TERMINALS.filter((t) => used.has(t) || editable).map((t) => ({ key: t, terminal: true }))];
        const maxX = Math.max(...nodes.map((n) => pos[n.key][0])) + W + PAD;
        const maxY = Math.max(...nodes.map((n) => pos[n.key][1])) + H + PAD * 2;
        canvas.style.width = `${maxX}px`;
        canvas.style.height = `${maxY}px`;
        canvas.innerHTML = '';

        // Arrows
        const svg = svgEl('svg', { width: maxX, height: maxY, class: 'absolute inset-0 overflow-visible' });
        const defs = svgEl('defs');
        for (const [id, cls] of [['fa', 'fill-muted'], ['fa-sel', 'fill-brand'], ['fa-done', 'fill-ok']]) {
            const m = svgEl('marker', { id: `${id}-${this.$id('flow')}`, viewBox: '0 0 10 10', refX: 9, refY: 5, markerWidth: 7, markerHeight: 7, orient: 'auto-start-reverse' });
            m.appendChild(svgEl('path', { d: 'M0,0 L10,5 L0,10 z', class: cls }));
            defs.appendChild(m);
        }
        svg.appendChild(defs);
        edges.forEach((e, i) => {
            const a = pos[e.from];
            const b = pos[e.to];
            if (!a || !b) return;
            const x1 = a[0] + W;
            const y1 = a[1] + H / 2;
            const x2 = b[0];
            const y2 = b[1] + H / 2;
            let d;
            let mid;
            if (x2 > x1 + 10) {
                const c = Math.max(40, (x2 - x1) / 2);
                d = `M${x1},${y1} C${x1 + c},${y1} ${x2 - c},${y2} ${x2},${y2}`;
                mid = [(x1 + x2) / 2, (y1 + y2) / 2];
            } else {
                // Backwards (a loop): go below both boxes.
                const low = Math.max(a[1], b[1]) + H + 22;
                d = `M${x1},${y1} C${x1 + 50},${y1} ${x1 + 50},${low} ${x1},${low} L${x2},${low} C${x2 - 50},${low} ${x2 - 50},${y2} ${x2},${y2}`;
                mid = [(x1 + x2) / 2, low];
            }
            const target = stages.find((s) => s.key === e.to);
            const sel = this.selected?.type === 'edge' && this.selected.index === i;
            const done = states[e.from]?.state === 'done' && states[e.to] && states[e.to].state !== 'skipped';
            const path = svgEl('path', {
                d,
                fill: 'none',
                class: `${sel ? 'stroke-brand' : done ? 'stroke-ok' : 'stroke-muted'} ${e.kind === 'implicit' ? 'opacity-60' : ''}`,
                'stroke-width': sel ? 3 : 2,
                'stroke-dasharray': target?.when ? '6 5' : '',
                'marker-end': `url(#${sel ? 'fa-sel' : done ? 'fa-done' : 'fa'}-${this.$id('flow')})`,
            });
            svg.appendChild(path);
            if (editable) {
                const hit = svgEl('path', { d, fill: 'none', stroke: 'transparent', 'stroke-width': 14, class: 'cursor-pointer' });
                hit.addEventListener('click', (ev) => {
                    ev.stopPropagation();
                    this.select({ type: 'edge', index: i, edge: e });
                });
                svg.appendChild(hit);
            }
            if (e.kind === 'route') {
                const label = decisions.find((x) => x.key === e.decision);
                const text = (label && (label.label?.[document.documentElement.lang] || label.label?.el || label.label?.en)) || e.decision;
                const g = svgEl('g');
                const t = svgEl('text', { x: mid[0], y: mid[1] - 6, 'text-anchor': 'middle', class: 'fill-ink text-[11px] font-bold' });
                t.textContent = text;
                g.appendChild(t);
                svg.appendChild(g);
            }
        });
        canvas.appendChild(svg);

        // Boxes
        for (const n of nodes) {
            const [x, y] = pos[n.key];
            const el = document.createElement('div');
            const st = states[n.key]?.state;
            const sel = this.selected?.type === 'stage' && this.selected.key === n.key;
            el.dataset.key = n.key;
            el.style.cssText = `left:${x}px;top:${y}px;width:${W}px;height:${H}px`;
            if (n.terminal) {
                el.className = `absolute flex items-center justify-center rounded-full border-2 text-sm font-extrabold select-none ${
                    n.key === 'end' ? 'border-ok/60 bg-ok/10 text-ok' : 'border-bad/50 bg-bad/10 text-bad'
                } ${sel ? 'ring-4 ring-brand/30' : ''}`;
                el.innerHTML = esc(labels[n.key] || n.key);
            } else {
                const index = stages.findIndex((s) => s.key === n.key) + 1;
                const badges = [
                    n.when ? `<span title="${esc(labels.when)}">⤳</span>` : '',
                    n.join ? `<span title="${esc(labels.join)}">⫴</span>` : '',
                    n.requires?.decision ? `<span title="${esc(labels.gateDecision)}">◆</span>` : '',
                    n.requires?.tasks_done?.length ? `<span title="${esc(labels.gateTasks)}">🔒</span>` : '',
                ].join('');
                const stateCls = {
                    done: 'border-ok/60 bg-ok/10',
                    open: 'border-brand ring-4 ring-brand/25 bg-surface',
                    skipped: 'border-dashed border-line bg-soft opacity-60',
                }[st] || 'border-line bg-surface';
                el.className = `absolute rounded-2xl border-2 p-2.5 shadow-sm select-none ${stateCls} ${sel ? '!border-brand ring-4 ring-brand/30' : ''} ${
                    n._issue ? '!border-bad' : ''
                } ${editable ? 'cursor-grab active:cursor-grabbing' : ''}`;
                const name = n.name?.[document.documentElement.lang] || n.name?.el || n.name?.en || n.key;
                const sub = st ? `${labels.states?.[st] ?? ''}${states[n.key]?.date && st !== 'skipped' ? ` · ${esc(states[n.key].date)}` : ''}` : n.ref?.el || n.ref?.en || '';
                el.innerHTML = `<div class="flex items-center gap-1.5 text-[11px] font-extrabold text-muted"><span class="tabular-nums">${index}</span><span class="ms-auto flex gap-1 text-ink">${badges}</span></div>
                    <div class="mt-0.5 line-clamp-2 text-[13px] leading-tight font-bold text-ink">${esc(name)}</div>
                    <div class="truncate text-[11px] text-muted">${esc(sub)}</div>`;
            }
            if (editable) {
                el.addEventListener('pointerdown', (e) => this.grab(e, n.key, 'move'));
                el.addEventListener('click', (e) => {
                    e.stopPropagation();
                    if (!this._moved) this.select({ type: n.terminal ? 'terminal' : 'stage', key: n.key });
                });
                if (!n.terminal) {
                    const handle = document.createElement('span');
                    handle.className = 'absolute -right-2.5 top-1/2 size-5 -translate-y-1/2 cursor-crosshair rounded-full border-2 border-surface bg-brand shadow';
                    handle.title = labels.connect || '';
                    handle.addEventListener('pointerdown', (e) => {
                        e.stopPropagation();
                        this.grab(e, n.key, 'connect');
                    });
                    el.appendChild(handle);
                }
            }
            canvas.appendChild(el);
        }
        if (editable) canvas.onclick = () => this.select(null);
    },

    select(sel) {
        this.selected = sel;
        onSelect(sel);
        this.render();
    },

    point(e) {
        const r = this.$refs.canvas.getBoundingClientRect();
        return [(e.clientX - r.left) / this.zoom, (e.clientY - r.top) / this.zoom];
    },

    grab(e, key, mode) {
        if (!editable || e.button !== 0) return;
        e.preventDefault();
        document.body.style.userSelect = 'none'; // no text selection while dragging
        const [px, py] = this.point(e);
        const [x, y] = this.positions()[key];
        this._drag = { key, mode, dx: px - x, dy: py - y, startX: e.clientX, startY: e.clientY };
        this._moved = false;
        if (mode === 'connect') {
            const line = svgEl('line', { x1: x + W, y1: y + H / 2, x2: x + W, y2: y + H / 2, class: 'stroke-brand', 'stroke-width': 2, 'stroke-dasharray': '4 4' });
            this.$refs.canvas.querySelector('svg').appendChild(line);
            this._drag.line = line;
        }
    },

    move(e) {
        const d = this._drag;
        if (!d) return;
        if (Math.abs(e.clientX - d.startX) + Math.abs(e.clientY - d.startY) > 4) this._moved = true;
        const [px, py] = this.point(e);
        if (d.mode === 'move') {
            const el = this.$refs.canvas.querySelector(`[data-key="${CSS.escape(d.key)}"]`);
            d.x = Math.max(0, Math.round(px - d.dx));
            d.y = Math.max(0, Math.round(py - d.dy));
            if (el) {
                el.style.left = `${d.x}px`;
                el.style.top = `${d.y}px`;
            }
        } else if (d.line) {
            d.line.setAttribute('x2', px);
            d.line.setAttribute('y2', py);
        }
    },

    drop(e) {
        const d = this._drag;
        this._drag = null;
        if (!d) return;
        document.body.style.userSelect = '';
        if (d.mode === 'move' && this._moved && d.x !== undefined) {
            const layout = { ...this.positions(), [d.key]: [d.x, d.y] };
            onChange({ layout });
        } else if (d.mode === 'connect') {
            d.line?.remove();
            const target = document.elementsFromPoint(e.clientX, e.clientY).find((el) => el.dataset?.key && el.dataset.key !== d.key);
            if (target) {
                this.selected = { type: 'stage', key: d.key };
                onChange({ connect: [d.key, target.dataset.key] });
            }
        }
        setTimeout(() => (this._moved = false), 0);
    },
});
