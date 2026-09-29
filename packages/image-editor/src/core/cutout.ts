import type { Point } from './viewport';
import type { SceneObject } from './document';

export type CutoutShape = 'rectangle' | 'ellipse' | 'lasso';
export type CutoutRegion = readonly Point[];

/** Поворот контура вокруг его центра; исходные точки не меняются. */
export function rotateCutout(points: CutoutRegion, center: Point, radians: number): Point[] {
    const cos = Math.cos(radians);
    const sin = Math.sin(radians);
    return points.map((point) => ({
        x: center.x + (point.x - center.x) * cos - (point.y - center.y) * sin,
        y: center.y + (point.x - center.x) * sin + (point.y - center.y) * cos,
    }));
}

/** Точки области в координатах холста. Shift делает прямоугольник квадратом, эллипс кругом. */
export function cutoutOutline(
    shape: CutoutShape,
    start: Point,
    end: Point,
    square = false,
): Point[] {
    let dx = end.x - start.x;
    let dy = end.y - start.y;
    if (square) {
        const side = Math.max(Math.abs(dx), Math.abs(dy));
        dx = (dx < 0 ? -1 : 1) * side;
        dy = (dy < 0 ? -1 : 1) * side;
    }
    if (shape === 'ellipse') {
        return Array.from({ length: 96 }, (_, index) => {
            const angle = (index / 96) * Math.PI * 2;
            return {
                x: start.x + dx / 2 + (Math.cos(angle) * dx) / 2,
                y: start.y + dy / 2 + (Math.sin(angle) * dy) / 2,
            };
        });
    }
    return [
        start,
        { x: start.x + dx, y: start.y },
        { x: start.x + dx, y: start.y + dy },
        { x: start.x, y: start.y + dy },
    ];
}

/** Нормализованные точки следуют за поворотом, перемещением и размером слоя. */
export function localCutout(object: SceneObject, points: CutoutRegion): Point[] {
    const angle = (-object.rotation * Math.PI) / 180;
    const cos = Math.cos(angle);
    const sin = Math.sin(angle);
    return points.map((point) => {
        const x = point.x - object.x;
        const y = point.y - object.y;
        return {
            x: (x * cos - y * sin) / Math.max(1, object.width),
            y: (x * sin + y * cos) / Math.max(1, object.height),
        };
    });
}

export function usableCutout(points: CutoutRegion): boolean {
    if (points.length < 3) return false;
    const area = points.reduce((sum, point, index) => {
        const next = points[(index + 1) % points.length]!;
        return sum + point.x * next.y - next.x * point.y;
    }, 0);
    if (Math.abs(area) < 4) return false;
    const xs = points.map((point) => point.x);
    const ys = points.map((point) => point.y);
    return Math.max(...xs) - Math.min(...xs) >= 2 && Math.max(...ys) - Math.min(...ys) >= 2;
}

export function parseCutouts(raw: unknown): readonly CutoutRegion[] | undefined {
    if (!Array.isArray(raw)) return undefined;
    return raw.filter(
        (region): region is Point[] =>
            Array.isArray(region) &&
            region.length >= 3 &&
            region.length <= 4096 &&
            region.every((point: unknown) => {
                if (typeof point !== 'object' || point === null) return false;
                const value = point as Point;
                return Number.isFinite(value.x) && Number.isFinite(value.y);
            }),
    );
}
