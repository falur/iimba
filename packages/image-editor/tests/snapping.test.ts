import { expect, test } from 'vitest';
import { SNAP_THRESHOLD, snapBounds } from '../src/core/snapping';

const canvas = { width: 1000, height: 1000 };

test('объект прилипает к левому краю холста и показывает направляющую', () => {
    const result = snapBounds({ x: 3, y: 500, width: 100, height: 100 }, canvas, []);

    expect(result.x).toBe(0);
    expect(result.guides).toContainEqual({ orientation: 'vertical', position: 0 });
});

test('объект прилипает к центру холста обеими осями', () => {
    const result = snapBounds({ x: 448, y: 452, width: 100, height: 100 }, canvas, []);

    // Центр объекта совпадает с центром холста: 450 + 50 = 500.
    expect(result.x).toBe(450);
    expect(result.y).toBe(450);
    expect(result.guides).toHaveLength(2);
});

test('объект прилипает к краю соседа', () => {
    const neighbour = { x: 300, y: 0, width: 200, height: 100 };
    const result = snapBounds({ x: 497, y: 400, width: 50, height: 50 }, canvas, [neighbour]);

    // Левый край объекта встаёт на правый край соседа.
    expect(result.x).toBe(500);
    expect(result.guides).toContainEqual({ orientation: 'vertical', position: 500 });
});

test('далёкий объект не прилипает и направляющих не показывает', () => {
    const result = snapBounds({ x: 200, y: 200, width: 100, height: 100 }, canvas, [
        { x: 700, y: 700, width: 100, height: 100 },
    ]);

    expect(result).toEqual({ x: 200, y: 200, guides: [] });
});

test('из нескольких совпадений выбирается самое точное', () => {
    const result = snapBounds({ x: 4, y: 500, width: 100, height: 100 }, canvas, [
        { x: 5, y: 0, width: 10, height: 10 },
    ]);

    // Левый край соседа на 5 ближе к левому краю объекта, чем край холста на 0.
    expect(result.x).toBe(5);
});

test('порог прилипания задаётся вызывающим', () => {
    const far = { x: SNAP_THRESHOLD + 4, y: 500, width: 100, height: 100 };

    expect(snapBounds(far, canvas, []).x).toBe(far.x);
    expect(snapBounds(far, canvas, [], SNAP_THRESHOLD + 4).x).toBe(0);
});
