import type { Point } from './viewport';

export interface TouchNavigationFrame {
    readonly center: Point;
    readonly distance: number;
    readonly count: number;
}

/** Один палец ведёт холст; два задают центр и расстояние для масштаба. */
export function touchNavigationFrame(points: readonly Point[]): TouchNavigationFrame | null {
    const first = points[0];
    if (!first) return null;
    const second = points[1];
    return second
        ? {
              center: { x: (first.x + second.x) / 2, y: (first.y + second.y) / 2 },
              distance: Math.hypot(first.x - second.x, first.y - second.y),
              count: 2,
          }
        : { center: first, distance: 0, count: 1 };
}

export function routesTouchToViewport(
    count: number,
    mode: 'pan' | 'select',
    toolActive: boolean,
): boolean {
    return count > 1 || (count === 1 && mode === 'pan' && !toolActive);
}

export function routesMouseToViewport(
    mobileControls: boolean,
    button: number,
    mode: 'pan' | 'select',
    toolActive: boolean,
): boolean {
    return mobileControls && button === 0 && routesTouchToViewport(1, mode, toolActive);
}
