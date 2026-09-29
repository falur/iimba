import Konva from 'konva';
import { expect, test } from 'vitest';
import { addObject } from '../src/core/commands';
import { createEmptyDocument, createSceneObject } from '../src/core/document';
import type { SceneObjectType } from '../src/core/object-types';
import { SceneObjectTypeRegistry } from '../src/core/object-types';
import { deserializeDocument, serializeDocument } from '../src/core/serialization';

/** Данные объекта известного типа. */
interface NoteData {
    text: string;
}

/** Тип объекта, который умеет читать и сохранять свои данные. */
function noteType(): SceneObjectType<NoteData> {
    return {
        type: 'note',
        parse(data: unknown): NoteData | null {
            if (
                typeof data === 'object' &&
                data !== null &&
                typeof (data as NoteData).text === 'string'
            ) {
                return { text: (data as NoteData).text };
            }

            return null;
        },
        serialize(data: NoteData): unknown {
            return { text: data.text };
        },
        renderer: {
            create: () => new Konva.Rect(),
            update: () => undefined,
        },
    };
}

/** Реестр, знающий единственный тип `note`. */
function registryWithNote(): SceneObjectTypeRegistry {
    const registry = new SceneObjectTypeRegistry();

    registry.register(noteType());

    return registry;
}

test('документ сохраняется и читается обратно без потерь', () => {
    const registry = registryWithNote();
    const document = addObject(
        createEmptyDocument({ width: 800, height: 600, background: '#eeeeee' }),
        createSceneObject<NoteData>({
            id: 'note-1',
            type: 'note',
            data: { text: 'Кот' },
            name: 'Подпись',
            x: 10,
            y: 20,
            width: 100,
            height: 50,
            rotation: 15,
            opacity: 0.5,
            isLocked: true,
            cutouts: [
                [
                    { x: 0, y: 0 },
                    { x: 0.5, y: 0 },
                    { x: 0.5, y: 1 },
                ],
            ],
        }),
    );

    const result = deserializeDocument(
        JSON.parse(JSON.stringify(serializeDocument(document, registry))),
        registry,
    );

    expect(result.warnings).toEqual([]);
    expect(result.document?.canvas).toEqual({ width: 800, height: 600, background: '#eeeeee' });
    expect(result.document?.objects).toEqual(document.objects);
});

test('незнакомый тип не рушит загрузку, а отбрасывается с сообщением', () => {
    const registry = registryWithNote();

    const result = deserializeDocument(
        {
            version: 1,
            canvas: { width: 1024, height: 1024, background: '#ffffff' },
            objects: [
                { id: 'note-1', type: 'note', data: { text: 'Кот' } },
                { id: 'shape-1', type: 'shape', data: { sides: 5 } },
            ],
        },
        registry,
    );

    expect(result.document?.objects.map((object) => object.id)).toEqual(['note-1']);
    expect(result.warnings).toHaveLength(1);
    expect(result.warnings[0]).toContain('shape');
});

test('объект с негодными данными своего типа отбрасывается с сообщением', () => {
    const result = deserializeDocument(
        {
            version: 1,
            canvas: { width: 1024, height: 1024 },
            objects: [{ id: 'note-1', type: 'note', data: { text: 42 } }],
        },
        registryWithNote(),
    );

    expect(result.document?.objects).toEqual([]);
    expect(result.warnings[0]).toContain('note-1');
});

test('документ незнакомой версии не разбирается вовсе', () => {
    const result = deserializeDocument(
        { version: 99, canvas: { width: 1024, height: 1024 }, objects: [] },
        registryWithNote(),
    );

    expect(result.document).toBeNull();
    expect(result.warnings[0]).toContain('99');
});

test('испорченное сохранение не разбирается и не бросает исключение', () => {
    const registry = registryWithNote();

    expect(deserializeDocument('не документ', registry).document).toBeNull();
    expect(
        deserializeDocument({ version: 1, canvas: null, objects: [] }, registry).document,
    ).toBeNull();
    expect(
        deserializeDocument({ version: 1, canvas: { width: 0, height: 10 } }, registry).document,
    ).toBeNull();
});

test('объект незарегистрированного типа при сохранении не теряется', () => {
    const registry = new SceneObjectTypeRegistry();
    const document = addObject(
        createEmptyDocument(),
        createSceneObject({ id: 'shape-1', type: 'shape', data: { sides: 5 } }),
    );

    expect(serializeDocument(document, registry).objects[0]?.data).toEqual({ sides: 5 });
});
