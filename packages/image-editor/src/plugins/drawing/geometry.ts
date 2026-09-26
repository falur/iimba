import type { Point } from '../../core/viewport';
import { clamp } from './values';

/** Границы ломаной и её точки, приведённые к левому верхнему углу. */
export interface NormalizedStroke {
    x: number;
    y: number;
    width: number;
    height: number;
    /** Точки в локальных координатах объекта: пары `x`, `y` подряд. */
    points: number[];
}

/**
 * Сглаживание руки: новая точка идёт долей пути от предыдущей к указателю.
 * Ноль на шкале оставляет точку как есть, сотня тянет линию за указателем
 * десятой долей пути — дрожание руки в неё почти не попадает.
 */
export function smoothPoint(previous: Point, pointer: Point, smoothing: number): Point {
    const factor = 1 - 0.9 * (clamp(smoothing, 0, 100) / 100);

    return {
        x: previous.x + (pointer.x - previous.x) * factor,
        y: previous.y + (pointer.y - previous.y) * factor,
    };
}

/**
 * Упрощение ломаной Рамером — Дугласом — Пойкером: точки, отстоящие от хорды
 * меньше чем на допуск, из штриха уходят. Ведённый рукой штрих приносит точку
 * на каждое движение указателя, и без упрощения документ хранил бы тысячи
 * неразличимых глазом точек.
 */
export function simplifyPoints(points: readonly Point[], tolerance: number): Point[] {
    if (points.length <= 2 || tolerance <= 0) {
        return [...points];
    }

    const first = points[0];
    const last = points[points.length - 1];

    if (first === undefined || last === undefined) {
        return [...points];
    }

    let farthest = 0;
    let distance = 0;

    for (let index = 1; index < points.length - 1; index += 1) {
        const point = points[index];

        if (point === undefined) {
            continue;
        }

        const current = distanceToSegment(point, first, last);

        if (current > distance) {
            distance = current;
            farthest = index;
        }
    }

    if (distance <= tolerance) {
        return [first, last];
    }

    const head = simplifyPoints(points.slice(0, farthest + 1), tolerance);
    const tail = simplifyPoints(points.slice(farthest), tolerance);

    return [...head.slice(0, -1), ...tail];
}

/**
 * Границы ломаной и её точки в локальных координатах объекта: документ хранит
 * положение объекта отдельно от его формы, поэтому точки не зависят от того,
 * куда объект потом переставят.
 */
export function normalizeStrokePoints(points: readonly Point[]): NormalizedStroke {
    if (points.length === 0) {
        return { x: 0, y: 0, width: 0, height: 0, points: [] };
    }

    const xs = points.map((point) => point.x);
    const ys = points.map((point) => point.y);
    const x = Math.min(...xs);
    const y = Math.min(...ys);

    return {
        x,
        y,
        width: Math.max(...xs) - x,
        height: Math.max(...ys) - y,
        points: flattenPoints(points.map((point) => ({ x: point.x - x, y: point.y - y }))),
    };
}

/** Точки одним списком координат: именно так их принимает холст. */
export function flattenPoints(points: readonly Point[]): number[] {
    return points.flatMap((point) => [point.x, point.y]);
}

/** Точки обратно парами; нечётный хвост отбрасывается. */
export function unflattenPoints(points: readonly number[]): Point[] {
    const result: Point[] = [];

    for (let index = 0; index + 1 < points.length; index += 2) {
        result.push({ x: points[index] ?? 0, y: points[index + 1] ?? 0 });
    }

    return result;
}

/** Расстояние от точки до отрезка; выродившийся отрезок считается точкой. */
export function distanceToSegment(point: Point, start: Point, end: Point): number {
    const dx = end.x - start.x;
    const dy = end.y - start.y;
    const lengthSquared = dx * dx + dy * dy;

    if (lengthSquared === 0) {
        return Math.hypot(point.x - start.x, point.y - start.y);
    }

    const position = clamp(
        ((point.x - start.x) * dx + (point.y - start.y) * dy) / lengthSquared,
        0,
        1,
    );

    return Math.hypot(point.x - (start.x + position * dx), point.y - (start.y + position * dy));
}
