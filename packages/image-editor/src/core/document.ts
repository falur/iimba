import type { CutoutRegion } from './cutout';

/** Версия формата документа. Растёт, когда меняется сам формат, а не его содержимое. */
export const DOCUMENT_VERSION = 1;

/** Свойства, общие для любого объекта сцены независимо от его типа. */
export interface SceneObjectBase {
    /** Идентификатор объекта внутри документа. */
    readonly id: string;
    /** Тип объекта: его отрисовку и разбор даёт зарегистрировавший тип плагин. */
    readonly type: string;
    /** Имя в списке слоёв. */
    name: string;
    /** Смещение левого верхнего угла от начала холста. */
    x: number;
    y: number;
    width: number;
    height: number;
    /** Поворот в градусах по часовой стрелке. */
    rotation: number;
    /** Непрозрачность от 0 до 1. */
    opacity: number;
    isVisible: boolean;
    isLocked: boolean;
    /** Прозрачные области в нормализованных координатах слоя. */
    cutouts?: readonly CutoutRegion[];
}

/**
 * Объект сцены: общие свойства плюс данные своего типа. Данные ядро не читает —
 * их разбирает и отрисовывает тип, зарегистрированный плагином.
 */
export interface SceneObject<TData = unknown> extends SceneObjectBase {
    data: TData;
}

/** Холст документа: размер и фон. */
export interface CanvasSettings {
    width: number;
    height: number;
    /** Цвет фона в форме CSS. */
    background: string;
}

/**
 * Документ сцены. Порядок объектов в списке и есть порядок слоёв: первый
 * элемент лежит ниже всех. Документ сериализуем и неизменяем — команды
 * возвращают новый документ, поэтому снимок истории не может «уехать»
 * вслед за правкой.
 */
export interface EditorDocument {
    readonly version: number;
    readonly canvas: Readonly<CanvasSettings>;
    readonly objects: readonly SceneObject[];
}

/** Размер холста по умолчанию: квадрат под самые частые генерации. */
const DEFAULT_CANVAS: CanvasSettings = {
    width: 1024,
    height: 1024,
    background: '#ffffff',
};

/**
 * Пустой документ с холстом по умолчанию.
 */
export function createEmptyDocument(canvas: Partial<CanvasSettings> = {}): EditorDocument {
    return {
        version: DOCUMENT_VERSION,
        canvas: { ...DEFAULT_CANVAS, ...canvas },
        objects: [],
    };
}

/**
 * Объект сцены со значениями общих свойств по умолчанию.
 */
export function createSceneObject<TData>(
    object: Pick<SceneObject<TData>, 'id' | 'type' | 'data'> & Partial<SceneObjectBase>,
): SceneObject<TData> {
    return {
        id: object.id,
        type: object.type,
        name: object.name ?? object.type,
        x: object.x ?? 0,
        y: object.y ?? 0,
        width: object.width ?? 0,
        height: object.height ?? 0,
        rotation: object.rotation ?? 0,
        opacity: object.opacity ?? 1,
        isVisible: object.isVisible ?? true,
        isLocked: object.isLocked ?? false,
        ...(object.cutouts ? { cutouts: object.cutouts } : {}),
        data: object.data,
    };
}

/**
 * Объект документа по идентификатору или `null`, если такого нет.
 */
export function findObject(document: EditorDocument, id: string): SceneObject | null {
    return document.objects.find((object) => object.id === id) ?? null;
}

/**
 * Место объекта в порядке слоёв или `-1`, если объекта в документе нет.
 */
export function indexOfObject(document: EditorDocument, id: string): number {
    return document.objects.findIndex((object) => object.id === id);
}
