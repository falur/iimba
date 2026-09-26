import { expect, test } from 'vitest';
import {
    MAX_SCALE,
    MIN_SCALE,
    clampScale,
    distanceBetween,
    fitToContainer,
    midpointBetween,
    panBy,
    toScenePoint,
    toScreenPoint,
    zoomAt,
} from '../src/core/viewport';

test('холст вписывается в рабочую область целиком и встаёт по центру', () => {
    const viewport = fitToContainer({ width: 1000, height: 500 }, { width: 664, height: 664 }, 32);

    // Ограничивает ширина: 600 доступных пикселей на 1000 пикселей холста.
    expect(viewport.scale).toBe(0.6);
    expect(viewport.x).toBe(32);
    expect(viewport.y).toBe(182);
});

test('вписывание ограничено высотой, когда она теснее ширины', () => {
    const viewport = fitToContainer({ width: 500, height: 1000 }, { width: 664, height: 664 }, 32);

    expect(viewport.scale).toBe(0.6);
    expect(viewport.y).toBe(32);
});

test('рабочая область без размеров оставляет холст в натуральную величину', () => {
    expect(fitToContainer({ width: 1000, height: 1000 }, { width: 0, height: 0 })).toEqual({
        scale: 1,
        x: 0,
        y: 0,
    });
});

test('масштаб зажимается в пределы', () => {
    expect(clampScale(0.0001)).toBe(MIN_SCALE);
    expect(clampScale(1000)).toBe(MAX_SCALE);
    expect(clampScale(Number.NaN)).toBe(MIN_SCALE);
    expect(clampScale(1.5)).toBe(1.5);
});

test('вписывание огромного холста не опускает масштаб ниже предела', () => {
    const viewport = fitToContainer(
        { width: 1_000_000, height: 1_000_000 },
        { width: 100, height: 100 },
        0,
    );

    expect(viewport.scale).toBe(MIN_SCALE);
});

test('экранная точка переводится в координаты сцены и обратно', () => {
    const viewport = { scale: 2, x: 100, y: 50 };

    expect(toScenePoint({ x: 300, y: 150 }, viewport)).toEqual({ x: 100, y: 50 });
    expect(toScreenPoint({ x: 100, y: 50 }, viewport)).toEqual({ x: 300, y: 150 });
});

test('масштабирование оставляет на месте точку под указателем', () => {
    const viewport = { scale: 1, x: 0, y: 0 };
    const pointer = { x: 200, y: 120 };

    const zoomed = zoomAt(viewport, pointer, 2);

    expect(zoomed.scale).toBe(2);
    expect(toScreenPoint(toScenePoint(pointer, viewport), zoomed)).toEqual(pointer);
});

test('масштабирование на пределе ничего не двигает', () => {
    const viewport = { scale: MAX_SCALE, x: 10, y: 20 };

    expect(zoomAt(viewport, { x: 0, y: 0 }, 2)).toBe(viewport);
});

test('панорама сдвигает холст, не трогая масштаб', () => {
    expect(panBy({ scale: 2, x: 10, y: 20 }, -5, 15)).toEqual({ scale: 2, x: 5, y: 35 });
});

test('касания двух пальцев дают расстояние и середину', () => {
    expect(distanceBetween({ x: 0, y: 0 }, { x: 3, y: 4 })).toBe(5);
    expect(midpointBetween({ x: 0, y: 0 }, { x: 10, y: 20 })).toEqual({ x: 5, y: 10 });
});
