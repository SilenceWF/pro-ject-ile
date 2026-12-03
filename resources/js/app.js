import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import board from './board';
import flowDiagram from './flow-diagram';
import gantt from './gantt';
import requestForm from './request-form';
import processBuilder, { slug } from './process-builder';
import timer from './timer';
import timesheet from './timesheet';
import wikiEditor from './wiki-editor';
import wikiTree from './wiki-tree';

Alpine.plugin(collapse);

import { send, toast } from './http';

const t = (key, fallback) => window.__i18n?.[key] ?? fallback;

/** Change a task field from a list or board without leaving the page. */
window.patchTask = async (url, data, reload = false) => {
    try {
        await send(url, 'PATCH', data);
        toast(t('saved', 'Saved'));
        if (reload) setTimeout(() => window.location.reload(), 350);
    } catch (e) {
        toast(e.message || t('error', 'Not saved. Try again.'));
    }
};

Alpine.data('toast', () => ({
    open: false,
    text: '',
    timer: null,
    show(text) {
        this.text = text;
        this.open = true;
        clearTimeout(this.timer);
        this.timer = setTimeout(() => (this.open = false), 2600);
    },
}));

// Theme: system → light → dark. Saved in this browser and, when signed in, on the account.
Alpine.data('themeToggle', (url, signedIn) => ({
    pref: document.documentElement.dataset.themePref || 'system',
    labels: {},
    init() {
        this.labels = JSON.parse(this.$el.dataset.labels || '{}');
        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => this.apply());
    },
    apply() {
        const dark = this.pref === 'dark' || (this.pref === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        document.documentElement.dataset.themePref = this.pref;
        window.dispatchEvent(new CustomEvent('themechange'));
    },
    cycle() {
        const order = ['system', 'light', 'dark'];
        this.pref = order[(order.indexOf(this.pref) + 1) % order.length];
        try {
            localStorage.setItem('theme', this.pref);
        } catch (e) {
            /* private mode */
        }
        this.apply();
        if (signedIn) send(url, 'POST', { theme: this.pref }).catch(() => {});
    },
}));

Alpine.data('board', board);
Alpine.data('flowDiagram', flowDiagram);
Alpine.data('gantt', gantt);
Alpine.data('requestForm', requestForm);
Alpine.data('processBuilder', processBuilder);
Alpine.data('timer', timer);
Alpine.data('timesheet', timesheet);
Alpine.data('wikiEditor', wikiEditor);
Alpine.data('wikiTree', wikiTree);
window.processKeySlug = (text) => slug(text).replace(/_/g, '-');

window.Alpine = Alpine;
Alpine.start();
