import { send, toast } from './http';

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

/**
 * The wiki editor (Tiptap). The editor object lives outside Alpine's reactive state; Alpine
 * only keeps a counter that changes on every transaction, so the toolbar can show what is active.
 */
export default ({ title, body, base, saveUrl, method, uploadUrl, titlesUrl, parentId, pageId, draftKey, messages }) => {
    let editor = null;
    let initial = '';

    return {
        title,
        summary: '',
        tick: 0,
        saving: false,
        conflict: null,
        draft: null,
        picker: { open: false, q: '', results: [] },

        async init() {
            const { createEditor } = await import('./wiki-editor-core');
            editor = createEditor(this.$refs.editor, body, {
                placeholder: messages.placeholder,
                label: messages.content,
                checkbox: messages.checkbox,
                onTransaction: () => this.tick++,
                onUpdate: () => this.keepDraft(),
            });
            initial = JSON.stringify(editor.getJSON());
            this.tick++;
            try {
                const saved = JSON.parse(localStorage.getItem(draftKey) || 'null');
                if (saved && saved.base === base && (JSON.stringify(saved.body) !== initial || saved.title !== title)) this.draft = saved;
            } catch (e) {
                /* private mode */
            }
            this.$watch('title', () => this.keepDraft());
            window.addEventListener('beforeunload', (e) => {
                if (!this.saving && this.dirty()) e.preventDefault();
            });
        },
        destroy() {
            editor?.destroy();
        },

        // ── Toolbar ─────────────────────────────────────────────────────────
        is(name, attrs = {}) {
            this.tick;
            return editor?.isActive(name, attrs) ?? false;
        },
        can(cmd) {
            this.tick;
            return editor?.can()[cmd]?.() ?? false;
        },
        run(cmd, ...args) {
            editor.chain().focus()[cmd](...args).run();
        },
        get inTable() {
            this.tick;
            return editor?.isActive('table') ?? false;
        },
        link() {
            const prev = editor.getAttributes('link').href || '';
            const url = window.prompt(messages.linkPrompt, prev);
            if (url === null) return;
            if (url.trim() === '') return editor.chain().focus().extendMarkRange('link').unsetLink().run();
            editor.chain().focus().extendMarkRange('link').setLink({ href: url.trim() }).run();
        },
        async pick() {
            const res = await fetch(`${titlesUrl}?q=${encodeURIComponent(this.picker.q)}`, { headers: { Accept: 'application/json' } });
            this.picker.results = res.ok ? await res.json() : [];
        },
        insertPage(p) {
            if (!this.picker.open) return; // a second Enter on the closed dialog's button
            this.picker.open = false;
            document.activeElement?.blur();
            editor.view.focus();
            const { empty } = editor.state.selection;
            if (empty) {
                editor.chain().focus().insertContent([{ type: 'text', text: p.title, marks: [{ type: 'link', attrs: { href: p.url } }] }, { type: 'text', text: ' ' }]).unsetMark('link').run();
            } else {
                editor.chain().focus().setLink({ href: p.url }).run();
            }
            // The dialog's button had the focus: give it back to the text.
            this.$nextTick(() => editor.commands.focus());
        },
        async upload(event) {
            const file = event.target.files[0];
            event.target.value = '';
            if (!file) return;
            const data = new FormData();
            data.append('file', file);
            if (pageId) data.append('page_id', pageId);
            toast(messages.uploading);
            const res = await fetch(uploadUrl, { method: 'POST', body: data, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
            if (!res.ok) {
                let message = messages.uploadFailed;
                try {
                    message = (await res.json()).message || message;
                } catch (e) {
                    /* not JSON */
                }
                return toast(message);
            }
            const f = await res.json();
            if (f.image) editor.chain().focus().setImage({ src: f.src, alt: f.name }).run();
            else editor.chain().focus().insertContent({ type: 'text', text: f.name, marks: [{ type: 'link', attrs: { href: f.src } }] }).run();
        },

        // ── Draft and saving ────────────────────────────────────────────────
        dirty() {
            return editor && (this.title !== title || JSON.stringify(editor.getJSON()) !== initial);
        },
        keepDraft() {
            try {
                localStorage.setItem(draftKey, JSON.stringify({ base, title: this.title, body: editor.getJSON(), at: Date.now() }));
            } catch (e) {
                /* private mode */
            }
        },
        useDraft() {
            this.title = this.draft.title;
            editor.commands.setContent(this.draft.body);
            this.draft = null;
        },
        dropDraft() {
            this.draft = null;
            try {
                localStorage.removeItem(draftKey);
            } catch (e) {
                /* ignore */
            }
        },
        async save() {
            if (!this.title.trim()) return toast(messages.titleRequired);
            this.saving = true;
            this.conflict = null;
            try {
                const res = await send(saveUrl, method, { title: this.title, body: editor.getJSON(), summary: this.summary, base, parent_id: parentId });
                this.dropDraft();
                window.location.href = res.url;
            } catch (e) {
                this.saving = false;
                if (e.status === 409) this.conflict = e.message;
                else toast(e.message || messages.saveFailed);
            }
        },
    };
};
