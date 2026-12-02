import Sortable from 'sortablejs';
import { send, toast } from './http';

/** Kanban board: drag cards between columns; the server keeps the order. */
export default ({ moveUrl, editable }) => ({
    column(el) {
        if (!editable) return;
        Sortable.create(el, {
            group: 'board',
            animation: 150,
            ghostClass: 'opacity-40',
            delay: 120,
            delayOnTouchOnly: true,
            onEnd: async (evt) => {
                const card = evt.item;
                const to = evt.to;
                if (evt.from === to && evt.oldIndex === evt.newIndex) return;
                const prev = card.previousElementSibling?.dataset.id;
                const next = card.nextElementSibling?.dataset.id;
                this.recount(evt.from);
                this.recount(to);
                try {
                    await send(moveUrl.replace('__ID__', card.dataset.id), 'POST', {
                        status_id: Number(to.dataset.status),
                        before: prev ? Number(prev) : null,
                        after: next ? Number(next) : null,
                    });
                    toast(window.__i18n?.saved ?? 'Saved');
                } catch (e) {
                    toast(e.message);
                    setTimeout(() => window.location.reload(), 900);
                }
            },
        });
        // A click right after a drag should not open the card.
        el.addEventListener('click', (e) => {
            if (el.dataset.dragging === '1') e.preventDefault();
        });
    },
    recount(list) {
        const counter = list.closest('section')?.querySelector('[data-count]');
        if (counter) counter.textContent = list.querySelectorAll('[data-id]').length;
    },
});
