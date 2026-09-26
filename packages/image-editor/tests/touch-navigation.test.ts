import { expect, test } from 'vitest';
import {
    routesMouseToViewport,
    routesTouchToViewport,
    touchNavigationFrame,
} from '../src/core/touch-navigation';

test('мышь соблюдает мобильный режим, не меняя управление на широком экране', () => {
    expect(routesMouseToViewport(true, 0, 'pan', false)).toBe(true);
    expect(routesMouseToViewport(true, 0, 'select', false)).toBe(false);
    expect(routesMouseToViewport(false, 0, 'pan', false)).toBe(false);
    expect(routesMouseToViewport(true, 0, 'pan', true)).toBe(false);
    expect(routesMouseToViewport(true, 1, 'pan', false)).toBe(false);
    expect(routesMouseToViewport(true, 2, 'pan', false)).toBe(false);
});

test('режим перемещения не перехватывает кисть и выделение, два пальца всегда ведут холст', () => {
    expect(routesTouchToViewport(1, 'pan', false)).toBe(true);
    expect(routesTouchToViewport(1, 'select', false)).toBe(false);
    expect(routesTouchToViewport(1, 'pan', true)).toBe(false);
    expect(routesTouchToViewport(1, 'select', true)).toBe(false);
    for (const mode of ['pan', 'select'] as const) {
        expect(routesTouchToViewport(2, mode, true)).toBe(true);
        expect(routesTouchToViewport(2, mode, false)).toBe(true);
    }
    expect(routesTouchToViewport(0, 'pan', false)).toBe(false);
});

test('геометрия жеста сохраняет центр и расстояние, включая совпавшие касания', () => {
    expect(touchNavigationFrame([])).toBeNull();
    expect(touchNavigationFrame([{ x: 20, y: 30 }])).toEqual({
        center: { x: 20, y: 30 },
        distance: 0,
        count: 1,
    });
    expect(
        touchNavigationFrame([
            { x: 0, y: 0 },
            { x: 6, y: 8 },
        ]),
    ).toEqual({ center: { x: 3, y: 4 }, distance: 10, count: 2 });
    expect(
        touchNavigationFrame([
            { x: 5, y: 5 },
            { x: 5, y: 5 },
        ])?.distance,
    ).toBe(0);
});
