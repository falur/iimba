import type { LineStyle } from './line-style';
import { parseLineStyle } from './line-style';
import { MAX_STROKE_WIDTH, MIN_STROKE_WIDTH } from './stroke-data';
import { boundedInteger, boundedNumber, parseColor } from './values';

/** Имя типа объекта сцены, которым ложится фигура. */
export const SHAPE_OBJECT_TYPE = 'shape';

/** Виды фигур: все строятся рамкой, кроме кривой — её ведут точками. */
export type ShapeKind =
    | 'line'
    | 'arrow'
    | 'rectangle'
    | 'ellipse'
    | 'triangle'
    | 'polygon'
    | 'star'
    | 'curve'
    | 'grid'
    | 'callout'
    | 'cross'
    | 'check'
    | 'heart';

/** Виды в порядке показа в сетке вкладки. */
export const SHAPE_KINDS: readonly ShapeKind[] = [
    'line',
    'arrow',
    'rectangle',
    'ellipse',
    'triangle',
    'polygon',
    'star',
    'curve',
    'grid',
    'callout',
    'cross',
    'check',
    'heart',
];

/** Подписи видов для кнопок, подсказок и экранного диктора. */
export const SHAPE_KIND_LABELS: Readonly<Record<ShapeKind, string>> = {
    line: 'Линия',
    arrow: 'Стрелка',
    rectangle: 'Прямоугольник',
    ellipse: 'Овал',
    triangle: 'Треугольник',
    polygon: 'Многоугольник',
    star: 'Звезда',
    curve: 'Кривая по точкам',
    grid: 'Сетка',
    callout: 'Выноска',
    cross: 'Крест',
    check: 'Галочка',
    heart: 'Сердце',
};

/** Имя новой фигуры в списке слоёв. */
export const SHAPE_LAYER_NAME = 'Фигура';

/** Пределы настроек вида: за ними фигура перестаёт различаться. */
export const MIN_SHAPE_SIDES = 3;
export const MAX_SHAPE_SIDES = 12;
export const MIN_GRID_LINES = 1;
export const MAX_GRID_LINES = 20;

/** Виды, которые рисуются линией и заливки не имеют. */
const UNFILLED_KINDS: readonly ShapeKind[] = ['line', 'arrow', 'curve'];

/**
 * Фигура на сцене. Прозрачность, положение, размер и поворот лежат в общих
 * свойствах объекта сцены и здесь не дублируются, а параметры вида хранятся
 * все сразу: смена вида не должна терять уже выбранное число сторон или лучей.
 */
export interface ShapeObjectData {
    kind: ShapeKind;
    strokeColor: string;
    strokeWidth: number;
    lineStyle: LineStyle;
    /** Цвет заливки; `null` — без заливки. */
    fillColor: string | null;
    /** Число сторон многоугольника, 3–12. */
    sides: number;
    /** Число лучей звезды, 3–12. */
    rays: number;
    /** Скругление углов в долях половины меньшей стороны, 0–100. */
    cornerRadius: number;
    /** Строки сетки, 1–20. */
    rows: number;
    /** Столбцы сетки, 1–20. */
    columns: number;
    /** Точки линии, стрелки и кривой в долях рамки: пары `x`, `y` подряд. */
    points: number[];
}

/** Фигура с оформлением по умолчанию. */
export const DEFAULT_SHAPE_DATA: Readonly<ShapeObjectData> = {
    kind: 'rectangle',
    strokeColor: '#000000',
    strokeWidth: 8,
    lineStyle: 'solid',
    fillColor: null,
    sides: 5,
    rays: 5,
    cornerRadius: 0,
    rows: 3,
    columns: 3,
    points: [],
};

export function isShapeKind(value: unknown): value is ShapeKind {
    return typeof value === 'string' && SHAPE_KINDS.includes(value as ShapeKind);
}

/** Имеет ли вид заливку: линия рисуется одной обводкой. */
export function hasFill(kind: ShapeKind): boolean {
    return !UNFILLED_KINDS.includes(kind);
}

/**
 * Разобрать сохранённую фигуру. Неизвестный вид рисовать нечем, поэтому такой
 * объект отбрасывается целиком; параметры вне пределов зажимаются в них.
 */
export function parseShapeData(data: unknown): ShapeObjectData | null {
    if (typeof data !== 'object' || data === null) {
        return null;
    }

    const value = data as Partial<ShapeObjectData>;

    if (!isShapeKind(value.kind)) {
        return null;
    }

    return {
        kind: value.kind,
        strokeColor: parseColor(value.strokeColor, DEFAULT_SHAPE_DATA.strokeColor),
        strokeWidth: boundedNumber(
            value.strokeWidth,
            DEFAULT_SHAPE_DATA.strokeWidth,
            MIN_STROKE_WIDTH,
            MAX_STROKE_WIDTH,
        ),
        lineStyle: parseLineStyle(value.lineStyle),
        fillColor:
            typeof value.fillColor === 'string' ? parseColor(value.fillColor, '#ffffff') : null,
        sides: boundedInteger(
            value.sides,
            DEFAULT_SHAPE_DATA.sides,
            MIN_SHAPE_SIDES,
            MAX_SHAPE_SIDES,
        ),
        rays: boundedInteger(value.rays, DEFAULT_SHAPE_DATA.rays, MIN_SHAPE_SIDES, MAX_SHAPE_SIDES),
        cornerRadius: boundedNumber(value.cornerRadius, DEFAULT_SHAPE_DATA.cornerRadius, 0, 100),
        rows: boundedInteger(value.rows, DEFAULT_SHAPE_DATA.rows, MIN_GRID_LINES, MAX_GRID_LINES),
        columns: boundedInteger(
            value.columns,
            DEFAULT_SHAPE_DATA.columns,
            MIN_GRID_LINES,
            MAX_GRID_LINES,
        ),
        points: parsePoints(value.points),
    };
}

/** Привести фигуру к виду, пригодному для JSON. */
export function serializeShapeData(data: ShapeObjectData): unknown {
    return { ...data, points: [...data.points] };
}

/** Точки в долях рамки; испорченный список означает фигуру без своих точек. */
function parsePoints(value: unknown): number[] {
    if (!Array.isArray(value) || value.length % 2 !== 0) {
        return [];
    }

    return value.every((point) => typeof point === 'number' && Number.isFinite(point))
        ? [...value]
        : [];
}
