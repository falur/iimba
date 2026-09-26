import type Konva from 'konva';
import type { SceneObjectChanges } from './commands';
import type { SceneObject } from './document';

/**
 * Отрисовка объекта сцены на Konva. Рендерер только отражает объект узлом
 * и сам документ не меняет: документ меняют команды.
 */
export interface SceneObjectRenderer<TData = unknown> {
    /** Создать узел для объекта. */
    create(object: SceneObject<TData>): Konva.Node;
    /** Привести существующий узел к изменившемуся объекту. */
    update(node: Konva.Node, object: SceneObject<TData>): void;
    previewTransform?(node: Konva.Node, object: SceneObject<TData>, mode: 'width' | 'scale'): void;
    transformChanges?(node: Konva.Node, object: SceneObject<TData>): SceneObjectChanges<TData>;
}

/**
 * Тип объекта сцены: как его данные читаются из сохранённого документа,
 * как сохраняются обратно и как рисуются. Ядро о смысле данных не знает —
 * тип приносит плагин.
 */
export interface SceneObjectType<TData = unknown> {
    /** Имя типа в документе. */
    readonly type: string;
    /** Разобрать сохранённые данные; `null` — данные не годятся. */
    parse(data: unknown): TData | null;
    /** Привести данные к виду, пригодному для JSON. */
    serialize(data: TData): unknown;
    /**
     * Сохранять ли пропорции при изменении размера. Их держат изображения:
     * растянутая фотография — это испорченная фотография.
     */
    readonly keepsAspectRatio?: boolean;
    /** Менять ширину с переносом содержимого, сохраняя размер шрифта. */
    readonly resizeMode?: 'reflow';
    readonly renderer: SceneObjectRenderer<TData>;
}

/**
 * Перечень типов объектов сцены. Регистрация возвращает способ отката, поэтому
 * снятый плагин не оставляет за собой типа, который некому нарисовать.
 */
export class SceneObjectTypeRegistry {
    private readonly types = new Map<string, SceneObjectType>();

    /**
     * Зарегистрировать тип. Повторная регистрация того же имени запрещена:
     * два плагина, рисующие один тип по-разному, дали бы разную сцену
     * в зависимости от порядка установки.
     */
    public register(type: SceneObjectType): () => void {
        if (this.types.has(type.type)) {
            throw new Error(`Тип объекта сцены «${type.type}» уже зарегистрирован.`);
        }

        this.types.set(type.type, type);

        return () => {
            if (this.types.get(type.type) === type) {
                this.types.delete(type.type);
            }
        };
    }

    public get(type: string): SceneObjectType | null {
        return this.types.get(type) ?? null;
    }

    public has(type: string): boolean {
        return this.types.has(type);
    }

    /** Имена зарегистрированных типов. */
    public get registered(): readonly string[] {
        return [...this.types.keys()];
    }
}
