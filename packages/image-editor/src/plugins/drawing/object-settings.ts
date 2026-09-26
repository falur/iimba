import type { SceneObjectChanges } from '../../core/commands';
import type { SceneObject } from '../../core/document';
import type { DrawingSettingKey } from './settings';
import { visibleSettingKeys } from './settings';
import type { ShapeObjectData } from './shape-data';
import {
    MAX_GRID_LINES,
    MAX_SHAPE_SIDES,
    MIN_GRID_LINES,
    MIN_SHAPE_SIDES,
    SHAPE_OBJECT_TYPE,
    isShapeKind,
} from './shape-data';
import type { StrokeObjectData } from './stroke-data';
import {
    MAX_STROKE_WIDTH,
    MIN_STROKE_WIDTH,
    STROKE_OBJECT_TYPE,
    opacityFromTransparency,
    transparencyFromOpacity,
} from './stroke-data';
import { BRUSH_TOOL_ID, SHAPE_TOOL_ID } from './tool-ids';
import { boundedInteger, boundedNumber } from './values';

/** Значение настройки оформления: цвет, число или отсутствие заливки. */
export type DrawingSettingValue = string | number | null;

/**
 * Свойства штриха, которые правятся после создания. Сглаживание руки к ним
 * не относится: оно сглаживало ввод, а у готового штриха точки уже свои.
 */
const STROKE_TOOLBAR_KEYS: readonly DrawingSettingKey[] = visibleSettingKeys(BRUSH_TOOL_ID).filter(
    (key) => key !== 'smoothing',
);

/**
 * Свойства, которые тулбар показывает у выделенного объекта. Они те же, что
 * и в панели вкладки: оба места меняют одно и то же оформление.
 */
export function objectSettingKeys(object: SceneObject): readonly DrawingSettingKey[] {
    if (object.type === STROKE_OBJECT_TYPE) {
        return STROKE_TOOLBAR_KEYS;
    }

    if (object.type === SHAPE_OBJECT_TYPE) {
        const kind = shapeDataOf(object)?.kind;

        return isShapeKind(kind) ? visibleSettingKeys(SHAPE_TOOL_ID, kind) : [];
    }

    return [];
}

/** Текущее значение свойства у объекта; `null` — заливки нет. */
export function readObjectSetting(
    object: SceneObject,
    key: DrawingSettingKey,
): DrawingSettingValue {
    if (key === 'transparency') {
        return transparencyFromOpacity(object.opacity);
    }

    const stroke = strokeDataOf(object);

    if (stroke !== null) {
        switch (key) {
            case 'strokeColor':
                return stroke.color;
            case 'strokeWidth':
                return stroke.width;
            case 'softness':
                return stroke.softness;
            case 'lineStyle':
                return stroke.lineStyle;
            default:
                return null;
        }
    }

    const shape = shapeDataOf(object);

    if (shape === null) {
        return null;
    }

    switch (key) {
        case 'strokeColor':
            return shape.strokeColor;
        case 'strokeWidth':
            return shape.strokeWidth;
        case 'lineStyle':
            return shape.lineStyle;
        case 'fillColor':
            return shape.fillColor;
        case 'sides':
            return shape.sides;
        case 'rays':
            return shape.rays;
        case 'cornerRadius':
            return shape.cornerRadius;
        case 'rows':
            return shape.rows;
        case 'columns':
            return shape.columns;
        default:
            return null;
    }
}

/**
 * Изменение объекта при правке одного свойства оформления. Прозрачность
 * ложится на непрозрачность объекта сцены, остальное — в данные его типа.
 */
export function changeObjectSetting(
    object: SceneObject,
    key: DrawingSettingKey,
    value: DrawingSettingValue,
): SceneObjectChanges {
    if (key === 'transparency') {
        return { opacity: opacityFromTransparency(Number(value)) };
    }

    const stroke = strokeDataOf(object);

    if (stroke !== null) {
        return { data: { ...stroke, ...strokeChange(stroke, key, value) } };
    }

    const shape = shapeDataOf(object);

    if (shape === null) {
        return {};
    }

    return { data: { ...shape, ...shapeChange(shape, key, value) } };
}

/**
 * Поле штриха, которое меняет эта настройка. Числа зажимаются в свои пределы
 * теми же помощниками, что и разбор сохранённого документа: поле ввода отдаёт
 * набранное руками значение как есть, а нечисловое оставляет прежнее.
 */
function strokeChange(
    stroke: StrokeObjectData,
    key: DrawingSettingKey,
    value: DrawingSettingValue,
): Partial<StrokeObjectData> {
    switch (key) {
        case 'strokeColor':
            return { color: String(value) };
        case 'strokeWidth':
            return {
                width: boundedNumber(value, stroke.width, MIN_STROKE_WIDTH, MAX_STROKE_WIDTH),
            };
        case 'softness':
            return { softness: boundedNumber(value, stroke.softness, 0, 100) };
        case 'lineStyle':
            return { lineStyle: String(value) as StrokeObjectData['lineStyle'] };
        default:
            return {};
    }
}

/** Поле фигуры, которое меняет эта настройка; числа так же зажимаются. */
function shapeChange(
    shape: ShapeObjectData,
    key: DrawingSettingKey,
    value: DrawingSettingValue,
): Partial<ShapeObjectData> {
    switch (key) {
        case 'strokeColor':
            return { strokeColor: String(value) };
        case 'strokeWidth':
            return {
                strokeWidth: boundedNumber(
                    value,
                    shape.strokeWidth,
                    MIN_STROKE_WIDTH,
                    MAX_STROKE_WIDTH,
                ),
            };
        case 'lineStyle':
            return { lineStyle: String(value) as ShapeObjectData['lineStyle'] };
        case 'fillColor':
            return { fillColor: value === null ? null : String(value) };
        case 'sides':
            return {
                sides: boundedInteger(value, shape.sides, MIN_SHAPE_SIDES, MAX_SHAPE_SIDES),
            };
        case 'rays':
            return { rays: boundedInteger(value, shape.rays, MIN_SHAPE_SIDES, MAX_SHAPE_SIDES) };
        case 'cornerRadius':
            return { cornerRadius: boundedNumber(value, shape.cornerRadius, 0, 100) };
        case 'rows':
            return { rows: boundedInteger(value, shape.rows, MIN_GRID_LINES, MAX_GRID_LINES) };
        case 'columns':
            return {
                columns: boundedInteger(value, shape.columns, MIN_GRID_LINES, MAX_GRID_LINES),
            };
        default:
            return {};
    }
}

function strokeDataOf(object: SceneObject): StrokeObjectData | null {
    return object.type === STROKE_OBJECT_TYPE ? (object.data as StrokeObjectData) : null;
}

function shapeDataOf(object: SceneObject): ShapeObjectData | null {
    return object.type === SHAPE_OBJECT_TYPE ? (object.data as ShapeObjectData) : null;
}
