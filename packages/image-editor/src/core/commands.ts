import type { CanvasSettings, EditorDocument, SceneObject, SceneObjectBase } from './document';
import { indexOfObject } from './document';

/** Куда переставить объект в порядке слоёв. */
export type LayerMove = 'up' | 'down' | 'top' | 'bottom' | number;

/** Изменяемые общие свойства объекта. Идентификатор и тип не меняются. */
export type SceneObjectChanges<TData = unknown> = Partial<Omit<SceneObjectBase, 'id' | 'type'>> & {
    data?: TData;
};

/**
 * Команды над документом. Каждая возвращает новый документ и старый не трогает:
 * снимок истории, взятый до команды, обязан остаться тем, чем был. Команда,
 * которой нечего менять, возвращает тот же документ — история пустых снимков
 * не копит.
 */

/**
 * Добавить объект поверх остальных.
 */
export function addObject(document: EditorDocument, object: SceneObject): EditorDocument {
    return { ...document, objects: [...document.objects, object] };
}

/**
 * Удалить объект.
 */
export function removeObject(document: EditorDocument, id: string): EditorDocument {
    if (indexOfObject(document, id) === -1) {
        return document;
    }

    return { ...document, objects: document.objects.filter((object) => object.id !== id) };
}

/**
 * Изменить свойства объекта. Данные типа заменяются целиком: их смысл ядру
 * неизвестен, и склеивать их по ключам оно не вправе.
 */
export function updateObject<TData>(
    document: EditorDocument,
    id: string,
    changes: SceneObjectChanges<TData>,
): EditorDocument {
    if (indexOfObject(document, id) === -1) {
        return document;
    }

    return {
        ...document,
        objects: document.objects.map((object) =>
            object.id === id ? { ...object, ...changes } : object,
        ),
    };
}

/**
 * Переставить объект в порядке слоёв. Место за границами списка зажимается
 * в его пределы: «поднять верхний» оставляет его наверху.
 */
export function reorderObject(
    document: EditorDocument,
    id: string,
    move: LayerMove,
): EditorDocument {
    const from = indexOfObject(document, id);

    if (from === -1) {
        return document;
    }

    const last = document.objects.length - 1;
    const requested = typeof move === 'number' ? move : relativeIndex(from, last, move);
    const to = Math.min(Math.max(requested, 0), last);

    if (to === from) {
        return document;
    }

    const objects = [...document.objects];
    const [moved] = objects.splice(from, 1);

    if (moved === undefined) {
        return document;
    }

    objects.splice(to, 0, moved);

    return { ...document, objects };
}

/**
 * Изменить размер или фон холста. Объекты остаются на прежних местах сцены:
 * холст меняет рамку кадра, а не содержимое.
 */
export function updateCanvas(
    document: EditorDocument,
    changes: Partial<CanvasSettings>,
): EditorDocument {
    const canvas = { ...document.canvas, ...changes };

    if (
        canvas.width === document.canvas.width &&
        canvas.height === document.canvas.height &&
        canvas.background === document.canvas.background
    ) {
        return document;
    }

    return { ...document, canvas };
}

/**
 * Место объекта после относительной перестановки. Верх списка — верхний слой.
 */
function relativeIndex(from: number, last: number, move: Exclude<LayerMove, number>): number {
    switch (move) {
        case 'up':
            return from + 1;
        case 'down':
            return from - 1;
        case 'top':
            return last;
        case 'bottom':
            return 0;
    }
}

/** Общая непрозрачность выбранных незаблокированных слоёв. */
export function setObjectsOpacity(
    document: EditorDocument,
    ids: readonly string[],
    opacity: number,
): EditorDocument {
    if (!Number.isFinite(opacity)) return document;
    const value = Math.min(1, Math.max(0, opacity));
    const selected = new Set(ids);
    let changed = false;
    const objects = document.objects.map((object) => {
        if (!selected.has(object.id) || object.isLocked || object.opacity === value) return object;
        changed = true;
        return { ...object, opacity: value };
    });
    return changed ? { ...document, objects } : document;
}
