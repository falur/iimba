import type { SceneObject, SceneObjectBase } from '../../core/document';
import type { Point } from '../../core/viewport';
import { distanceToSegment, unflattenPoints } from './geometry';
import { SHAPE_OBJECT_TYPE } from './shape-data';
import type { StrokeObjectData } from './stroke-data';
import { STROKE_OBJECT_TYPE } from './stroke-data';

/**
 * Что стирает ластик: только нарисованное этой вкладкой. Изображения, надписи
 * и прочие объекты он не трогает — их удаляют обычными средствами слоёв.
 */
export const ERASABLE_OBJECT_TYPES: readonly string[] = [STROKE_OBJECT_TYPE, SHAPE_OBJECT_TYPE];

/**
 * Объекты, которых коснулся круг ластика, в порядке слоёв. Заблокированные
 * и скрытые объекты ластик не стирает: их не видно или их держат нарочно.
 */
export function objectsUnderEraser(
    objects: readonly SceneObject[],
    center: Point,
    radius: number,
): string[] {
    return objects
        .filter((object) => isErasable(object) && touchesObject(object, center, radius))
        .map((object) => object.id);
}

/** Стираемый ли это объект: свой по типу, видимый и незаблокированный. */
export function isErasable(object: SceneObject): boolean {
    return (
        ERASABLE_OBJECT_TYPES.includes(object.type) && object.isVisible === true && !object.isLocked
    );
}

/** Задел ли круг ластика сам рисунок объекта, а не только его рамку. */
function touchesObject(object: SceneObject, center: Point, radius: number): boolean {
    const local = toLocalPoint(object, center);
    const stroke = strokeDataOf(object);

    if (stroke !== null) {
        return touchesStroke(stroke, local, radius);
    }

    return distanceToRect(local, object.width, object.height) <= radius;
}

/** Круг ластика задел ломаную, если дотянулся до неё с учётом её толщины. */
function touchesStroke(data: StrokeObjectData, local: Point, radius: number): boolean {
    const points = unflattenPoints(data.points);
    const reach = radius + data.width / 2;
    const first = points[0];

    if (first === undefined) {
        return false;
    }

    if (points.length === 1) {
        return Math.hypot(local.x - first.x, local.y - first.y) <= reach;
    }

    return points.some((point, index) => {
        const next = points[index + 1];

        return next !== undefined && distanceToSegment(local, point, next) <= reach;
    });
}

/** Точка сцены в собственных координатах объекта: поворот объекта снимается. */
function toLocalPoint(object: SceneObjectBase, point: Point): Point {
    const dx = point.x - object.x;
    const dy = point.y - object.y;
    const angle = (-object.rotation * Math.PI) / 180;
    const cos = Math.cos(angle);
    const sin = Math.sin(angle);

    return { x: dx * cos - dy * sin, y: dx * sin + dy * cos };
}

/** Расстояние от точки до прямоугольника объекта; внутри него — ноль. */
function distanceToRect(point: Point, width: number, height: number): number {
    return Math.hypot(
        Math.max(-point.x, 0, point.x - width),
        Math.max(-point.y, 0, point.y - height),
    );
}

/** Данные штриха, если объект им и является. */
function strokeDataOf(object: SceneObject): StrokeObjectData | null {
    if (object.type !== STROKE_OBJECT_TYPE) {
        return null;
    }

    const data = object.data as Partial<StrokeObjectData> | null;

    if (data === null || typeof data !== 'object' || !Array.isArray(data.points)) {
        return null;
    }

    return {
        points: data.points,
        color: typeof data.color === 'string' ? data.color : '#000000',
        width: typeof data.width === 'number' ? data.width : 0,
        softness: typeof data.softness === 'number' ? data.softness : 0,
        lineStyle: data.lineStyle ?? 'solid',
    };
}
