import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, expect, test } from 'vitest';
import { reactive } from 'vue';
import { LayerClipboard } from '../src/composables/layer-clipboard';
import { createEmptyDocument, createSceneObject } from '../src/core/document';
import { useDocumentStore } from '../src/stores/document-store';
import { useSelectionStore } from '../src/stores/selection-store';
const input = {
    key: 'c',
    code: 'KeyC',
    platform: 'MacIntel',
    metaKey: true,
    ctrlKey: false,
    altKey: false,
    shiftKey: false,
    isEditing: false,
    isComposing: false,
    repeat: false,
    defaultPrevented: false,
};
beforeEach(() => {
    setActivePinia(createPinia());
    useDocumentStore().setDocument({
        ...createEmptyDocument(),
        objects: [
            createSceneObject({
                id: 'image',
                type: 'image',
                x: 30,
                y: 40,
                data: { src: '/image.png', origin: 'generation', appearance: { mask: 'triangle' } },
            }),
            createSceneObject({ id: 'text', type: 'text', data: { text: 'Привет', fontSize: 48 } }),
        ],
    });
    useSelectionStore().select(['text', 'image']);
});
test.each(['MacIntel', 'Win32', 'Linux'])(
    '%s: копирует выделение в порядке слоёв, вставляет и отменяет одним шагом',
    (platform) => {
        const clipboard = new LayerClipboard(),
            document = useDocumentStore(),
            selection = useSelectionStore();
        const keys = {
            ...input,
            platform,
            metaKey: platform === 'MacIntel',
            ctrlKey: platform !== 'MacIntel',
            key: 'с',
        };
        const original = document.document;
        expect(clipboard.handle(keys, document, selection)).toBe(true);
        expect(document.canUndo).toBe(false);
        selection.clear();
        expect(clipboard.handle({ ...keys, code: 'KeyV', key: 'м' }, document, selection)).toBe(
            true,
        );
        const copies = document.document.objects.slice(2);
        expect(copies.map((o) => o.type)).toEqual(['image', 'text']);
        expect(copies[0]!.data).toEqual(original.objects[0]!.data);
        expect(copies[0]!.data).not.toBe(original.objects[0]!.data);
        expect(copies[0]!.x).toBe(50);
        expect(selection.selectedIds).toEqual(copies.map((o) => o.id));
        expect(new Set(document.document.objects.map((o) => o.id)).size).toBe(4);
        document.undo();
        expect(document.document).toEqual(original);
        document.redo();
        expect(document.document.objects.slice(2)).toEqual(copies);
        clipboard.handle({ ...keys, code: 'KeyV' }, document, selection);
        expect(document.document.objects[4]!.x).toBe(70);
        expect(new Set(document.document.objects.map((o) => o.id)).size).toBe(6);
    },
);
test.each([
    { isEditing: true },
    { isComposing: true },
    { defaultPrevented: true },
    { repeat: true },
    { altKey: true },
    { shiftKey: true },
    { metaKey: false },
    { ctrlKey: true },
])('не перехватывает неподходящий ввод %j', (changes) => {
    const clipboard = new LayerClipboard(),
        document = useDocumentStore(),
        selection = useSelectionStore();
    clipboard.handle(input, document, selection);
    expect(
        clipboard.handle({ ...input, ...changes, code: 'KeyV', key: 'v' }, document, selection),
    ).toBe(false);
    expect(document.document.objects).toHaveLength(2);
});
test('буфер независим от изменений оригинала и других редакторов', () => {
    const clipboard = new LayerClipboard(),
        document = useDocumentStore(),
        selection = useSelectionStore();
    expect(clipboard.handle({ ...input, code: 'KeyV', key: 'v' }, document, selection)).toBe(false);
    clipboard.handle(input, document, selection);
    document.setDocument(createEmptyDocument());
    clipboard.handle({ ...input, code: 'KeyV', key: 'v' }, document, selection);
    expect(document.document.objects[1]!.data).toEqual({ text: 'Привет', fontSize: 48 });
    expect(
        new LayerClipboard().handle({ ...input, code: 'KeyV', key: 'v' }, document, selection),
    ).toBe(false);
});

test('копирует реактивные слои и вложенные настройки без связи с оригиналом', () => {
    const clipboard = new LayerClipboard();
    const document = useDocumentStore();
    const selection = useSelectionStore();
    const appearance = reactive({ mask: 'triangle', blur: 3 });
    const image = reactive(
        createSceneObject({
            id: 'reactive-image',
            type: 'image',
            data: { src: '/image.png', appearance },
        }),
    );
    const text = createSceneObject({
        id: 'reactive-text',
        type: 'text',
        data: reactive({ text: 'Привет', fontSize: 48 }),
    });
    document.setDocument({ ...createEmptyDocument(), objects: [image, text] });
    selection.select([image.id, text.id]);
    expect(clipboard.handle(input, document, selection)).toBe(true);
    appearance.blur = 12;
    text.data.text = 'Изменённый текст';
    expect(clipboard.handle({ ...input, code: 'KeyV', key: 'v' }, document, selection)).toBe(true);
    expect(document.document.objects.slice(2).map((object) => object.data)).toEqual([
        { src: '/image.png', appearance: { mask: 'triangle', blur: 3 } },
        { text: 'Привет', fontSize: 48 },
    ]);
    document.undo();
    expect(document.document.objects).toHaveLength(2);
    document.redo();
    expect(document.document.objects).toHaveLength(4);
});
