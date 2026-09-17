import { expect, test } from 'vitest';
import { addObject, updateCanvas } from '../src/core/commands';
import { createEmptyDocument, createSceneObject, findObject } from '../src/core/document';
import {
    DEFAULT_CANVAS_PRESETS,
    MAX_CANVAS_SIDE,
    MIN_CANVAS_SIDE,
    normalizeCanvasSide,
} from '../src/plugins/canvas-size';

test('изменение размера холста не двигает объекты', () => {
    const document = addObject(
        createEmptyDocument({ width: 1024, height: 1024 }),
        createSceneObject({
            id: 'a',
            type: 'rect',
            data: null,
            x: 120,
            y: 340,
            width: 200,
            height: 100,
        }),
    );

    const resized = updateCanvas(document, { width: 1920, height: 1080 });
    const object = findObject(resized, 'a');

    expect(resized.canvas).toEqual({ width: 1920, height: 1080, background: '#ffffff' });
    expect(object?.x).toBe(120);
    expect(object?.y).toBe(340);
    expect(object?.width).toBe(200);
    expect(object?.height).toBe(100);
});

test('введённая сторона приводится к допустимой', () => {
    expect(normalizeCanvasSide('800', 1024)).toBe(800);
    expect(normalizeCanvasSide('800.6', 1024)).toBe(800);
    expect(normalizeCanvasSide('не число', 1024)).toBe(1024);
    expect(normalizeCanvasSide('', 1024)).toBe(1024);
    expect(normalizeCanvasSide(1, 1024)).toBe(MIN_CANVAS_SIDE);
    expect(normalizeCanvasSide(999_999, 1024)).toBe(MAX_CANVAS_SIDE);
});

test('у каждого пресета свой идентификатор и положительные стороны', () => {
    const ids = DEFAULT_CANVAS_PRESETS.map((preset) => preset.id);

    expect(new Set(ids).size).toBe(ids.length);
    expect(DEFAULT_CANVAS_PRESETS.every((preset) => preset.width > 0 && preset.height > 0)).toBe(
        true,
    );
});
