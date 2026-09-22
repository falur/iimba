import { expect, test } from 'vitest';
import { createEmptyDocument, createSceneObject } from '../src/core/document';
import { setObjectsOpacity } from '../src/core/commands';
import { EditorCore } from '../src/core/editor-core';

function document() {
    return {
        ...createEmptyDocument(),
        objects: ['text', 'image', 'locked'].map((id) =>
            createSceneObject({
                id,
                type: id === 'text' ? 'text' : 'image',
                isLocked: id === 'locked',
                data: {},
            }),
        ),
    };
}

test('меняет общую прозрачность выбранных слоёв и пропускает заблокированные', () => {
    const before = document();
    const after = setObjectsOpacity(before, ['text', 'locked'], 0.35);
    expect(after.objects.map((object) => object.opacity)).toEqual([0.35, 1, 1]);
    expect(before.objects[0]!.opacity).toBe(1);
    expect(setObjectsOpacity(after, ['text'], 0.35)).toBe(after);
    expect(setObjectsOpacity(before, [], 0)).toBe(before);
    expect(setObjectsOpacity(before, ['text'], NaN)).toBe(before);
});

test('ограничивает диапазон от невидимого до непрозрачного', () => {
    expect(setObjectsOpacity(document(), ['text'], -1).objects[0]!.opacity).toBe(0);
    expect(setObjectsOpacity(document(), ['text'], 3).objects[0]!.opacity).toBe(1);
});

test('один жест для нескольких слоёв отменяется и повторяется целиком', () => {
    const core = new EditorCore(document());
    core.begin();
    core.apply((value) => setObjectsOpacity(value, ['text', 'image'], 0.8));
    core.apply((value) => setObjectsOpacity(value, ['text', 'image'], 0.25));
    core.commit();
    core.undo();
    expect(core.getDocument().objects.map((object) => object.opacity)).toEqual([1, 1, 1]);
    core.redo();
    expect(core.getDocument().objects.map((object) => object.opacity)).toEqual([0.25, 0.25, 1]);
});
