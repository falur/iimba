import assert from 'node:assert/strict';
import { test } from 'node:test';

import { addObject, removeObject, updateObject } from './commands.ts';
import { createDocument, createSceneObject } from './document.ts';
import { createEditorStore } from './store.ts';

function object(id: string) {
    return createSceneObject({ id, type: 'проба', payload: null });
}

test('отмена и повтор ходят по снимкам транзакций', () => {
    const store = createEditorStore(createDocument());

    store.transact((document) => addObject(document, object('первый')));
    store.transact((document) => addObject(document, object('второй')));

    assert.equal(store.getDocument().objects.length, 2);

    assert.equal(store.undo(), true);
    assert.equal(store.getDocument().objects.length, 1);

    assert.equal(store.undo(), true);
    assert.equal(store.getDocument().objects.length, 0);
    assert.equal(store.canUndo(), false);
    assert.equal(store.undo(), false);

    assert.equal(store.redo(), true);
    assert.equal(store.redo(), true);
    assert.equal(store.getDocument().objects.length, 2);
    assert.equal(store.canRedo(), false);
    assert.equal(store.redo(), false);
});

test('новая транзакция обрезает хвост повтора', () => {
    const store = createEditorStore(createDocument());

    store.transact((document) => addObject(document, object('первый')));
    store.transact((document) => addObject(document, object('второй')));
    store.undo();
    store.transact((document) => addObject(document, object('другой')));

    assert.equal(store.canRedo(), false);
    assert.deepEqual(
        store.getDocument().objects.map((item) => item.id),
        ['первый', 'другой'],
    );
});

test('глубина истории ограничена: самый старый шаг вытесняется', () => {
    const store = createEditorStore(createDocument(), { historyLimit: 3 });

    for (const id of ['первый', 'второй', 'третий', 'четвёртый']) {
        store.transact((document) => addObject(document, object(id)));
    }

    assert.equal(store.undo(), true);
    assert.equal(store.undo(), true);
    assert.equal(store.canUndo(), false);
    assert.deepEqual(
        store.getDocument().objects.map((item) => item.id),
        ['первый', 'второй'],
    );
});

test('транзакция без изменений истории и подписчиков не трогает', () => {
    const store = createEditorStore(createDocument());
    let notified = 0;

    store.subscribe(() => {
        notified += 1;
    });

    store.transact((document) => removeObject(document, 'которого нет'));

    assert.equal(notified, 0);
    assert.equal(store.canUndo(), false);
});

test('подписчик получает документ на каждом изменении, включая отмену', () => {
    const store = createEditorStore(createDocument());
    const seen: number[] = [];
    const unsubscribe = store.subscribe((document) => seen.push(document.objects.length));

    store.transact((document) => addObject(document, object('первый')));
    store.undo();
    unsubscribe();
    store.transact((document) => addObject(document, object('второй')));

    assert.deepEqual(seen, [1, 0]);
});

test('замена документа начинает историю заново', () => {
    const store = createEditorStore(createDocument());

    store.transact((document) => addObject(document, object('первый')));
    store.replaceDocument(addObject(createDocument(), object('из черновика')));

    assert.equal(store.canUndo(), false);
    assert.equal(store.canRedo(), false);
    assert.equal(store.getDocument().objects[0]?.id, 'из черновика');
});

test('изменение свойства попадает в историю отдельным шагом', () => {
    const store = createEditorStore(createDocument());

    store.transact((document) => addObject(document, object('первый')));
    store.transact((document) => updateObject(document, 'первый', { isVisible: false }));
    store.undo();

    assert.equal(store.getDocument().objects[0]?.isVisible, true);
});
