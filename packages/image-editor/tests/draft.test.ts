import Konva from 'konva';
import { beforeEach, expect, test } from 'vitest';
import { addObject } from '../src/core/commands';
import { createEmptyDocument, createSceneObject } from '../src/core/document';
import type { DraftStorage } from '../src/core/draft';
import { DRAFT_STORAGE_KEY, discardDraft, readDraft, saveDraft } from '../src/core/draft';
import { SceneObjectTypeRegistry } from '../src/core/object-types';

/** Хранилище в памяти: тесту не нужен настоящий браузер. */
function memoryStorage(initial: Record<string, string> = {}): DraftStorage {
    const items = new Map(Object.entries(initial));

    return {
        getItem: (key) => items.get(key) ?? null,
        setItem: (key, value) => {
            items.set(key, value);
        },
        removeItem: (key) => {
            items.delete(key);
        },
    };
}

/** Хранилище, закрытое настройками приватности. */
function blockedStorage(): DraftStorage {
    return {
        getItem: () => {
            throw new Error('Storage blocked');
        },
        setItem: () => {
            throw new Error('Storage blocked');
        },
        removeItem: () => {
            throw new Error('Storage blocked');
        },
    };
}

let registry: SceneObjectTypeRegistry;

beforeEach(() => {
    registry = new SceneObjectTypeRegistry();
    registry.register({
        type: 'note',
        parse: (data) => data ?? null,
        serialize: (data) => data,
        renderer: { create: () => new Konva.Rect(), update: () => undefined },
    });
});

test('черновик сохраняется и читается обратно', () => {
    const storage = memoryStorage();
    const document = addObject(
        createEmptyDocument({ width: 640, height: 480 }),
        createSceneObject({ id: 'note-1', type: 'note', data: { text: 'Кот' } }),
    );

    expect(saveDraft(storage, document, registry)).toBe(true);

    const draft = readDraft(storage, registry);

    expect(draft?.document?.canvas.width).toBe(640);
    expect(draft?.document?.objects.map((object) => object.id)).toEqual(['note-1']);
    expect(draft?.warnings).toEqual([]);
});

test('без сохранённого черновика читать нечего', () => {
    expect(readDraft(memoryStorage(), registry)).toBeNull();
    expect(readDraft(memoryStorage({ [DRAFT_STORAGE_KEY]: '' }), registry)).toBeNull();
});

test('испорченный черновик не рушит редактор, а объясняет отказ', () => {
    const draft = readDraft(memoryStorage({ [DRAFT_STORAGE_KEY]: '{не json' }), registry);

    expect(draft?.document).toBeNull();
    expect(draft?.warnings).toHaveLength(1);
});

test('черновик с незнакомым типом читается без него и с предупреждением', () => {
    const storage = memoryStorage({
        [DRAFT_STORAGE_KEY]: JSON.stringify({
            version: 1,
            canvas: { width: 1024, height: 1024 },
            objects: [{ id: 'shape-1', type: 'shape', data: {} }],
        }),
    });

    const draft = readDraft(storage, registry);

    expect(draft?.document?.objects).toEqual([]);
    expect(draft?.warnings[0]).toContain('shape');
});

test('черновик забывается', () => {
    const storage = memoryStorage();

    saveDraft(storage, createEmptyDocument(), registry);
    discardDraft(storage);

    expect(readDraft(storage, registry)).toBeNull();
});

test('закрытое хранилище не рушит ни сохранение, ни чтение, ни очистку', () => {
    const storage = blockedStorage();

    expect(saveDraft(storage, createEmptyDocument(), registry)).toBe(false);
    expect(readDraft(storage, registry)).toBeNull();
    expect(() => discardDraft(storage)).not.toThrow();
});
