import assert from 'node:assert/strict';
import { test } from 'node:test';

import { addObject } from '../core/commands.ts';
import { createDocument, createSceneObject } from '../core/document.ts';
import type { ExtensionRegistry, SceneObjectDefinition } from '../core/plugins.ts';
import { createExtensionRegistry } from '../core/plugins.ts';
import { documentFormatVersion } from '../core/serialization.ts';
import type { DraftStorage } from './draft.ts';
import { clearDraft, defaultDraftKey, readDraft, writeDraft } from './draft.ts';

function memoryStorage(initial: Record<string, string> = {}): DraftStorage & { readonly values: Map<string, string> } {
    const values = new Map(Object.entries(initial));

    return {
        values,
        getItem: (key) => values.get(key) ?? null,
        setItem: (key, value) => {
            values.set(key, value);
        },
        removeItem: (key) => {
            values.delete(key);
        },
    };
}

function blockedStorage(): DraftStorage {
    return {
        getItem: () => {
            throw new Error('Хранилище закрыто');
        },
        setItem: () => {
            throw new Error('Хранилище переполнено');
        },
        removeItem: () => {
            throw new Error('Хранилище закрыто');
        },
    };
}

function registryWithText(): ExtensionRegistry {
    const registry = createExtensionRegistry();
    const definition: SceneObjectDefinition<{ readonly text: string }> = {
        type: 'текст',
        serialize: (payload) => ({ text: payload.text }),
        deserialize: (raw) => {
            const text = (raw as { text?: unknown } | null)?.text;

            return typeof text === 'string' ? { text } : null;
        },
    };

    registry.registerObjectType(definition as SceneObjectDefinition);

    return registry;
}

const sampleDocument = addObject(
    createDocument({ width: 640, height: 480 }),
    createSceneObject({ id: 'надпись', type: 'текст', payload: { text: 'Привет' } }),
);

test('сохранённый черновик читается тем же документом', () => {
    const storage = memoryStorage();
    const registry = registryWithText();

    assert.equal(writeDraft(storage, defaultDraftKey, sampleDocument, registry), true);

    const read = readDraft(storage, defaultDraftKey, registry);

    assert.deepEqual(read.messages, []);
    assert.deepEqual(read.document, sampleDocument);
});

test('пустое хранилище продолжать нечего и сообщать не о чем', () => {
    const read = readDraft(memoryStorage(), defaultDraftKey, registryWithText());

    assert.equal(read.document, null);
    assert.deepEqual(read.messages, []);
});

test('повреждённая запись черновика отбрасывается с сообщением', () => {
    const storage = memoryStorage({ [defaultDraftKey]: '{это не json' });
    const read = readDraft(storage, defaultDraftKey, registryWithText());

    assert.equal(read.document, null);
    assert.match(read.messages[0] ?? '', /повреждена/);
});

test('черновик с незнакомым типом открывается без этого объекта', () => {
    const storage = memoryStorage({
        [defaultDraftKey]: JSON.stringify({
            version: documentFormatVersion,
            canvas: { width: 640, height: 480, background: '#ffffff' },
            objects: [
                { id: 'звезда', type: 'звезда', payload: {} },
                { id: 'надпись', type: 'текст', payload: { text: 'Привет' } },
            ],
        }),
    });

    const read = readDraft(storage, defaultDraftKey, registryWithText());

    assert.equal(read.document?.objects.length, 1);
    assert.match(read.messages[0] ?? '', /звезда/);
});

test('недоступное хранилище не роняет ни чтение, ни запись, ни очистку', () => {
    const storage = blockedStorage();
    const registry = registryWithText();

    assert.equal(writeDraft(storage, defaultDraftKey, sampleDocument, registry), false);

    const read = readDraft(storage, defaultDraftKey, registry);

    assert.equal(read.document, null);
    assert.match(read.messages[0] ?? '', /хранилище браузера недоступно/);
    assert.doesNotThrow(() => clearDraft(storage, defaultDraftKey));
});

test('очистка убирает черновик, и продолжать становится нечего', () => {
    const storage = memoryStorage();
    const registry = registryWithText();

    writeDraft(storage, defaultDraftKey, sampleDocument, registry);
    clearDraft(storage, defaultDraftKey);

    assert.equal(readDraft(storage, defaultDraftKey, registry).document, null);
    assert.equal(storage.values.size, 0);
});
