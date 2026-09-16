import type { EditorDocument } from './document.ts';
import type { Disposer } from './events.ts';
import { createHistory, defaultHistoryLimit } from './history.ts';

/**
 * Хранилище документа. Единственный способ изменить документ — транзакция:
 * она применяет команды и кладёт получившийся снимок в историю одним шагом.
 */
export type EditorStore = {
    getDocument(): EditorDocument;
    /**
     * Применяет изменение одной транзакцией. Возврат того же документа
     * ни истории, ни подписчиков не трогает.
     */
    transact(change: (document: EditorDocument) => EditorDocument): EditorDocument;
    /** Ставит другой документ и начинает историю заново: так открывается черновик. */
    replaceDocument(document: EditorDocument): void;
    undo(): boolean;
    redo(): boolean;
    canUndo(): boolean;
    canRedo(): boolean;
    subscribe(listener: (document: EditorDocument) => void): Disposer;
};

export type EditorStoreOptions = {
    /** Сколько шагов помнит история. */
    readonly historyLimit?: number;
};

export function createEditorStore(
    initial: EditorDocument,
    options: EditorStoreOptions = {},
): EditorStore {
    const history = createHistory(initial, options.historyLimit ?? defaultHistoryLimit);
    const listeners = new Set<(document: EditorDocument) => void>();
    let current = initial;

    function publish(): void {
        for (const listener of [...listeners]) {
            listener(current);
        }
    }

    return {
        getDocument(): EditorDocument {
            return current;
        },
        transact(change: (document: EditorDocument) => EditorDocument): EditorDocument {
            const next = change(current);

            if (next === current) {
                return current;
            }

            current = next;
            history.push(next);
            publish();

            return current;
        },
        replaceDocument(document: EditorDocument): void {
            current = document;
            history.reset(document);
            publish();
        },
        undo(): boolean {
            const previous = history.undo();

            if (previous === null) {
                return false;
            }

            current = previous;
            publish();

            return true;
        },
        redo(): boolean {
            const next = history.redo();

            if (next === null) {
                return false;
            }

            current = next;
            publish();

            return true;
        },
        canUndo(): boolean {
            return history.canUndo();
        },
        canRedo(): boolean {
            return history.canRedo();
        },
        subscribe(listener: (document: EditorDocument) => void): Disposer {
            listeners.add(listener);

            return () => {
                listeners.delete(listener);
            };
        },
    };
}
