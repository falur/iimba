import assert from 'node:assert/strict';
import { test } from 'node:test';

import { addObject } from './commands.ts';
import { createDocument, createSceneObject } from './document.ts';
import type { ExtensionRegistry, SceneObjectDefinition } from './plugins.ts';
import { createExtensionRegistry } from './plugins.ts';
import {
    deserializeDocument,
    documentFormatVersion,
    serializeDocument,
} from './serialization.ts';

type Надпись = { readonly text: string };

const textType: SceneObjectDefinition<Надпись> = {
    type: 'текст',
    serialize: (payload) => ({ text: payload.text }),
    deserialize: (raw) => {
        if (typeof raw !== 'object' || raw === null) {
            return null;
        }

        const text = (raw as { text?: unknown }).text;

        return typeof text === 'string' ? { text } : null;
    },
};

function registryWithText(): ExtensionRegistry {
    const registry = createExtensionRegistry();

    registry.registerObjectType(textType as SceneObjectDefinition);

    return registry;
}

test('документ сохраняется и читается обратно без потерь', () => {
    const registry = registryWithText();
    const document = addObject(
        createDocument({ width: 800, height: 600, background: '#101010' }),
        createSceneObject({
            id: 'надпись',
            type: 'текст',
            name: 'Заголовок',
            x: 10,
            y: 20,
            width: 300,
            height: 80,
            rotation: 15,
            opacity: 0.5,
            isLocked: true,
            payload: { text: 'Привет' },
        }),
    );

    const { serialized, messages } = serializeDocument(document, registry);

    assert.deepEqual(messages, []);
    assert.equal(serialized.version, documentFormatVersion);

    const read = deserializeDocument(serialized, registry);

    assert.deepEqual(read.messages, []);
    assert.deepEqual(read.document, document);
});

test('незнакомый тип объекта загрузку не рушит, а отбрасывается с сообщением', () => {
    const registry = registryWithText();
    const stored = {
        version: documentFormatVersion,
        canvas: { width: 800, height: 600, background: '#ffffff' },
        objects: [
            { id: 'фигура', type: 'звезда', payload: { lines: 5 } },
            { id: 'надпись', type: 'текст', payload: { text: 'Привет' } },
        ],
    };

    const read = deserializeDocument(stored, registry);

    assert.equal(read.document?.objects.length, 1);
    assert.equal(read.document?.objects[0]?.id, 'надпись');
    assert.equal(read.messages.length, 1);
    assert.match(read.messages[0] ?? '', /звезда/);
});

test('объект с нечитаемой нагрузкой отбрасывается так же, как незнакомый тип', () => {
    const read = deserializeDocument(
        {
            version: documentFormatVersion,
            canvas: { width: 100, height: 100, background: '#ffffff' },
            objects: [{ id: 'надпись', type: 'текст', payload: { text: 42 } }],
        },
        registryWithText(),
    );

    assert.deepEqual(read.document?.objects, []);
    assert.match(read.messages[0] ?? '', /данные не прочитаны/);
});

test('чужая версия формата документ не открывает', () => {
    const read = deserializeDocument(
        {
            version: documentFormatVersion + 1,
            canvas: { width: 100, height: 100, background: '#ffffff' },
            objects: [],
        },
        registryWithText(),
    );

    assert.equal(read.document, null);
    assert.match(read.messages[0] ?? '', /версия формата/);
});

test('запись, не похожая на документ, читается отказом, а не исключением', () => {
    const registry = registryWithText();

    assert.equal(deserializeDocument('черновик', registry).document, null);
    assert.equal(
        deserializeDocument({ version: documentFormatVersion, canvas: { width: 0, height: 0 } }, registry)
            .document,
        null,
    );
});

test('объект незарегистрированного типа не сохраняется и сообщает о себе', () => {
    const { serialized, messages } = serializeDocument(
        addObject(createDocument(), createSceneObject({ type: 'звезда', payload: null })),
        registryWithText(),
    );

    assert.deepEqual(serialized.objects, []);
    assert.match(messages[0] ?? '', /звезда/);
});
