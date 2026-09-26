import type { Point } from '../../core/viewport';
import type { ShapeKind } from './shape-data';
import { usesPoints } from './shape-geometry';

/** Рамка строящейся фигуры и её точки, если вид задан точками. */
export interface ShapeDraft {
    x: number;
    y: number;
    width: number;
    height: number;
    /** Точки в долях рамки: пары `x`, `y` подряд. */
    points: number[];
}

/** Шаг, которым `Shift` держит угол линии. */
const ANGLE_STEP_DEGREES = 15;

/** Короче этой тяги в пикселях сцены фигуры ещё нет. */
const MIN_DRAG_DISTANCE = 1;

/**
 * Выродилась ли тяга. Щелчок без движения оставил бы фигуру нулевого размера:
 * на холсте её не видно и указателем не поймать, а в слоях, истории
 * и сохранённом документе она есть.
 */
export function isDegenerateDrag(anchor: Point, pointer: Point): boolean {
    return Math.hypot(pointer.x - anchor.x, pointer.y - anchor.y) < MIN_DRAG_DISTANCE;
}

/**
 * Фигура по опорному и противоположному углу. `Shift` делает стороны равными,
 * а у линии — угол кратным пятнадцати градусам: разметка чаще идёт по осям
 * и диагоналям, чем по случайному наклону.
 */
export function shapeFromDrag(
    anchor: Point,
    pointer: Point,
    kind: ShapeKind,
    isShiftPressed: boolean,
): ShapeDraft {
    if (usesPoints(kind)) {
        const end = isShiftPressed ? snapAngle(anchor, pointer) : pointer;
        const bounds = boundsOf(anchor, end);

        return {
            ...bounds,
            points: [
                ratio(anchor.x, bounds.x, bounds.width),
                ratio(anchor.y, bounds.y, bounds.height),
                ratio(end.x, bounds.x, bounds.width),
                ratio(end.y, bounds.y, bounds.height),
            ],
        };
    }

    const corner = isShiftPressed ? squareCorner(anchor, pointer) : pointer;

    return { ...boundsOf(anchor, corner), points: [] };
}

/** Рамка по двум углам: порядок углов её не переворачивает. */
function boundsOf(
    anchor: Point,
    corner: Point,
): { x: number; y: number; width: number; height: number } {
    return {
        x: Math.min(anchor.x, corner.x),
        y: Math.min(anchor.y, corner.y),
        width: Math.abs(corner.x - anchor.x),
        height: Math.abs(corner.y - anchor.y),
    };
}

/** Противоположный угол с равными сторонами: направление тяги сохраняется. */
function squareCorner(anchor: Point, pointer: Point): Point {
    const dx = pointer.x - anchor.x;
    const dy = pointer.y - anchor.y;
    const side = Math.max(Math.abs(dx), Math.abs(dy));

    return {
        x: anchor.x + (dx < 0 ? -side : side),
        y: anchor.y + (dy < 0 ? -side : side),
    };
}

/** Конец линии с углом, кратным пятнадцати градусам, при той же длине. */
function snapAngle(anchor: Point, pointer: Point): Point {
    const dx = pointer.x - anchor.x;
    const dy = pointer.y - anchor.y;
    const length = Math.hypot(dx, dy);

    if (length === 0) {
        return { ...pointer };
    }

    const step = (ANGLE_STEP_DEGREES * Math.PI) / 180;
    const angle = Math.round(Math.atan2(dy, dx) / step) * step;

    return { x: anchor.x + Math.cos(angle) * length, y: anchor.y + Math.sin(angle) * length };
}

/** Доля стороны рамки; у выродившейся рамки доля равна нулю. */
function ratio(value: number, origin: number, size: number): number {
    return size === 0 ? 0 : (value - origin) / size;
}
