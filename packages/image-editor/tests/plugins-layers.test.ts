import { expect, test } from 'vitest';
import { addObject, reorderObject } from '../src/core/commands';
import type { EditorDocument } from '../src/core/document';
import { createEmptyDocument, createSceneObject } from '../src/core/document';
import {
    documentIndexForListDrop,
    documentIndexFromListIndex,
    listIndexFromDocumentIndex,
} from '../src/plugins/layers';

/** Документ с объектами в порядке слоёв снизу вверх. */
function documentWith(...ids: string[]): EditorDocument {
    return ids.reduce(
        (document, id) => addObject(document, createSceneObject({ id, type: 'rect', data: null })),
        createEmptyDocument(),
    );
}

test('список слоёв идёт в обратном порядке: верхний слой — первый', () => {
    // Документ «a, b, c» показывается списком «c, b, a».
    expect(documentIndexFromListIndex(0, 3)).toBe(2);
    expect(documentIndexFromListIndex(2, 3)).toBe(0);
    expect(listIndexFromDocumentIndex(2, 3)).toBe(0);
});

test('перенос по списку слоёв ставит объект на нужное место документа', () => {
    const document = documentWith('a', 'b', 'c');

    // Верхний слой «c» переносят на второе место списка.
    const moved = reorderObject(document, 'c', documentIndexForListDrop(1, 3));

    expect(moved.objects.map((object) => object.id)).toEqual(['a', 'c', 'b']);
});

test('перенос выше верхнего слоя оставляет объект верхним', () => {
    const document = documentWith('a', 'b', 'c');

    expect(documentIndexForListDrop(-1, 3)).toBe(2);
    expect(reorderObject(document, 'c', documentIndexForListDrop(-1, 3))).toBe(document);
});

test('перенос ниже нижнего слоя оставляет объект нижним', () => {
    const document = documentWith('a', 'b', 'c');

    expect(documentIndexForListDrop(9, 3)).toBe(0);
    expect(reorderObject(document, 'a', documentIndexForListDrop(9, 3))).toBe(document);
});

test('пустой список слоёв не даёт отрицательных мест', () => {
    expect(documentIndexForListDrop(0, 0)).toBe(0);
});
