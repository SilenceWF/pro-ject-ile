import Sortable from 'sortablejs';
import { send, toast } from './http';

/** The page tree of a space: drag a page to reorder it or to put it under another page. */
export default ({ moveUrl, editable, messages }) => ({
    init() {
        if (!editable) return;
        this.$root.querySelectorAll('[data-pages]').forEach((list) => this.bind(list));
    },
    bind(list) {
        Sortable.create(list, {
            group: 'wiki-pages',
            handle: '[data-handle]',
            draggable: '[data-page]',
            animation: 150,
            fallbackOnBody: true,
            swapThreshold: 0.6,
            ghostClass: 'opacity-40',
            onEnd: async (e) => {
                if (e.from === e.to && e.oldIndex === e.newIndex) return;
                const item = e.item;
                const parent = e.to.dataset.parent || null;
                const next = item.nextElementSibling?.dataset.page || null;
                try {
                    await send(moveUrl.replace('__SLUG__', item.dataset.slug), 'POST', { parent_id: parent ? +parent : null, before: next ? +next : null });
                    toast(messages.moved);
                } catch (err) {
                    toast(err.message || messages.error);
                    window.location.reload();
                }
            },
        });
    },
});
