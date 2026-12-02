import Gantt from 'frappe-gantt';
import { send, toast } from './http';

const ymd = (d) => {
    const z = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${z(d.getMonth() + 1)}-${z(d.getDate())}`;
};

/** Timeline of a project's tasks. Dragging or resizing a bar saves the new dates. */
export default ({ tasks, updateUrl, editable, lang }) => ({
    chart: null,
    mode: 'Week',
    init() {
        if (!tasks.length || !this.$refs.host) return;
        try {
            this.mode = localStorage.getItem('gantt-mode') || 'Week';
        } catch (e) {
            /* ignore */
        }
        this.chart = new Gantt(this.$refs.host, tasks, {
            view_mode: this.mode,
            language: lang === 'el' ? 'el' : 'en',
            readonly: !editable,
            readonly_progress: true,
            bar_height: 26,
            padding: 16,
            container_height: Math.min(640, 90 + tasks.length * 42),
            today_button: false,
            popup_on: 'hover',
            infinite_padding: false,
            move_dependencies: false,
            popup: ({ task, set_title, set_subtitle, set_details }) => {
                set_title(task.name);
                set_subtitle('');
                set_details(`${task.start} → ${task.end}`);
            },
            on_click: (task) => {
                window.location.href = task.url;
            },
            on_date_change: async (task, start, end) => {
                // frappe-gantt treats "end" as exclusive at midnight; store the inclusive due date.
                const due = new Date(end.getTime() - 1000);
                try {
                    await send(updateUrl.replace('__ID__', task.task_id), 'PATCH', { start_date: ymd(start), due_date: ymd(due) });
                    toast(window.__i18n?.saved ?? 'Saved');
                } catch (e) {
                    toast(e.message);
                }
            },
        });
    },
    setMode(mode) {
        this.mode = mode;
        try {
            localStorage.setItem('gantt-mode', mode);
        } catch (e) {
            /* ignore */
        }
        this.chart?.change_view_mode(mode);
    },
    today() {
        this.chart?.scroll_current();
    },
});
