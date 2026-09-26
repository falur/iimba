import { expect, test } from 'vitest';
import { documentIndexForInsertion } from '../src/plugins/layers/layer-order';
import { createEmptyDocument, createSceneObject } from '../src/core/document';
import { reorderObject } from '../src/core/commands';
import { EditorCore } from '../src/core/editor-core';

test.each<[number, number, string[]]>([
    [0, 3, ['c', 'a', 'b']],
    [2, 0, ['b', 'c', 'a']],
    [1, 0, ['a', 'c', 'b']],
    [1, 3, ['b', 'a', 'c']],
    [0, 0, ['a', 'b', 'c']],
    [0, 1, ['a', 'b', 'c']],
    [1, 2, ['a', 'b', 'c']],
])('перенос строки %s в промежуток %s', (from, slot, expected) => {
    const document = {
        ...createEmptyDocument(),
        objects: ['a', 'b', 'c'].map((id) => createSceneObject({ id, type: 'text', data: null })),
    };
    const core = new EditorCore(document);
    const id = [...document.objects].reverse()[from]!.id;
    core.apply((value) => reorderObject(value, id, documentIndexForInsertion(from, slot, 3)));
    expect(core.getDocument().objects.map((object) => object.id)).toEqual(expected);
    if (core.canUndo) {
        const moved = core.getDocument();
        core.undo();
        expect(core.getDocument()).toEqual(document);
        expect(core.canUndo).toBe(false);
        core.redo();
        expect(core.getDocument()).toEqual(moved);
    } else expect(core.getDocument()).toBe(document);
});
