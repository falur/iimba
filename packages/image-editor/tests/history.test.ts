import { expect, test } from 'vitest';
import { addObject, updateObject } from '../src/core/commands';
import { createEmptyDocument, createSceneObject, findObject } from '../src/core/document';
import { EditorCore } from '../src/core/editor-core';

/** Ядро с одним объектом на сцене. */
function coreWithObject(historyDepth?: number): EditorCore {
    const core = new EditorCore(createEmptyDocument(), historyDepth);

    core.apply((document) =>
        addObject(document, createSceneObject({ id: 'a', type: 'rect', data: null })),
    );

    return core;
}

test('отмена и повтор ходят по снимкам завершённых действий', () => {
    const core = coreWithObject();

    core.apply((document) => updateObject(document, 'a', { x: 10 }));
    core.apply((document) => updateObject(document, 'a', { x: 20 }));

    expect(findObject(core.getDocument(), 'a')?.x).toBe(20);

    expect(core.undo()).toBe(true);
    expect(findObject(core.getDocument(), 'a')?.x).toBe(10);

    expect(core.undo()).toBe(true);
    expect(findObject(core.getDocument(), 'a')?.x).toBe(0);

    expect(core.redo()).toBe(true);
    expect(findObject(core.getDocument(), 'a')?.x).toBe(10);
});

test('отменять нечего в начале истории, повторять нечего в её конце', () => {
    const core = new EditorCore(createEmptyDocument());

    expect(core.canUndo).toBe(false);
    expect(core.undo()).toBe(false);
    expect(core.canRedo).toBe(false);
    expect(core.redo()).toBe(false);
});

test('новое действие после отмены обрезает хвост повтора', () => {
    const core = coreWithObject();

    core.apply((document) => updateObject(document, 'a', { x: 10 }));
    core.undo();

    core.apply((document) => updateObject(document, 'a', { x: 99 }));

    expect(core.canRedo).toBe(false);
    expect(findObject(core.getDocument(), 'a')?.x).toBe(99);
});

test('перетаскивание одной транзакцией оставляет в истории один снимок', () => {
    const core = coreWithObject();

    core.transaction(() => {
        for (const x of [1, 2, 3, 4, 5]) {
            core.apply((document) => updateObject(document, 'a', { x }));
        }
    });

    expect(findObject(core.getDocument(), 'a')?.x).toBe(5);

    expect(core.undo()).toBe(true);
    // Один шаг назад возвращает к состоянию до всего перетаскивания,
    // а не к предпоследнему движению указателя.
    expect(findObject(core.getDocument(), 'a')?.x).toBe(0);
});

test('отменённая транзакция возвращает документ к началу и в историю не попадает', () => {
    const core = coreWithObject();

    core.begin();
    core.apply((document) => updateObject(document, 'a', { x: 50 }));
    core.cancel();

    expect(findObject(core.getDocument(), 'a')?.x).toBe(0);
    expect(core.undo()).toBe(true);
    expect(core.getDocument().objects).toHaveLength(0);
});

test('транзакция без изменений снимка не оставляет', () => {
    const core = coreWithObject();

    core.transaction(() => {
        core.apply((document) => updateObject(document, 'нет', { x: 1 }));
    });

    core.undo();

    expect(core.getDocument().objects).toHaveLength(0);
    expect(core.canUndo).toBe(false);
});

test('ошибка внутри транзакции откатывает её', () => {
    const core = coreWithObject();

    expect(() =>
        core.transaction(() => {
            core.apply((document) => updateObject(document, 'a', { x: 7 }));

            throw new Error('Действие прервано');
        }),
    ).toThrow('Действие прервано');

    expect(findObject(core.getDocument(), 'a')?.x).toBe(0);
    expect(core.isTransactionOpen).toBe(false);
});

test('глубина истории ограничена: самый старый снимок выбрасывается', () => {
    const core = coreWithObject(3);

    for (const x of [1, 2, 3, 4]) {
        core.apply((document) => updateObject(document, 'a', { x }));
    }

    // Глубина 3 — это текущий снимок и два шага назад.
    expect(core.undo()).toBe(true);
    expect(core.undo()).toBe(true);
    expect(core.canUndo).toBe(false);
    expect(findObject(core.getDocument(), 'a')?.x).toBe(2);
});

test('замена документа начинает историю заново', () => {
    const core = coreWithObject();

    core.setDocument(createEmptyDocument({ width: 640, height: 480 }));

    expect(core.canUndo).toBe(false);
    expect(core.getDocument().canvas.width).toBe(640);
});

test('слушатель получает каждый изменившийся документ и отписывается', () => {
    const core = coreWithObject();
    const seen: number[] = [];

    const unsubscribe = core.subscribe((document) => {
        seen.push(document.objects.length);
    });

    core.apply((document) =>
        addObject(document, createSceneObject({ id: 'b', type: 'rect', data: null })),
    );
    unsubscribe();
    core.apply((document) =>
        addObject(document, createSceneObject({ id: 'c', type: 'rect', data: null })),
    );

    expect(seen).toEqual([2]);
});
