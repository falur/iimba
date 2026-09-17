import { expect, test } from 'vitest';
import {
    addObject,
    removeObject,
    reorderObject,
    updateCanvas,
    updateObject,
} from '../src/core/commands';
import type { EditorDocument } from '../src/core/document';
import { createEmptyDocument, createSceneObject, findObject } from '../src/core/document';

/** Документ с объектами в порядке слоёв снизу вверх. */
function documentWith(...ids: string[]): EditorDocument {
    return ids.reduce(
        (document, id) => addObject(document, createSceneObject({ id, type: 'rect', data: null })),
        createEmptyDocument(),
    );
}

/** Порядок слоёв снизу вверх. */
function order(document: EditorDocument): string[] {
    return document.objects.map((object) => object.id);
}

test('добавленный объект ложится поверх остальных', () => {
    expect(order(documentWith('a', 'b', 'c'))).toEqual(['a', 'b', 'c']);
});

test('удаление убирает объект и не трогает исходный документ', () => {
    const before = documentWith('a', 'b');
    const after = removeObject(before, 'a');

    expect(order(after)).toEqual(['b']);
    expect(order(before)).toEqual(['a', 'b']);
});

test('изменение объекта не задевает соседей и оставляет прежний документ прежним', () => {
    const before = documentWith('a', 'b');
    const after = updateObject(before, 'a', { x: 40, name: 'Фон' });

    expect(findObject(after, 'a')?.x).toBe(40);
    expect(findObject(after, 'a')?.name).toBe('Фон');
    expect(findObject(after, 'b')).toBe(findObject(before, 'b'));
    expect(findObject(before, 'a')?.x).toBe(0);
});

test('команда над отсутствующим объектом возвращает тот же документ', () => {
    const document = documentWith('a');

    expect(updateObject(document, 'нет', { x: 1 })).toBe(document);
    expect(removeObject(document, 'нет')).toBe(document);
    expect(reorderObject(document, 'нет', 'top')).toBe(document);
});

test('перестановка слоёв двигает объект на одно место и на край списка', () => {
    const document = documentWith('a', 'b', 'c');

    expect(order(reorderObject(document, 'a', 'up'))).toEqual(['b', 'a', 'c']);
    expect(order(reorderObject(document, 'c', 'down'))).toEqual(['a', 'c', 'b']);
    expect(order(reorderObject(document, 'a', 'top'))).toEqual(['b', 'c', 'a']);
    expect(order(reorderObject(document, 'c', 'bottom'))).toEqual(['c', 'a', 'b']);
    expect(order(reorderObject(document, 'a', 2))).toEqual(['b', 'c', 'a']);
});

test('перестановка за край списка оставляет объект на месте', () => {
    const document = documentWith('a', 'b', 'c');

    expect(reorderObject(document, 'c', 'up')).toBe(document);
    expect(reorderObject(document, 'a', 'down')).toBe(document);
    expect(order(reorderObject(document, 'a', 99))).toEqual(['b', 'c', 'a']);
});

test('изменение холста не двигает объекты, а повтор тех же значений документ не меняет', () => {
    const document = updateObject(documentWith('a'), 'a', { x: 10, y: 20 });
    const resized = updateCanvas(document, { width: 800, height: 600 });

    expect(resized.canvas.width).toBe(800);
    expect(resized.canvas.height).toBe(600);
    expect(findObject(resized, 'a')?.x).toBe(10);
    expect(findObject(resized, 'a')?.y).toBe(20);
    expect(updateCanvas(resized, { width: 800 })).toBe(resized);
});
