import assert from 'node:assert/strict';
import { test } from 'node:test';

import { addObject, moveObject, removeObject, resizeCanvas, updateObject } from './commands.ts';
import type { EditorDocument } from './document.ts';
import { createDocument, createSceneObject } from './document.ts';

function documentWithLayers(...ids: readonly string[]): EditorDocument {
    return ids.reduce(
        (document, id) => addObject(document, createSceneObject({ id, type: 'проба', payload: null })),
        createDocument(),
    );
}

function layerOrder(document: EditorDocument): readonly string[] {
    return document.objects.map((object) => object.id);
}

test('добавление кладёт объект поверх остальных, а указанное место соблюдается', () => {
    const document = documentWithLayers('первый', 'второй');
    const withMiddle = addObject(
        document,
        createSceneObject({ id: 'между', type: 'проба', payload: null }),
        1,
    );

    assert.deepEqual(layerOrder(document), ['первый', 'второй']);
    assert.deepEqual(layerOrder(withMiddle), ['первый', 'между', 'второй']);
});

test('перестановка двигает объект по порядку слоёв', () => {
    const document = documentWithLayers('нижний', 'средний', 'верхний');

    assert.deepEqual(layerOrder(moveObject(document, 'нижний', 2)), [
        'средний',
        'верхний',
        'нижний',
    ]);
    assert.deepEqual(layerOrder(moveObject(document, 'верхний', 0)), [
        'верхний',
        'нижний',
        'средний',
    ]);
});

test('номер за пределами списка прижимается к его границе', () => {
    const document = documentWithLayers('нижний', 'верхний');

    assert.deepEqual(layerOrder(moveObject(document, 'нижний', 99)), ['верхний', 'нижний']);
    assert.deepEqual(layerOrder(moveObject(document, 'верхний', -5)), ['верхний', 'нижний']);
});

test('перестановка и удаление неизвестного объекта документ не меняют', () => {
    const document = documentWithLayers('первый');

    assert.equal(moveObject(document, 'чужой', 0), document);
    assert.equal(removeObject(document, 'чужой'), document);
    assert.equal(updateObject(document, 'чужой', { name: 'другое' }), document);
});

test('удаление убирает объект, сохраняя порядок остальных', () => {
    const document = documentWithLayers('первый', 'второй', 'третий');

    assert.deepEqual(layerOrder(removeObject(document, 'второй')), ['первый', 'третий']);
});

test('изменение правит свойства, оставляя место в порядке слоёв', () => {
    const document = documentWithLayers('первый', 'второй');
    const changed = updateObject(document, 'первый', { name: 'фон', isLocked: true });

    assert.deepEqual(layerOrder(changed), ['первый', 'второй']);
    assert.equal(changed.objects[0]?.name, 'фон');
    assert.equal(changed.objects[0]?.isLocked, true);
});

test('изменение размера холста не сдвигает объекты сцены', () => {
    const document = addObject(
        createDocument({ width: 800, height: 600 }),
        createSceneObject({ id: 'картинка', type: 'проба', payload: null, x: 120, y: 40 }),
    );
    const resized = resizeCanvas(document, { width: 1920, height: 1080 });

    assert.equal(resized.canvas.width, 1920);
    assert.equal(resized.canvas.height, 1080);
    assert.equal(resized.canvas.background, document.canvas.background);
    assert.equal(resized.objects[0]?.x, 120);
    assert.equal(resized.objects[0]?.y, 40);
});
