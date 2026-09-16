import type { SceneObjectId } from './document.ts';
import type { Disposer } from './events.ts';
import type { EditorStore } from './store.ts';

/**
 * Модель выделения. Держит только идентификаторы: что с выделенным делать,
 * решают рендерер и плагины. Объект, исчезнувший из документа, из выделения уходит сам.
 */
export type SelectionModel = {
    getSelected(): readonly SceneObjectId[];
    isSelected(id: SceneObjectId): boolean;
    select(ids: readonly SceneObjectId[]): void;
    add(id: SceneObjectId): void;
    toggle(id: SceneObjectId): void;
    clear(): void;
    subscribe(listener: (selected: readonly SceneObjectId[]) => void): Disposer;
    /** Отписывается от документа: вызывается при уничтожении редактора. */
    destroy(): void;
};

export function createSelection(store: EditorStore): SelectionModel {
    const listeners = new Set<(selected: readonly SceneObjectId[]) => void>();
    let selected: readonly SceneObjectId[] = [];

    function apply(next: readonly SceneObjectId[]): void {
        if (next.length === selected.length && next.every((id, index) => id === selected[index])) {
            return;
        }

        selected = next;

        for (const listener of [...listeners]) {
            listener(selected);
        }
    }

    const unsubscribe = store.subscribe((document) => {
        const alive = new Set(document.objects.map((object) => object.id));

        apply(selected.filter((id) => alive.has(id)));
    });

    return {
        getSelected(): readonly SceneObjectId[] {
            return selected;
        },
        isSelected(id: SceneObjectId): boolean {
            return selected.includes(id);
        },
        select(ids: readonly SceneObjectId[]): void {
            apply([...new Set(ids)]);
        },
        add(id: SceneObjectId): void {
            if (selected.includes(id)) {
                return;
            }

            apply([...selected, id]);
        },
        toggle(id: SceneObjectId): void {
            apply(
                selected.includes(id)
                    ? selected.filter((current) => current !== id)
                    : [...selected, id],
            );
        },
        clear(): void {
            apply([]);
        },
        subscribe(listener: (selected: readonly SceneObjectId[]) => void): Disposer {
            listeners.add(listener);

            return () => {
                listeners.delete(listener);
            };
        },
        destroy(): void {
            unsubscribe();
            listeners.clear();
        },
    };
}
