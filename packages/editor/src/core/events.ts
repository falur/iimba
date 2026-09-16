import type { EditorDocument, SceneObjectId } from './document.ts';

/** Способ снять сделанное: отписаться, снять вклад плагина, освободить ресурс. */
export type Disposer = () => void;

/** События редактора и то, что приходит с каждым из них. */
export type EditorEventMap = {
    'document:changed': { readonly document: EditorDocument };
    'selection:changed': { readonly selected: readonly SceneObjectId[] };
    'editor:destroyed': { readonly document: EditorDocument };
    /** Двойной щелчок или двойное касание по объекту: правка его на месте. */
    'object:activated': { readonly id: SceneObjectId };
    /** Сообщение пользователю от плагина: отказ, предупреждение, итог операции. */
    'editor:notice': { readonly message: string };
};

export type EditorEventName = keyof EditorEventMap;

export type EventBus = {
    /** Подписывает слушателя и возвращает способ отписаться. */
    on<TName extends EditorEventName>(
        name: TName,
        listener: (payload: EditorEventMap[TName]) => void,
    ): Disposer;
    emit<TName extends EditorEventName>(name: TName, payload: EditorEventMap[TName]): void;
    /** Снимает всех слушателей: вызывается при уничтожении редактора. */
    clear(): void;
};

export function createEventBus(): EventBus {
    const listeners = new Map<EditorEventName, Set<(payload: never) => void>>();

    return {
        on<TName extends EditorEventName>(
            name: TName,
            listener: (payload: EditorEventMap[TName]) => void,
        ): Disposer {
            const existing = listeners.get(name) ?? new Set();

            existing.add(listener as (payload: never) => void);
            listeners.set(name, existing);

            return () => {
                existing.delete(listener as (payload: never) => void);
            };
        },
        emit<TName extends EditorEventName>(name: TName, payload: EditorEventMap[TName]): void {
            const existing = listeners.get(name);

            if (existing === undefined) {
                return;
            }

            for (const listener of [...existing]) {
                (listener as (value: EditorEventMap[TName]) => void)(payload);
            }
        },
        clear(): void {
            listeners.clear();
        },
    };
}
