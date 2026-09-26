import type { EditorDocument } from './document';
import type { Point } from './viewport';

/** Файлы, положенные на холст, и точка вставки в координатах сцены. */
export interface CanvasDropPayload {
    readonly files: readonly File[];
    readonly point: Point;
}

/**
 * События редактора. Плагин подписывается на них через контекст и получает
 * способ отписаться, поэтому снятый плагин слушателей за собой не оставляет.
 */
export interface EditorEventMap {
    /** Документ изменился: команда, отмена, повтор или замена документа. */
    'document:changed': EditorDocument;
    /** Изменилось выделение сцены. */
    'selection:changed': readonly string[];
    /** На холст положили файлы: точка вставки берётся из-под указателя. */
    'canvas:drop': CanvasDropPayload;
    /** Редактор уничтожается: последнее событие в его жизни. */
    'editor:destroyed': undefined;
}

/** Слушатель события редактора. */
export type EditorEventHandler<K extends keyof EditorEventMap> = (
    payload: EditorEventMap[K],
) => void;

/**
 * Шина событий редактора. Своя у каждого редактора: два редактора на одной
 * странице не слышат события друг друга.
 */
export class EditorEventBus {
    private readonly handlers = new Map<keyof EditorEventMap, Set<EditorEventHandler<never>>>();

    /**
     * Подписаться на событие. Возвращает способ отписаться.
     */
    public on<K extends keyof EditorEventMap>(
        event: K,
        handler: EditorEventHandler<K>,
    ): () => void {
        const handlers = this.handlers.get(event) ?? new Set<EditorEventHandler<never>>();

        handlers.add(handler as EditorEventHandler<never>);
        this.handlers.set(event, handlers);

        return () => {
            handlers.delete(handler as EditorEventHandler<never>);
        };
    }

    /**
     * Разослать событие. Отказ одного слушателя не мешает остальным: плагины
     * друг о друге не знают и падать вместе не должны.
     */
    public emit<K extends keyof EditorEventMap>(event: K, payload: EditorEventMap[K]): void {
        for (const handler of this.handlers.get(event) ?? []) {
            (handler as EditorEventHandler<K>)(payload);
        }
    }

    /** Снять всех слушателей. */
    public clear(): void {
        this.handlers.clear();
    }
}
