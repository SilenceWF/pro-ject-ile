import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { TableKit } from '@tiptap/extension-table';
import Image from '@tiptap/extension-image';
import { TaskItem, TaskList } from '@tiptap/extension-list';
import { Placeholder } from '@tiptap/extensions';

/** Tiptap with the nodes the server accepts (see App\Wiki\Document). Loaded only on the edit page. */
export function createEditor(element, content, { placeholder, label, checkbox, onTransaction, onUpdate }) {
    return new Editor({
        element,
        extensions: [
            StarterKit.configure({
                heading: { levels: [2, 3, 4] },
                link: { openOnClick: false, autolink: true, defaultProtocol: 'https', protocols: ['http', 'https', 'mailto'] },
            }),
            TableKit.configure({ table: { resizable: false } }),
            Image.configure({ inline: false }),
            TaskList,
            TaskItem.configure({ nested: true, a11y: { checkboxLabel: (node) => `${checkbox}: ${node.textContent}` } }),
            Placeholder.configure({ placeholder }),
        ],
        content,
        editorProps: { attributes: { class: 'wiki-prose', 'aria-label': label } },
        onTransaction,
        onUpdate,
    });
}
