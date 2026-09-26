import { defineStore } from 'pinia';
import { markRaw, ref, shallowRef } from 'vue';
import type { EditorDocument } from '../core/document';
import { createEmptyDocument } from '../core/document';
import type { DocumentChange } from '../core/editor-core';
import { EditorCore } from '../core/editor-core';

/**
 * Документ и история в реактивной оболочке. Собственной логики у стора нет:
 * он делает состояние ядра видимым интерфейсу и передаёт команды обратно.
 * Ядро остаётся чистым и проверяется тестами без браузера.
 */
export const useDocumentStore = defineStore('image-editor-document', () => {
    const core = markRaw(new EditorCore(createEmptyDocument()));

    const document = shallowRef<EditorDocument>(core.getDocument());
    const canUndo = ref(core.canUndo);
    const canRedo = ref(core.canRedo);

    core.subscribe((next) => {
        document.value = next;
        canUndo.value = core.canUndo;
        canRedo.value = core.canRedo;
    });

    return {
        core,
        document,
        canUndo,
        canRedo,
        setDocument: (next: EditorDocument) => core.setDocument(next),
        apply: (change: DocumentChange) => core.apply(change),
        transaction: (action: () => void) => core.transaction(action),
        begin: () => core.begin(),
        commit: () => core.commit(),
        cancel: () => core.cancel(),
        undo: () => core.undo(),
        redo: () => core.redo(),
    };
});

/** Стор документа этого редактора. */
export type DocumentStore = ReturnType<typeof useDocumentStore>;
