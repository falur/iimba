import type {
    CanvasSettings,
    EditorDocument,
    SceneObject,
    SceneObjectChanges,
    SceneObjectId,
} from './document.ts';
import { indexOfObject } from './document.ts';

/**
 * Команды — единственный способ изменить документ. Каждая возвращает новый документ
 * и ничего не знает ни об истории, ни об отрисовке: снимок в стек кладёт транзакция.
 */

/** Добавляет объект поверх остальных или на указанное место в порядке слоёв. */
export function addObject(
    document: EditorDocument,
    object: SceneObject,
    atIndex?: number,
): EditorDocument {
    const objects = [...document.objects];
    const position = atIndex === undefined ? objects.length : clampIndex(atIndex, objects.length);

    objects.splice(position, 0, object);

    return { ...document, objects };
}

/** Убирает объект со сцены. Отсутствующий объект документ не меняет. */
export function removeObject(document: EditorDocument, id: SceneObjectId): EditorDocument {
    const objects = document.objects.filter((object) => object.id !== id);

    return objects.length === document.objects.length ? document : { ...document, objects };
}

/** Меняет свойства объекта, оставляя его тип и место в порядке слоёв. */
export function updateObject(
    document: EditorDocument,
    id: SceneObjectId,
    changes: SceneObjectChanges,
): EditorDocument {
    const index = indexOfObject(document, id);
    const target = document.objects[index];

    if (target === undefined) {
        return document;
    }

    const objects = [...document.objects];

    objects[index] = { ...target, ...changes };

    return { ...document, objects };
}

/**
 * Переставляет объект на указанное место в порядке слоёв. Номер за пределами списка
 * прижимается к его границе, поэтому «на самый верх» — это длина списка.
 */
export function moveObject(
    document: EditorDocument,
    id: SceneObjectId,
    toIndex: number,
): EditorDocument {
    const from = indexOfObject(document, id);
    const target = document.objects[from];

    if (target === undefined) {
        return document;
    }

    const to = clampIndex(toIndex, document.objects.length - 1);

    if (to === from) {
        return document;
    }

    const objects = [...document.objects];

    objects.splice(from, 1);
    objects.splice(to, 0, target);

    return { ...document, objects };
}

/**
 * Меняет размер и фон холста. Объекты остаются на прежних местах сцены:
 * ядро их координат не трогает.
 */
export function resizeCanvas(
    document: EditorDocument,
    canvas: Partial<CanvasSettings>,
): EditorDocument {
    return { ...document, canvas: { ...document.canvas, ...canvas } };
}

function clampIndex(index: number, max: number): number {
    if (Number.isNaN(index)) {
        return 0;
    }

    return Math.min(Math.max(Math.trunc(index), 0), Math.max(max, 0));
}
