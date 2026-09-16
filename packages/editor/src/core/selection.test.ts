import assert from 'node:assert/strict';
import { test } from 'node:test';

import { addObject, removeObject } from './commands.ts';
import { createDocument, createSceneObject } from './document.ts';
import { createSelection } from './selection.ts';
import { createEditorStore } from './store.ts';

function storeWith(...ids: readonly string[]) {
    const store = createEditorStore(createDocument());

    for (const id of ids) {
        store.transact((document) =>
            addObject(document, createSceneObject({ id, type: 'проба', payload: null })),
        );
    }

    return store;
}

test('выделение набирается, переключается и сбрасывается', () => {
    const selection = createSelection(storeWith('первый', 'второй'));

    selection.select(['первый', 'первый']);
    assert.deepEqual(selection.getSelected(), ['первый']);

    selection.add('второй');
    assert.equal(selection.isSelected('второй'), true);

    selection.toggle('первый');
    assert.deepEqual(selection.getSelected(), ['второй']);

    selection.clear();
    assert.deepEqual(selection.getSelected(), []);
});

test('удалённый со сцены объект уходит из выделения сам', () => {
    const store = storeWith('первый', 'второй');
    const selection = createSelection(store);
    const seen: number[] = [];

    selection.subscribe((selected) => seen.push(selected.length));
    selection.select(['первый', 'второй']);

    store.transact((document) => removeObject(document, 'первый'));

    assert.deepEqual(selection.getSelected(), ['второй']);
    assert.deepEqual(seen, [2, 1]);
});

test('уничтожение отписывает выделение от документа', () => {
    const store = storeWith('первый');
    const selection = createSelection(store);

    selection.select(['первый']);
    selection.destroy();
    store.transact((document) => removeObject(document, 'первый'));

    assert.deepEqual(selection.getSelected(), ['первый']);
});
