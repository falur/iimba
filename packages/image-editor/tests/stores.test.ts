import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, expect, test } from 'vitest';
import { addObject, updateObject } from '../src/core/commands';
import { createEmptyDocument, createSceneObject } from '../src/core/document';
import { useDocumentStore } from '../src/stores/document-store';
import { useSelectionStore } from '../src/stores/selection-store';
import { useViewportStore } from '../src/stores/viewport-store';

beforeEach(() => {
    setActivePinia(createPinia());
});

test('стор документа повторяет состояние ядра', () => {
    const store = useDocumentStore();

    expect(store.canUndo).toBe(false);

    store.apply((document) =>
        addObject(document, createSceneObject({ id: 'a', type: 'rect', data: null })),
    );

    expect(store.document.objects).toHaveLength(1);
    expect(store.canUndo).toBe(true);
    expect(store.canRedo).toBe(false);

    store.undo();

    expect(store.document.objects).toHaveLength(0);
    expect(store.canRedo).toBe(true);
});

test('стор документа закрывает транзакцию одним шагом истории', () => {
    const store = useDocumentStore();

    store.apply((document) =>
        addObject(document, createSceneObject({ id: 'a', type: 'rect', data: null })),
    );

    store.begin();
    store.apply((document) => updateObject(document, 'a', { x: 5 }));
    store.apply((document) => updateObject(document, 'a', { x: 15 }));
    store.commit();

    expect(store.document.objects[0]?.x).toBe(15);

    store.undo();

    expect(store.document.objects[0]?.x).toBe(0);
});

test('замена документа видна стору и обнуляет отмену', () => {
    const store = useDocumentStore();

    store.apply((document) =>
        addObject(document, createSceneObject({ id: 'a', type: 'rect', data: null })),
    );
    store.setDocument(createEmptyDocument({ width: 640, height: 480 }));

    expect(store.document.canvas.width).toBe(640);
    expect(store.canUndo).toBe(false);
});

test('стор выделения хранит выбор и отвечает о нём', () => {
    const store = useSelectionStore();

    expect(store.hasSelection).toBe(false);

    store.select(['a', 'b']);

    expect(store.selectedIds).toEqual(['a', 'b']);
    expect(store.isSelected('a')).toBe(true);
    expect(store.singleSelectedId).toBeNull();

    store.toggle('a');

    expect(store.selectedIds).toEqual(['b']);
    expect(store.singleSelectedId).toBe('b');

    store.toggle('a');

    expect(store.selectedIds).toEqual(['b', 'a']);

    store.clear();

    expect(store.hasSelection).toBe(false);
});

test('стор области просмотра хранит масштаб, смещение и размер области', () => {
    const store = useViewportStore();

    expect(store.scale).toBe(1);

    store.setScale(2.5);
    store.setOffset(10, -20);
    store.setContainerSize(800, 600);

    expect(store.scale).toBe(2.5);
    expect(store.offsetX).toBe(10);
    expect(store.offsetY).toBe(-20);
    expect(store.containerWidth).toBe(800);
    expect(store.containerHeight).toBe(600);
});
