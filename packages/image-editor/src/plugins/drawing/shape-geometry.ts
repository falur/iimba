import type { Point } from '../../core/viewport';
import type { ShapeKind, ShapeObjectData } from './shape-data';
import { clamp } from './values';

/** Размер рамки, в которой строится фигура. */
export interface ShapeSize {
    width: number;
    height: number;
}

/** Часть пути со своей формой: прямой отрезок, дуга или кубическая кривая. */
export type PathSegment =
    | { readonly type: 'line'; readonly to: Point }
    | {
          readonly type: 'cubic';
          readonly control1: Point;
          readonly control2: Point;
          readonly to: Point;
      }
    | {
          readonly type: 'arc';
          readonly center: Point;
          readonly radius: number;
          readonly startAngle: number;
          readonly endAngle: number;
      };

/**
 * Часть рисунка фигуры. Ломаная описывает и прямые виды, и скруглённые углы,
 * овал остаётся дугой, а путь нужен там, где прямых отрезков не хватает:
 * сердцу и кривой по точкам.
 */
export type ShapePart =
    | {
          readonly type: 'polyline';
          /** Точки в координатах объекта: пары `x`, `y` подряд. */
          readonly points: readonly number[];
          readonly isClosed: boolean;
          /** Радиус скругления углов в пикселях. */
          readonly cornerRadius?: number;
      }
    | {
          readonly type: 'ellipse';
          readonly cx: number;
          readonly cy: number;
          readonly rx: number;
          readonly ry: number;
      }
    | {
          readonly type: 'path';
          readonly start: Point;
          readonly segments: readonly PathSegment[];
          readonly isClosed: boolean;
      };

/** Рисунок фигуры целиком: сетка и стрелка состоят из нескольких частей. */
export interface ShapeGeometry {
    readonly parts: readonly ShapePart[];
    /** Заливается ли рисунок: у линии, стрелки и кривой заливки нет. */
    readonly isFilled: boolean;
}

/** Отношение внутреннего радиуса звезды к внешнему. */
const STAR_INNER_RATIO = 0.5;

/** Наконечник стрелки: доля длины оси и угол отхода крыльев от неё. */
const ARROW_HEAD_RATIO = 0.25;
const ARROW_HEAD_DEGREES = 30;

/** Рисунок фигуры в рамке заданного размера. */
export function shapeGeometry(data: ShapeObjectData, width: number, height: number): ShapeGeometry {
    const size: ShapeSize = { width: Math.max(width, 0), height: Math.max(height, 0) };

    switch (data.kind) {
        case 'line':
            return {
                parts: [{ type: 'polyline', points: axisPoints(data, size), isClosed: false }],
                isFilled: false,
            };
        case 'arrow':
            return { parts: arrowParts(axisPoints(data, size)), isFilled: false };
        case 'curve':
            return { parts: [curvePart(data, size)], isFilled: false };
        case 'rectangle':
            return {
                parts: [
                    {
                        type: 'polyline',
                        points: [0, 0, size.width, 0, size.width, size.height, 0, size.height],
                        isClosed: true,
                        cornerRadius: cornerRadiusOf(data.cornerRadius, size),
                    },
                ],
                isFilled: true,
            };
        case 'ellipse':
            return {
                parts: [
                    {
                        type: 'ellipse',
                        cx: size.width / 2,
                        cy: size.height / 2,
                        rx: size.width / 2,
                        ry: size.height / 2,
                    },
                ],
                isFilled: true,
            };
        case 'triangle':
            return {
                parts: [
                    {
                        type: 'polyline',
                        points: [size.width / 2, 0, size.width, size.height, 0, size.height],
                        isClosed: true,
                    },
                ],
                isFilled: true,
            };
        case 'polygon':
            return {
                parts: [
                    { type: 'polyline', points: polygonPoints(data.sides, size), isClosed: true },
                ],
                isFilled: true,
            };
        case 'star':
            return {
                parts: [{ type: 'polyline', points: starPoints(data.rays, size), isClosed: true }],
                isFilled: true,
            };
        case 'grid':
            return { parts: gridParts(data.rows, data.columns, size), isFilled: true };
        case 'callout':
            return {
                parts: [
                    {
                        type: 'polyline',
                        points: calloutPoints(size),
                        isClosed: true,
                        cornerRadius: cornerRadiusOf(data.cornerRadius, size),
                    },
                ],
                isFilled: true,
            };
        case 'cross':
            return {
                parts: [{ type: 'polyline', points: crossPoints(size), isClosed: true }],
                isFilled: true,
            };
        case 'check':
            return {
                parts: [{ type: 'polyline', points: checkPoints(size), isClosed: false }],
                isFilled: true,
            };
        case 'heart':
            return { parts: [heartPart(size)], isFilled: true };
    }
}

/** Скругление в пикселях: доля половины меньшей стороны рамки. */
export function cornerRadiusOf(cornerRadius: number, size: ShapeSize): number {
    return (clamp(cornerRadius, 0, 100) / 100) * (Math.min(size.width, size.height) / 2);
}

/**
 * Радиус, с которым дуга помещается в угол между двумя сторонами. Скругление
 * задаётся рамкой целиком, а стороны контура бывают куда короче её — у хвоста
 * выноски вдвое короче. Дуга, не уместившаяся в свои стороны, уводит контур
 * далеко за рамку, поэтому радиус зажимается тем, что до середин сторон дуга
 * не дотягивается: для прямого угла это ровно половина более короткой стороны.
 */
export function fittingCornerRadius(
    previous: Point,
    corner: Point,
    next: Point,
    radius: number,
): number {
    const back = { x: previous.x - corner.x, y: previous.y - corner.y };
    const forward = { x: next.x - corner.x, y: next.y - corner.y };
    const backLength = Math.hypot(back.x, back.y);
    const forwardLength = Math.hypot(forward.x, forward.y);

    if (backLength === 0 || forwardLength === 0) {
        return 0;
    }

    const cosine = (back.x * forward.x + back.y * forward.y) / (backLength * forwardLength);
    const sine = Math.abs(back.x * forward.y - back.y * forward.x) / (backLength * forwardLength);

    // Стороны лежат на одной прямой: угла нет и скруглять нечего.
    if (sine === 0) {
        return cosine > 0 ? 0 : radius;
    }

    // Точка касания дуги отстоит от угла на `radius / tan(угол / 2)`,
    // а дальше середины стороны ей уходить нельзя.
    const tangentOfHalf = sine / (1 + cosine);

    return Math.min(radius, (Math.min(backLength, forwardLength) / 2) * tangentOfHalf);
}

/**
 * Ось линии и стрелки. Точки хранятся долями рамки, поэтому линия, проведённая
 * справа налево, остаётся собой и после переноса, поворота и масштабирования.
 */
function axisPoints(data: ShapeObjectData, size: ShapeSize): readonly number[] {
    if (data.points.length < 4) {
        return [0, 0, size.width, size.height];
    }

    return scalePoints(data.points, size);
}

/** Точки из долей рамки в координаты объекта. */
function scalePoints(points: readonly number[], size: ShapeSize): number[] {
    return points.map((part, index) => (index % 2 === 0 ? part * size.width : part * size.height));
}

/** Стрелка: ось и наконечник из двух отрезков под углом к ней. */
function arrowParts(axis: readonly number[]): ShapePart[] {
    const from: Point = { x: axis[0] ?? 0, y: axis[1] ?? 0 };
    const to: Point = { x: axis[2] ?? 0, y: axis[3] ?? 0 };
    const length = Math.hypot(to.x - from.x, to.y - from.y);
    const parts: ShapePart[] = [{ type: 'polyline', points: [...axis], isClosed: false }];

    if (length === 0) {
        return parts;
    }

    const back = Math.atan2(from.y - to.y, from.x - to.x);
    const spread = (ARROW_HEAD_DEGREES * Math.PI) / 180;
    const wing = length * ARROW_HEAD_RATIO;
    const left = {
        x: to.x + Math.cos(back - spread) * wing,
        y: to.y + Math.sin(back - spread) * wing,
    };
    const right = {
        x: to.x + Math.cos(back + spread) * wing,
        y: to.y + Math.sin(back + spread) * wing,
    };

    parts.push({
        type: 'polyline',
        points: [left.x, left.y, to.x, to.y, right.x, right.y],
        isClosed: false,
    });

    return parts;
}

/**
 * Правильный многоугольник, вписанный в рамку первой вершиной вверх
 * на её вертикальной оси симметрии.
 */
function polygonPoints(sides: number, size: ShapeSize): number[] {
    return ringPoints(Math.max(Math.round(sides), 3), size, () => 1);
}

/**
 * Звезда: внешние вершины по рамке, внутренние — вполовину ближе к середине.
 * Первая вершина, как и у многоугольника, смотрит вверх.
 */
function starPoints(rays: number, size: ShapeSize): number[] {
    const count = Math.max(Math.round(rays), 3);

    return ringPoints(count * 2, size, (index) => (index % 2 === 0 ? 1 : STAR_INNER_RATIO));
}

/** Точки по эллипсу рамки: первая вершина вверху, дальше по часовой стрелке. */
function ringPoints(
    count: number,
    size: ShapeSize,
    radiusRatio: (index: number) => number,
): number[] {
    const cx = size.width / 2;
    const cy = size.height / 2;
    const points: number[] = [];

    for (let index = 0; index < count; index += 1) {
        const angle = -Math.PI / 2 + (index * 2 * Math.PI) / count;
        const ratio = radiusRatio(index);

        points.push(cx + cx * ratio * Math.cos(angle), cy + cy * ratio * Math.sin(angle));
    }

    return points;
}

/** Сетка-решётка: рамка и внутренние линии между её ячейками. */
function gridParts(rows: number, columns: number, size: ShapeSize): ShapePart[] {
    const rowCount = Math.max(Math.round(rows), 1);
    const columnCount = Math.max(Math.round(columns), 1);
    const parts: ShapePart[] = [
        {
            type: 'polyline',
            points: [0, 0, size.width, 0, size.width, size.height, 0, size.height],
            isClosed: true,
        },
    ];

    for (let row = 1; row < rowCount; row += 1) {
        const y = (size.height * row) / rowCount;

        parts.push({ type: 'polyline', points: [0, y, size.width, y], isClosed: false });
    }

    for (let column = 1; column < columnCount; column += 1) {
        const x = (size.width * column) / columnCount;

        parts.push({ type: 'polyline', points: [x, 0, x, size.height], isClosed: false });
    }

    return parts;
}

/**
 * Выноска-облачко: прямоугольник в 0,8 высоты рамки и хвост от его низа
 * к точке (0,3; 1). Контур один, поэтому скругление ложится на все углы,
 * а заливка не перечёркивает основание хвоста.
 */
function calloutPoints(size: ShapeSize): number[] {
    const bottom = size.height * 0.8;

    return [
        0,
        0,
        size.width,
        0,
        size.width,
        bottom,
        size.width * 0.42,
        bottom,
        size.width * 0.3,
        size.height,
        size.width * 0.22,
        bottom,
        0,
        bottom,
    ];
}

/** Крест: две полосы в треть рамки по её осям симметрии. */
function crossPoints(size: ShapeSize): number[] {
    const left = size.width / 3;
    const right = (size.width * 2) / 3;
    const top = size.height / 3;
    const bottom = (size.height * 2) / 3;

    return [
        left,
        0,
        right,
        0,
        right,
        top,
        size.width,
        top,
        size.width,
        bottom,
        right,
        bottom,
        right,
        size.height,
        left,
        size.height,
        left,
        bottom,
        0,
        bottom,
        0,
        top,
        left,
        top,
    ];
}

/** Галочка: ломаная (0; 0,55) → (0,4; 1) → (1; 0). */
function checkPoints(size: ShapeSize): number[] {
    return [0, size.height * 0.55, size.width * 0.4, size.height, size.width, 0];
}

/**
 * Сердце: две полуокружности радиусом в четверть ширины сводятся кубическими
 * кривыми в нижнюю точку (0,5; 1). Радиус задан шириной, поэтому у вытянутой
 * рамки сердце тянется вниз, а не раздувается вбок.
 */
function heartPart(size: ShapeSize): ShapePart {
    const radius = size.width * 0.25;
    const lobeY = size.height * 0.3;
    const bottom: Point = { x: size.width * 0.5, y: size.height };
    const left: Point = { x: 0, y: lobeY };
    const right: Point = { x: size.width, y: lobeY };

    return {
        type: 'path',
        start: left,
        segments: [
            {
                type: 'arc',
                center: { x: size.width * 0.25, y: lobeY },
                radius,
                startAngle: Math.PI,
                endAngle: 0,
            },
            {
                type: 'arc',
                center: { x: size.width * 0.75, y: lobeY },
                radius,
                startAngle: Math.PI,
                endAngle: 0,
            },
            {
                type: 'cubic',
                control1: { x: right.x, y: lobeY + (bottom.y - lobeY) * 0.5 },
                control2: { x: bottom.x + (right.x - bottom.x) * 0.4, y: bottom.y },
                to: bottom,
            },
            {
                type: 'cubic',
                control1: { x: bottom.x - (bottom.x - left.x) * 0.4, y: bottom.y },
                control2: { x: left.x, y: lobeY + (bottom.y - lobeY) * 0.5 },
                to: left,
            },
        ],
        isClosed: true,
    };
}

/**
 * Кривая по поставленным точкам, сглаженная сплайном Катмулла — Рома: ломаная
 * из тех же точек выдавала бы каждый щелчок изломом.
 */
function curvePart(data: ShapeObjectData, size: ShapeSize): ShapePart {
    const points = toPointList(scalePoints(data.points, size));
    const start = points[0] ?? { x: 0, y: 0 };

    return { type: 'path', start, segments: smoothSegments(points), isClosed: false };
}

/** Кубические сегменты сплайна Катмулла — Рома по опорным точкам. */
function smoothSegments(points: readonly Point[]): PathSegment[] {
    if (points.length < 3) {
        const last = points[points.length - 1];

        return last === undefined ? [] : [{ type: 'line', to: last }];
    }

    const segments: PathSegment[] = [];

    for (let index = 0; index + 1 < points.length; index += 1) {
        const previous = points[Math.max(index - 1, 0)];
        const current = points[index];
        const next = points[index + 1];
        const following = points[Math.min(index + 2, points.length - 1)];

        if (
            previous === undefined ||
            current === undefined ||
            next === undefined ||
            following === undefined
        ) {
            continue;
        }

        segments.push({
            type: 'cubic',
            control1: {
                x: current.x + (next.x - previous.x) / 6,
                y: current.y + (next.y - previous.y) / 6,
            },
            control2: {
                x: next.x - (following.x - current.x) / 6,
                y: next.y - (following.y - current.y) / 6,
            },
            to: next,
        });
    }

    return segments;
}

/** Список координат обратно точками. */
function toPointList(points: readonly number[]): Point[] {
    const result: Point[] = [];

    for (let index = 0; index + 1 < points.length; index += 2) {
        result.push({ x: points[index] ?? 0, y: points[index + 1] ?? 0 });
    }

    return result;
}

/** Виды, которые строятся точками, а не одной рамкой. */
export function usesPoints(kind: ShapeKind): boolean {
    return kind === 'line' || kind === 'arrow' || kind === 'curve';
}

/** Вид, который ведут щелчками, а не протягиванием рамки. */
export function isDrawnByClicks(kind: ShapeKind): boolean {
    return kind === 'curve';
}
