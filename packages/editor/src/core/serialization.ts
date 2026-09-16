import type { CanvasSettings, EditorDocument, SceneObject } from './document.ts';
import { createDocument } from './document.ts';
import type { ExtensionRegistry } from './plugins.ts';

/**
 * Версия формата документа. Растёт, когда меняется раскладка сохранённых полей:
 * документ чужой версии не читается, а сообщает о себе.
 */
export const documentFormatVersion = 1;

export type SerializedObject = {
    readonly id: string;
    readonly type: string;
    readonly name: string;
    readonly x: number;
    readonly y: number;
    readonly width: number;
    readonly height: number;
    readonly rotation: number;
    readonly opacity: number;
    readonly isVisible: boolean;
    readonly isLocked: boolean;
    readonly payload: unknown;
};

export type SerializedDocument = {
    readonly version: number;
    readonly canvas: CanvasSettings;
    readonly objects: readonly SerializedObject[];
};

/** Прочитанный документ и то, что при чтении пришлось отбросить. */
export type DocumentReadResult = {
    readonly document: EditorDocument | null;
    readonly messages: readonly string[];
};

/**
 * Раскладывает документ в простые значения. Объект незарегистрированного типа
 * сохранить нечем, поэтому он отбрасывается с сообщением.
 */
export function serializeDocument(
    document: EditorDocument,
    registry: ExtensionRegistry,
): { readonly serialized: SerializedDocument; readonly messages: readonly string[] } {
    const messages: string[] = [];
    const objects: SerializedObject[] = [];

    for (const object of document.objects) {
        const definition = registry.getObjectType(object.type);

        if (definition === null) {
            messages.push(unknownTypeMessage(object.type));

            continue;
        }

        objects.push({
            id: object.id,
            type: object.type,
            name: object.name,
            x: object.x,
            y: object.y,
            width: object.width,
            height: object.height,
            rotation: object.rotation,
            opacity: object.opacity,
            isVisible: object.isVisible,
            isLocked: object.isLocked,
            payload: definition.serialize(object.payload),
        });
    }

    return {
        serialized: { version: documentFormatVersion, canvas: document.canvas, objects },
        messages,
    };
}

/**
 * Читает сохранённый документ. Незнакомый тип объекта загрузку не рушит: объект
 * отбрасывается с сообщением, остальная сцена открывается.
 */
export function deserializeDocument(raw: unknown, registry: ExtensionRegistry): DocumentReadResult {
    if (!isRecord(raw)) {
        return { document: null, messages: ['Черновик не прочитан: это не документ редактора'] };
    }

    if (raw['version'] !== documentFormatVersion) {
        return {
            document: null,
            messages: [
                `Черновик не прочитан: версия формата ${String(raw['version'])}, а редактор читает ${documentFormatVersion}`,
            ],
        };
    }

    const canvas = readCanvas(raw['canvas']);

    if (canvas === null) {
        return { document: null, messages: ['Черновик не прочитан: неверный размер холста'] };
    }

    const messages: string[] = [];
    const objects: SceneObject[] = [];
    const rawObjects = Array.isArray(raw['objects']) ? raw['objects'] : [];

    for (const rawObject of rawObjects) {
        if (!isRecord(rawObject)) {
            messages.push('Объект пропущен: запись не прочитана');

            continue;
        }

        const type = readString(rawObject['type'], '');
        const definition = type === '' ? null : registry.getObjectType(type);

        if (definition === null) {
            messages.push(unknownTypeMessage(type));

            continue;
        }

        const payload = definition.deserialize(rawObject['payload']);

        if (payload === null) {
            messages.push(`Объект типа «${type}» пропущен: его данные не прочитаны`);

            continue;
        }

        objects.push({
            id: readString(rawObject['id'], crypto.randomUUID()),
            type,
            name: readString(rawObject['name'], type),
            x: readNumber(rawObject['x'], 0),
            y: readNumber(rawObject['y'], 0),
            width: readNumber(rawObject['width'], 0),
            height: readNumber(rawObject['height'], 0),
            rotation: readNumber(rawObject['rotation'], 0),
            opacity: readNumber(rawObject['opacity'], 1),
            isVisible: readBoolean(rawObject['isVisible'], true),
            isLocked: readBoolean(rawObject['isLocked'], false),
            payload,
        });
    }

    return { document: { ...createDocument(canvas), objects }, messages };
}

function unknownTypeMessage(type: string): string {
    return `Объект типа «${type}» пропущен: такой тип редактору не известен`;
}

function readCanvas(raw: unknown): CanvasSettings | null {
    if (!isRecord(raw)) {
        return null;
    }

    const width = readNumber(raw['width'], 0);
    const height = readNumber(raw['height'], 0);

    if (width <= 0 || height <= 0) {
        return null;
    }

    return { width, height, background: readString(raw['background'], '#ffffff') };
}

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function readNumber(value: unknown, fallback: number): number {
    return typeof value === 'number' && Number.isFinite(value) ? value : fallback;
}

function readString(value: unknown, fallback: string): string {
    return typeof value === 'string' && value !== '' ? value : fallback;
}

function readBoolean(value: unknown, fallback: boolean): boolean {
    return typeof value === 'boolean' ? value : fallback;
}
