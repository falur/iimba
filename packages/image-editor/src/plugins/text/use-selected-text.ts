import { computed } from 'vue';
import { useEditorSession } from '../../composables/use-editor-session';
import { findObject } from '../../core/document';
import { updateObject } from '../../core/commands';
import {
    parseTextData,
    TEXT_OBJECT_TYPE,
    type TextEffects,
    type TextObjectData,
} from './text-data';

export function useSelectedText() {
    const session = useEditorSession();
    const selected = computed(() => {
        const id = session.stores.selection.singleSelectedId;
        const object = id === null ? null : findObject(session.stores.document.document, id);
        return object?.type === TEXT_OBJECT_TYPE ? object : null;
    });
    const data = computed(() =>
        selected.value === null ? null : parseTextData(selected.value.data),
    );

    function change(changes: Partial<TextObjectData>): void {
        const object = selected.value;
        if (object === null || data.value === null) {
            return;
        }
        const next = parseTextData({ ...data.value, ...changes });
        if (next === null) {
            return;
        }
        session.stores.document.apply((document) =>
            updateObject(document, object.id, { data: next }),
        );
    }

    function changeEffects(changes: Partial<TextEffects>): void {
        if (data.value !== null) {
            change({ effects: { ...data.value.effects, ...changes } });
        }
    }

    return { session, selected, data, change, changeEffects };
}
