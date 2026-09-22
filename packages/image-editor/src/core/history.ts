import type { EditorDocument } from './document';

/** Сколько снимков документа держит история по умолчанию. */
export const DEFAULT_HISTORY_DEPTH = 50;

/**
 * История документа: стек снимков ограниченной глубины и указатель на текущий.
 * Снимки выбраны вместо обратимых команд намеренно — снимок не требует
 * обратной операции у каждого будущего плагина, а размер сцены редактора
 * это позволяет.
 *
 * Отмена и повтор двигают указатель, новый снимок обрезает хвост: после отмены
 * и нового действия повторять уже нечего. Переполнение глубины выбрасывает
 * самый старый снимок.
 */
export class DocumentHistory {
    private snapshots: EditorDocument[];

    private pointer = 0;

    public constructor(
        initial: EditorDocument,
        private readonly depth: number = DEFAULT_HISTORY_DEPTH,
    ) {
        this.snapshots = [initial];
    }

    /** Текущий снимок. */
    public get current(): EditorDocument {
        const snapshot = this.snapshots[this.pointer];

        if (snapshot === undefined) {
            throw new Error('История документа пуста: текущего снимка нет.');
        }

        return snapshot;
    }

    /** Сколько снимков держит история сейчас. */
    public get size(): number {
        return this.snapshots.length;
    }

    public get canUndo(): boolean {
        return this.pointer > 0;
    }

    public get canRedo(): boolean {
        return this.pointer < this.snapshots.length - 1;
    }

    /**
     * Положить снимок завершённого действия. Хвост повтора обрезается,
     * а переполненная глубина выбрасывает самый старый снимок.
     */
    public push(snapshot: EditorDocument): void {
        this.snapshots = [...this.snapshots.slice(0, this.pointer + 1), snapshot];

        if (this.snapshots.length > this.depth) {
            this.snapshots = this.snapshots.slice(this.snapshots.length - this.depth);
        }

        this.pointer = this.snapshots.length - 1;
    }

    /**
     * Шаг назад. Возвращает `null`, если отменять нечего.
     */
    public undo(): EditorDocument | null {
        if (!this.canUndo) {
            return null;
        }

        this.pointer -= 1;

        return this.current;
    }

    /**
     * Шаг вперёд. Возвращает `null`, если повторять нечего.
     */
    public redo(): EditorDocument | null {
        if (!this.canRedo) {
            return null;
        }

        this.pointer += 1;

        return this.current;
    }

    /**
     * Начать историю заново с этого снимка: замена документа целиком отменяться
     * не должна — отменять было бы нечего.
     */
    public reset(snapshot: EditorDocument): void {
        this.snapshots = [snapshot];
        this.pointer = 0;
    }
}
