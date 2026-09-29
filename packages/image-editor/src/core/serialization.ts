import type { CanvasSettings, EditorDocument, SceneObject } from './document';
import { DOCUMENT_VERSION, createEmptyDocument, createSceneObject } from './document';
import type { SceneObjectTypeRegistry } from './object-types';
import { parseCutouts, type CutoutRegion } from './cutout';

/** Объект сцены в сохранённом виде. */
export interface SerializedSceneObject {
    id: string;
    type: string;
    name: string;
    x: number;
    y: number;
    width: number;
    height: number;
    rotation: number;
    opacity: number;
    isVisible: boolean;
    isLocked: boolean;
    cutouts?: readonly CutoutRegion[];
    data: unknown;
}

/** Документ в сохранённом виде. */
export interface SerializedDocument {
    version: number;
    canvas: CanvasSettings;
    objects: SerializedSceneObject[];
}

/** Итог разбора сохранённого документа. */
export interface DeserializationResult {
    /** Разобранный документ или `null`, если разбирать нечего. */
    document: EditorDocument | null;
    /**
     * Что и почему отброшено. Редактор показывает это пользователем: молча
     * потерянный объект выглядел бы как порча документа.
     */
    warnings: string[];
}

/**
 * Привести документ к виду, пригодному для JSON. Данные каждого объекта
 * сохраняет его тип; объект незарегистрированного типа сохраняется как есть —
 * потерять его при сохранении хуже, чем при загрузке.
 */
export function serializeDocument(
    document: EditorDocument,
    registry: SceneObjectTypeRegistry,
): SerializedDocument {
    return {
        version: DOCUMENT_VERSION,
        canvas: { ...document.canvas },
        objects: document.objects.map((object) => ({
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
            ...(object.cutouts
                ? { cutouts: object.cutouts.map((region) => region.map((point) => ({ ...point }))) }
                : {}),
            data: registry.get(object.type)?.serialize(object.data) ?? object.data,
        })),
    };
}

/**
 * Разобрать сохранённый документ. Незнакомый тип объекта загрузку не рушит:
 * объект отбрасывается, а причина попадает в предупреждения. Документ версии,
 * которой редактор не знает, не разбирается вовсе — угадывать чужой формат
 * опаснее, чем признать его непонятным.
 */
export function deserializeDocument(
    raw: unknown,
    registry: SceneObjectTypeRegistry,
): DeserializationResult {
    const warnings: string[] = [];

    if (!isRecord(raw)) {
        return {
            document: null,
            warnings: ['Документ не разобран: сохранённое значение не является документом.'],
        };
    }

    if (raw.version !== DOCUMENT_VERSION) {
        return {
            document: null,
            warnings: [
                `Документ не разобран: версия формата ${String(raw.version)} редактору неизвестна.`,
            ],
        };
    }

    const canvas = parseCanvas(raw.canvas);

    if (canvas === null) {
        return { document: null, warnings: ['Документ не разобран: холст сохранён неверно.'] };
    }

    const objects: SceneObject[] = [];
    const rawObjects = Array.isArray(raw.objects) ? raw.objects : [];

    for (const rawObject of rawObjects) {
        const parsed = parseObject(rawObject, registry, warnings);

        if (parsed !== null) {
            objects.push(parsed);
        }
    }

    return {
        document: { ...createEmptyDocument(canvas), objects },
        warnings,
    };
}

/**
 * Один объект сцены или `null`, если его нечем прочитать. Причина каждого
 * отказа дописывается в предупреждения.
 */
function parseObject(
    raw: unknown,
    registry: SceneObjectTypeRegistry,
    warnings: string[],
): SceneObject | null {
    if (!isRecord(raw) || typeof raw.id !== 'string' || typeof raw.type !== 'string') {
        warnings.push('Объект отброшен: у него нет идентификатора или типа.');

        return null;
    }

    const type = registry.get(raw.type);

    if (type === null) {
        warnings.push(`Объект «${raw.id}» отброшен: тип «${raw.type}» этому редактору неизвестен.`);

        return null;
    }

    const data = type.parse(raw.data);

    if (data === null) {
        warnings.push(
            `Объект «${raw.id}» отброшен: данные типа «${raw.type}» прочитать не удалось.`,
        );

        return null;
    }

    return createSceneObject({
        id: raw.id,
        type: raw.type,
        data,
        name: typeof raw.name === 'string' ? raw.name : undefined,
        x: numberOrUndefined(raw.x),
        y: numberOrUndefined(raw.y),
        width: numberOrUndefined(raw.width),
        height: numberOrUndefined(raw.height),
        rotation: numberOrUndefined(raw.rotation),
        opacity: numberOrUndefined(raw.opacity),
        isVisible: typeof raw.isVisible === 'boolean' ? raw.isVisible : undefined,
        isLocked: typeof raw.isLocked === 'boolean' ? raw.isLocked : undefined,
        cutouts: parseCutouts(raw.cutouts),
    });
}

function parseCanvas(raw: unknown): CanvasSettings | null {
    if (!isRecord(raw)) {
        return null;
    }

    const width = numberOrUndefined(raw.width);
    const height = numberOrUndefined(raw.height);

    if (width === undefined || height === undefined || width <= 0 || height <= 0) {
        return null;
    }

    return {
        width,
        height,
        background: typeof raw.background === 'string' ? raw.background : '#ffffff',
    };
}

function numberOrUndefined(value: unknown): number | undefined {
    return typeof value === 'number' && Number.isFinite(value) ? value : undefined;
}

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}
