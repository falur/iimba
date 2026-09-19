import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, expect, test } from 'vitest';
import {
    handleDeleteShortcut,
    type DeleteShortcutInput,
} from '../src/composables/editor-shortcuts';
import { createEmptyDocument, createSceneObject } from '../src/core/document';
import { useDocumentStore } from '../src/stores/document-store';
import { useSelectionStore } from '../src/stores/selection-store';

const shortcut: DeleteShortcutInput = {
    key: 'Backspace',
    platform: 'MacIntel',
    isEditing: false,
    defaultPrevented: false,
    isComposing: false,
    repeat: false,
    altKey: false,
    ctrlKey: false,
    metaKey: false,
    shiftKey: false,
};

beforeEach(() => {
    setActivePinia(createPinia());
    useDocumentStore().setDocument({
        ...createEmptyDocument(),
        objects: ['a', 'b', 'c'].map((id) => createSceneObject({ id, type: 'text', data: null })),
    });
    useSelectionStore().select(['a', 'b']);
});

test.each([
    ['MacIntel', 'Backspace'],
    ['Win32', 'Delete'],
    ['Linux x86_64', 'Delete'],
])('%s: %s удаляет выделение одним отменяемым действием', (platform, key) => {
    const document = useDocumentStore();
    const selection = useSelectionStore();

    expect(handleDeleteShortcut({ ...shortcut, platform, key }, document, selection)).toBe(true);
    expect(document.document.objects.map((object) => object.id)).toEqual(['c']);
    expect(selection.selectedIds).toEqual([]);

    document.undo();
    expect(document.document.objects.map((object) => object.id)).toEqual(['a', 'b', 'c']);
    expect(document.canUndo).toBe(false);

    document.redo();
    expect(document.document.objects.map((object) => object.id)).toEqual(['c']);
});

test.each<Partial<DeleteShortcutInput>>([
    { platform: 'MacIntel', key: 'Delete' },
    { platform: 'Win32', key: 'Backspace' },
    { platform: 'Linux x86_64', key: 'Backspace' },
    { isEditing: true },
    { defaultPrevented: true },
    { isComposing: true },
    { repeat: true },
    { altKey: true },
    { ctrlKey: true },
    { metaKey: true },
    { shiftKey: true },
    { key: 'Enter' },
])('не удаляет слои при неподходящем вводе %j', (input) => {
    const document = useDocumentStore();
    const selection = useSelectionStore();

    expect(handleDeleteShortcut({ ...shortcut, ...input }, document, selection)).toBe(false);
    expect(document.document.objects).toHaveLength(3);
    expect(selection.selectedIds).toEqual(['a', 'b']);
    expect(document.canUndo).toBe(false);
});

test('без выделения клавиша не перехватывается и история не меняется', () => {
    const document = useDocumentStore();
    const selection = useSelectionStore();
    selection.clear();

    expect(handleDeleteShortcut(shortcut, document, selection)).toBe(false);
    expect(document.document.objects).toHaveLength(3);
    expect(document.canUndo).toBe(false);
});
