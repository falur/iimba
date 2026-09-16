import assert from 'node:assert/strict';
import { test } from 'node:test';

import {
    clampScale,
    defaultScaleLimits,
    distanceBetween,
    fitViewport,
    midpointBetween,
    panViewport,
    toScenePoint,
    toScreenPoint,
    zoomViewport,
} from './viewport.ts';

test('холст вписывается в контейнер по узкой стороне и встаёт по центру', () => {
    const viewport = fitViewport({ width: 1000, height: 500 }, { width: 848, height: 600 }, 24);

    assert.equal(viewport.scale, 0.8);
    assert.equal(viewport.x, 24);
    assert.equal(viewport.y, 100);
});

test('вписывание оставляет объявленный отступ с обеих сторон', () => {
    const viewport = fitViewport({ width: 100, height: 100 }, { width: 300, height: 300 }, 50);

    assert.equal(viewport.scale, 2);
    assert.equal(viewport.x, 50);
    assert.equal(viewport.y, 50);
});

test('контейнер без размера не даёт ни нулевого, ни отрицательного масштаба', () => {
    const viewport = fitViewport({ width: 1000, height: 1000 }, { width: 0, height: 0 });

    assert.equal(viewport.scale, defaultScaleLimits.min);
});

test('масштаб прижимается к пределам', () => {
    assert.equal(clampScale(100), defaultScaleLimits.max);
    assert.equal(clampScale(0.0001), defaultScaleLimits.min);
    assert.equal(clampScale(Number.NaN), defaultScaleLimits.min);
    assert.equal(clampScale(-2), defaultScaleLimits.min);
    assert.equal(clampScale(2, { min: 1, max: 4 }), 2);
});

test('точка экрана пересчитывается в координаты сцены и обратно', () => {
    const viewport = { scale: 0.5, x: 120, y: 40 };
    const screen = { x: 320, y: 140 };
    const scene = toScenePoint(screen, viewport);

    assert.deepEqual(scene, { x: 400, y: 200 });
    assert.deepEqual(toScreenPoint(scene, viewport), screen);
});

test('приближение оставляет точку сцены под указателем на месте', () => {
    const viewport = { scale: 1, x: 0, y: 0 };
    const pointer = { x: 300, y: 200 };
    const before = toScenePoint(pointer, viewport);
    const zoomed = zoomViewport(viewport, pointer, 2);

    assert.equal(zoomed.scale, 2);
    assert.deepEqual(toScenePoint(pointer, zoomed), before);
});

test('масштаб на пределе вид не сдвигает', () => {
    const limits = { min: 0.5, max: 2 };
    const viewport = { scale: 2, x: 10, y: 10 };

    assert.equal(zoomViewport(viewport, { x: 100, y: 100 }, 2, limits), viewport);
});

test('панорама сдвигает вид, не меняя масштаба', () => {
    assert.deepEqual(panViewport({ scale: 1.5, x: 10, y: 20 }, -30, 5), {
        scale: 1.5,
        x: -20,
        y: 25,
    });
});

test('щипок меряется расстоянием и серединой между касаниями', () => {
    const first = { x: 0, y: 0 };
    const second = { x: 30, y: 40 };

    assert.equal(distanceBetween(first, second), 50);
    assert.deepEqual(midpointBetween(first, second), { x: 15, y: 20 });
});
