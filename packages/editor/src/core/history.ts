import type { EditorDocument } from './document.ts';

/**
 * История — стек снимков документа ограниченной глубины. Отмена и повтор двигают
 * указатель по стеку, новая запись обрезает всё, что лежало после указателя,
 * а переполнение вытесняет самый старый снимок.
 */
export type History = {
    /** Кладёт снимок поверх текущего положения указателя. */
    push(snapshot: EditorDocument): void;
    /** Возвращает предыдущий снимок или `null`, если отменять нечего. */
    undo(): EditorDocument | null;
    /** Возвращает следующий снимок или `null`, если повторять нечего. */
    redo(): EditorDocument | null;
    canUndo(): boolean;
    canRedo(): boolean;
    /** Начинает историю заново с переданного снимка. */
    reset(snapshot: EditorDocument): void;
    /** Число снимков в стеке. */
    size(): number;
};

/** Глубина истории по умолчанию: столько шагов редактор помнит. */
export const defaultHistoryLimit = 50;

export function createHistory(initial: EditorDocument, limit = defaultHistoryLimit): History {
    const maximum = Math.max(Math.trunc(limit), 1);
    let entries: EditorDocument[] = [initial];
    let index = 0;

    return {
        push(snapshot: EditorDocument): void {
            entries = entries.slice(0, index + 1);
            entries.push(snapshot);

            if (entries.length > maximum) {
                entries = entries.slice(entries.length - maximum);
            }

            index = entries.length - 1;
        },
        undo(): EditorDocument | null {
            if (index === 0) {
                return null;
            }

            index -= 1;

            return entries[index] ?? null;
        },
        redo(): EditorDocument | null {
            if (index >= entries.length - 1) {
                return null;
            }

            index += 1;

            return entries[index] ?? null;
        },
        canUndo(): boolean {
            return index > 0;
        },
        canRedo(): boolean {
            return index < entries.length - 1;
        },
        reset(snapshot: EditorDocument): void {
            entries = [snapshot];
            index = 0;
        },
        size(): number {
            return entries.length;
        },
    };
}
