import type { Point } from '../../core/viewport';
import type { ShapeDraft } from './shape-draft';

/** Наименьший порог замыкания кривой в пикселях сцены. */
const MIN_CLOSE_THRESHOLD = 8;

/**
 * Рамка кривой и её точки в долях рамки. Кривая растёт щелчками, поэтому рамка
 * пересчитывается на каждой новой точке, а доли остаются теми же при переносе,
 * повороте и масштабировании.
 */
export function curveFromPoints(points: readonly Point[]): ShapeDraft {
    if (points.length === 0) {
        return { x: 0, y: 0, width: 0, height: 0, points: [] };
    }

    const xs = points.map((point) => point.x);
    const ys = points.map((point) => point.y);
    const x = Math.min(...xs);
    const y = Math.min(...ys);
    const width = Math.max(...xs) - x;
    const height = Math.max(...ys) - y;

    return {
        x,
        y,
        width,
        height,
        points: points.flatMap((point) => [
            width === 0 ? 0 : (point.x - x) / width,
            height === 0 ? 0 : (point.y - y) / height,
        ]),
    };
}

/**
 * Замыкает ли щелчок кривую: он попал по её первой точке. Порог берётся
 * от толщины обводки, но не меньше своего предела — тонкую линию иначе
 * пришлось бы догонять пикселем.
 */
export function closesCurve(
    points: readonly Point[],
    pointer: Point,
    strokeWidth: number,
): boolean {
    const first = points[0];

    if (first === undefined || points.length < 2) {
        return false;
    }

    return Math.hypot(pointer.x - first.x, pointer.y - first.y) <= closeThreshold(strokeWidth);
}

/** Насколько близко к первой точке нужно щёлкнуть, чтобы завершить кривую. */
export function closeThreshold(strokeWidth: number): number {
    return Math.max(strokeWidth, MIN_CLOSE_THRESHOLD);
}
