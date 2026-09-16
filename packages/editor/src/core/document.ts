/** Идентификатор объекта сцены. */
export type SceneObjectId = string;

/** Размер и фон холста. */
export type CanvasSettings = {
    readonly width: number;
    readonly height: number;
    readonly background: string;
};

/**
 * Объект сцены: общие свойства, которыми владеет ядро, и полезная нагрузка,
 * форму которой объявляет зарегистрировавший тип плагин.
 */
export type SceneObject<TPayload = unknown> = {
    readonly id: SceneObjectId;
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
    readonly payload: TPayload;
};

/**
 * Документ сцены. Порядок объектов в списке — это порядок слоёв:
 * первый объект лежит ниже всех, последний — выше всех.
 */
export type EditorDocument = {
    readonly canvas: CanvasSettings;
    readonly objects: readonly SceneObject[];
};

/** Свойства объекта, которые ядро разрешает менять командой изменения. */
export type SceneObjectChanges = Partial<Omit<SceneObject, 'id' | 'type'>>;

const defaultCanvas: CanvasSettings = {
    width: 1024,
    height: 1024,
    background: '#ffffff',
};

/** Создаёт пустой документ с холстом по умолчанию или с переданным. */
export function createDocument(canvas: Partial<CanvasSettings> = {}): EditorDocument {
    return {
        canvas: { ...defaultCanvas, ...canvas },
        objects: [],
    };
}

/** Находит объект сцены по идентификатору. */
export function findObject(document: EditorDocument, id: SceneObjectId): SceneObject | null {
    return document.objects.find((object) => object.id === id) ?? null;
}

/** Отдаёт порядковый номер объекта в списке слоёв или `-1`, если его нет. */
export function indexOfObject(document: EditorDocument, id: SceneObjectId): number {
    return document.objects.findIndex((object) => object.id === id);
}

/** Заготовка объекта сцены: обязательны тип и нагрузка, остальное имеет умолчание. */
export type SceneObjectDraft<TPayload> = {
    readonly type: string;
    readonly payload: TPayload;
    readonly id?: SceneObjectId;
    readonly name?: string;
    readonly x?: number;
    readonly y?: number;
    readonly width?: number;
    readonly height?: number;
    readonly rotation?: number;
    readonly opacity?: number;
    readonly isVisible?: boolean;
    readonly isLocked?: boolean;
};

/** Собирает объект сцены, подставляя общие умолчания за плагин. */
export function createSceneObject<TPayload>(draft: SceneObjectDraft<TPayload>): SceneObject<TPayload> {
    return {
        id: draft.id ?? crypto.randomUUID(),
        type: draft.type,
        name: draft.name ?? draft.type,
        x: draft.x ?? 0,
        y: draft.y ?? 0,
        width: draft.width ?? 0,
        height: draft.height ?? 0,
        rotation: draft.rotation ?? 0,
        opacity: draft.opacity ?? 1,
        isVisible: draft.isVisible ?? true,
        isLocked: draft.isLocked ?? false,
        payload: draft.payload,
    };
}
