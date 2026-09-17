import type { EditorDocument } from './document';
import { DEFAULT_HISTORY_DEPTH, DocumentHistory } from './history';

/** Изменение документа: получает текущий документ и возвращает новый. */
export type DocumentChange = (document: EditorDocument) => EditorDocument;

/** Слушатель изменений документа. */
export type DocumentListener = (document: EditorDocument) => void;

/**
 * Ядро редактора: документ, история и транзакции над ними. О DOM, Konva и Vue
 * ядро не знает — без этого его логика не проверялась бы тестами без браузера.
 *
 * Любое изменение проходит транзакцией, и снимок в историю кладёт именно
 * закрытие транзакции. Поэтому перетаскивание объекта, которое меняет документ
 * десятки раз от нажатия до отпускания, оставляет в истории один снимок.
 */
export class EditorCore {
    private document: EditorDocument;

    private readonly history: DocumentHistory;

    private readonly listeners = new Set<DocumentListener>();

    /** Документ на момент открытия транзакции; `null` — транзакция не открыта. */
    private transactionStart: EditorDocument | null = null;

    public constructor(document: EditorDocument, historyDepth: number = DEFAULT_HISTORY_DEPTH) {
        this.document = document;
        this.history = new DocumentHistory(document, historyDepth);
    }

    public getDocument(): EditorDocument {
        return this.document;
    }

    public get canUndo(): boolean {
        return this.history.canUndo;
    }

    public get canRedo(): boolean {
        return this.history.canRedo;
    }

    /** Открыта ли транзакция прямо сейчас. */
    public get isTransactionOpen(): boolean {
        return this.transactionStart !== null;
    }

    /**
     * Заменить документ целиком. История начинается заново: отменять замену
     * документа некуда.
     */
    public setDocument(document: EditorDocument): void {
        this.transactionStart = null;
        this.document = document;
        this.history.reset(document);
        this.notify();
    }

    /**
     * Применить изменение. Вне транзакции оно само по себе — законченное
     * действие и сразу попадает в историю; внутри транзакции снимок отложен
     * до её закрытия.
     */
    public apply(change: DocumentChange): void {
        const next = change(this.document);

        if (next === this.document) {
            return;
        }

        this.document = next;

        if (this.transactionStart === null) {
            this.history.push(next);
        }

        this.notify();
    }

    /**
     * Открыть транзакцию. Повторное открытие уже открытой ничего не меняет:
     * вложенных транзакций у документа нет.
     */
    public begin(): void {
        this.transactionStart ??= this.document;
    }

    /**
     * Закрыть транзакцию одним снимком. Транзакция, ничего не изменившая,
     * снимка не оставляет.
     */
    public commit(): void {
        const start = this.transactionStart;

        if (start === null) {
            return;
        }

        this.transactionStart = null;

        if (start !== this.document) {
            this.history.push(this.document);
        }

        // Документ мог и не измениться, но отменять теперь есть что: слушатели
        // держат в том числе доступность отмены и повтора.
        this.notify();
    }

    /**
     * Отменить открытую транзакцию, вернув документ к состоянию до её начала.
     * В историю она не попадает: незавершённого действия не было.
     */
    public cancel(): void {
        const start = this.transactionStart;

        if (start === null) {
            return;
        }

        this.transactionStart = null;

        if (start !== this.document) {
            this.document = start;
            this.notify();
        }
    }

    /**
     * Выполнить действие одной транзакцией: сколько бы изменений оно
     * ни применило, в истории останется один снимок. Ошибка внутри действия
     * откатывает транзакцию.
     */
    public transaction(action: () => void): void {
        this.begin();

        try {
            action();
        } catch (error) {
            this.cancel();

            throw error;
        }

        this.commit();
    }

    /**
     * Шаг назад. Возвращает `false`, если отменять нечего.
     */
    public undo(): boolean {
        const snapshot = this.history.undo();

        if (snapshot === null) {
            return false;
        }

        this.transactionStart = null;
        this.document = snapshot;
        this.notify();

        return true;
    }

    /**
     * Шаг вперёд. Возвращает `false`, если повторять нечего.
     */
    public redo(): boolean {
        const snapshot = this.history.redo();

        if (snapshot === null) {
            return false;
        }

        this.transactionStart = null;
        this.document = snapshot;
        this.notify();

        return true;
    }

    /**
     * Подписаться на изменения документа. Возвращает способ отписаться.
     */
    public subscribe(listener: DocumentListener): () => void {
        this.listeners.add(listener);

        return () => {
            this.listeners.delete(listener);
        };
    }

    private notify(): void {
        for (const listener of this.listeners) {
            listener(this.document);
        }
    }
}
