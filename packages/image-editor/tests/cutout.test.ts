import { expect, test } from 'vitest';
import {
    cutoutOutline,
    localCutout,
    parseCutouts,
    rotateCutout,
    usableCutout,
} from '../src/core/cutout';
import { createEmptyDocument, createSceneObject } from '../src/core/document';
import { addObject, updateObject } from '../src/core/commands';
import { DocumentHistory } from '../src/core/history';

test('поворот выделения сохраняет центр и размеры, не меняя исходные точки', () => {
    const points = cutoutOutline('rectangle', { x: 10, y: 20 }, { x: 50, y: 40 });
    const center = { x: 30, y: 30 };
    const rotated = rotateCutout(points, center, Math.PI / 2);
    expect(rotated[0]?.x).toBeCloseTo(40);
    expect(rotated[0]?.y).toBeCloseTo(10);
    expect(rotated[2]?.x).toBeCloseTo(20);
    expect(rotated[2]?.y).toBeCloseTo(50);
    expect(points[0]).toEqual({ x: 10, y: 20 });
    const restored = rotateCutout(rotated, center, -Math.PI / 2);
    restored.forEach((point, index) => {
        expect(point.x).toBeCloseTo(points[index]!.x);
        expect(point.y).toBeCloseTo(points[index]!.y);
    });
});

test('поворот произвольного контура сохраняет расстояния от центра', () => {
    const points = [
        { x: 0, y: 0 },
        { x: 50, y: 0 },
        { x: 12, y: 18 },
        { x: 0, y: 50 },
    ];
    const center = { x: 25, y: 25 };
    rotateCutout(points, center, 0.71).forEach((point, index) => {
        const original = points[index]!;
        expect(Math.hypot(point.x - center.x, point.y - center.y)).toBeCloseTo(
            Math.hypot(original.x - center.x, original.y - center.y),
        );
    });
});

test('прямоугольник можно тянуть в обратном направлении, Shift сохраняет равные стороны', () => {
    expect(cutoutOutline('rectangle', { x: 10, y: 20 }, { x: 2, y: 5 })).toEqual([
        { x: 10, y: 20 },
        { x: 2, y: 20 },
        { x: 2, y: 5 },
        { x: 10, y: 5 },
    ]);
    expect(cutoutOutline('rectangle', { x: 10, y: 20 }, { x: 2, y: 5 }, true)[2]).toEqual({
        x: -5,
        y: 5,
    });
});

test('эллипс проходит через стороны выделения, Shift превращает его в круг', () => {
    const points = cutoutOutline('ellipse', { x: 0, y: 0 }, { x: 100, y: 50 });
    expect(points[0]).toEqual({ x: 100, y: 25 });
    expect(points[24]?.y).toBeCloseTo(50);
    expect(cutoutOutline('ellipse', { x: 0, y: 0 }, { x: 100, y: 50 }, true)[24]?.y).toBeCloseTo(
        100,
    );
    expect(usableCutout(points)).toBe(true);
    expect(usableCutout([{ x: 1, y: 1 }])).toBe(false);
    expect(
        usableCutout([
            { x: 0, y: 0 },
            { x: 10, y: 10 },
            { x: 20, y: 20 },
        ]),
    ).toBe(false);
});

test('вырез переводится в локальные координаты повернутого слоя', () => {
    const object = createSceneObject({
        id: 'a',
        type: 'text',
        data: {},
        x: 10,
        y: 20,
        width: 100,
        height: 50,
        rotation: 90,
    });
    const [point] = localCutout(object, [{ x: -15, y: 70 }]);
    expect(point?.x).toBeCloseTo(0.5);
    expect(point?.y).toBeCloseTo(0.5);
});

test('вырезы накапливаются, не меняют данные слоя и отменяются одним шагом', () => {
    const object = createSceneObject({
        id: 'a',
        type: 'text',
        data: { text: 'Текст' },
        width: 100,
        height: 100,
    });
    const original = addObject(createEmptyDocument(), object);
    const region = localCutout(
        object,
        cutoutOutline('rectangle', { x: 0, y: 0 }, { x: 50, y: 100 }),
    );
    const edited = updateObject(original, 'a', { cutouts: [region] });
    const history = new DocumentHistory(original);
    history.push(edited);
    expect(edited.objects[0]?.data).toBe(object.data);
    expect(original.objects[0]?.cutouts).toBeUndefined();
    expect(history.undo()).toBe(original);
    expect(history.redo()).toBe(edited);
});

test('старые документы читаются без вырезов, поврежденные точки отбрасываются', () => {
    expect(parseCutouts(undefined)).toBeUndefined();
    expect(
        parseCutouts([
            [
                { x: 0, y: 0 },
                { x: 1, y: 0 },
                { x: NaN, y: 1 },
            ],
        ]),
    ).toEqual([]);
    expect(parseCutouts([[null, null, null]])).toEqual([]);
});
