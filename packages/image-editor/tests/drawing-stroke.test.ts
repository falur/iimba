import Konva from 'konva';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, expect, test, vi } from 'vitest';
import { reactive } from 'vue';
import type { CanvasToolPointer } from '../src/core/canvas-tools';
import { createSceneObject } from '../src/core/document';
import { brushTool } from '../src/plugins/drawing/brush-tool';
import {
    flattenPoints,
    normalizeStrokePoints,
    simplifyPoints,
    smoothPoint,
    unflattenPoints,
} from '../src/plugins/drawing/geometry';
import { dashPattern, parseLineStyle } from '../src/plugins/drawing/line-style';
import type { DrawingSettings } from '../src/plugins/drawing/settings';
import { DEFAULT_DRAWING_SETTINGS } from '../src/plugins/drawing/settings';
import type { StrokeObjectData } from '../src/plugins/drawing/stroke-data';
import {
    STROKE_OBJECT_TYPE,
    opacityFromTransparency,
    parseStrokeData,
    serializeStrokeData,
} from '../src/plugins/drawing/stroke-data';
import { strokeObjectType } from '../src/plugins/drawing/stroke-object';
import { useDocumentStore } from '../src/stores/document-store';

beforeEach(() => {
    setActivePinia(createPinia());
});

function pointer(x: number, y: number): CanvasToolPointer {
    return { point: { x, y }, isShiftPressed: false };
}

function settings(overrides: Partial<DrawingSettings> = {}): DrawingSettings {
    return reactive<DrawingSettings>({ ...DEFAULT_DRAWING_SETTINGS, ...overrides });
}

test('сглаживание тянет точку долей пути до указателя', () => {
    expect(smoothPoint({ x: 0, y: 0 }, { x: 10, y: 20 }, 0)).toEqual({ x: 10, y: 20 });
    const tenth = smoothPoint({ x: 0, y: 0 }, { x: 10, y: 20 }, 100);

    expect(tenth.x).toBeCloseTo(1);
    expect(tenth.y).toBeCloseTo(2);

    const half = smoothPoint({ x: 0, y: 0 }, { x: 100, y: 0 }, 50);

    expect(half.x).toBeCloseTo(55);
    expect(half.y).toBe(0);
});

test('упрощение убирает точки ближе допуска и держит края', () => {
    const points = [
        { x: 0, y: 0 },
        { x: 5, y: 0.5 },
        { x: 10, y: 0 },
        { x: 15, y: 0.4 },
        { x: 20, y: 0 },
    ];

    expect(simplifyPoints(points, 2)).toEqual([
        { x: 0, y: 0 },
        { x: 20, y: 0 },
    ]);

    const corner = simplifyPoints(
        [
            { x: 0, y: 0 },
            { x: 10, y: 0 },
            { x: 10, y: 10 },
        ],
        2,
    );

    expect(corner).toHaveLength(3);
});

test('готовый штрих получает границы и локальные координаты', () => {
    const normalized = normalizeStrokePoints([
        { x: 30, y: 50 },
        { x: 80, y: 20 },
        { x: 60, y: 90 },
    ]);

    expect(normalized).toEqual({
        x: 30,
        y: 20,
        width: 50,
        height: 70,
        points: [0, 30, 50, 0, 30, 70],
    });
});

test('точки складываются в список координат и разбираются обратно', () => {
    const points = [
        { x: 1, y: 2 },
        { x: 3, y: 4 },
    ];

    expect(flattenPoints(points)).toEqual([1, 2, 3, 4]);
    expect(unflattenPoints([1, 2, 3, 4, 5])).toEqual(points);
});

test('кисть кладёт штрих одним слоем и одним шагом истории', () => {
    const store = useDocumentStore();
    const tool = brushTool(store, settings({ smoothing: 0, strokeWidth: 8, transparency: 0 }));

    tool.pointerDown(pointer(10, 10));
    tool.pointerMove(pointer(20, 10));
    tool.pointerMove(pointer(30, 10));
    tool.pointerUp(pointer(40, 10));

    const objects = store.document.objects;
    const stroke = objects[0];

    expect(objects).toHaveLength(1);
    expect(stroke?.type).toBe('stroke');
    expect(stroke?.name).toBe('Штрих');
    expect(stroke?.x).toBe(10);
    expect(stroke?.y).toBe(10);
    expect(stroke?.width).toBe(30);
    expect(stroke?.height).toBe(0);
    expect(stroke?.opacity).toBe(1);
    expect(stroke?.data as StrokeObjectData).toMatchObject({
        points: [0, 0, 30, 0],
        color: '#000000',
    });

    store.undo();

    expect(store.document.objects).toHaveLength(0);
});

test('отменённый штрих не оставляет ни объекта, ни шага истории', () => {
    const store = useDocumentStore();
    const tool = brushTool(store, settings());

    tool.pointerDown(pointer(10, 10));
    tool.pointerMove(pointer(20, 20));
    tool.cancel();

    expect(store.document.objects).toHaveLength(0);
    expect(store.canUndo).toBe(false);

    // Отмена без начатого штриха ничего не делает: инструмент могли просто
    // сменить, а чужую транзакцию кисть закрывать не вправе.
    tool.cancel();

    expect(store.canUndo).toBe(false);
});

test('штрих берёт оформление и прозрачность из настроек', () => {
    const store = useDocumentStore();
    const tool = brushTool(
        store,
        settings({
            strokeColor: '#ff0000',
            strokeWidth: 20,
            transparency: 40,
            softness: 50,
            smoothing: 0,
            lineStyle: 'long-dash',
        }),
    );

    tool.pointerDown(pointer(0, 0));
    tool.pointerUp(pointer(100, 0));

    const stroke = store.document.objects[0];
    const data = stroke?.data as StrokeObjectData;

    expect(stroke?.opacity).toBeCloseTo(0.6);
    expect(data.color).toBe('#ff0000');
    expect(data.width).toBe(20);
    expect(data.softness).toBe(50);
    expect(data.lineStyle).toBe('long-dash');
});

test('сглаживание настроек применяется к точкам штриха', () => {
    const store = useDocumentStore();
    const tool = brushTool(store, settings({ smoothing: 100, strokeWidth: 4 }));

    tool.pointerDown(pointer(0, 0));
    tool.pointerMove(pointer(100, 0));
    tool.pointerUp(pointer(100, 0));

    const data = store.document.objects[0]?.data as StrokeObjectData;

    // Сотня на шкале тянет линию десятой долей пути: за два шага указателя
    // штрих доходит до девятнадцати пикселей вместо ста.
    expect(data.points[2]).toBeCloseTo(19);
});

test('прозрачность шкалы переводится в непрозрачность объекта сцены', () => {
    expect(opacityFromTransparency(0)).toBe(1);
    expect(opacityFromTransparency(100)).toBe(0);
    expect(opacityFromTransparency(25)).toBeCloseTo(0.75);
    expect(opacityFromTransparency(Number.NaN)).toBe(1);
});

test('сохранённый штрих разбирается, а испорченные значения заменяются', () => {
    expect(
        parseStrokeData({
            points: [0, 0, 10, 10],
            color: '#00FF00',
            width: 12,
            softness: 30,
            lineStyle: 'dots',
        }),
    ).toEqual({
        points: [0, 0, 10, 10],
        color: '#00FF00',
        width: 12,
        softness: 30,
        lineStyle: 'dots',
    });

    expect(
        parseStrokeData({
            points: [0, 0, 5, 5],
            color: 'зелёный',
            width: 5000,
            softness: -20,
            lineStyle: 'волнистая',
        }),
    ).toEqual({
        points: [0, 0, 5, 5],
        color: '#000000',
        width: 200,
        softness: 0,
        lineStyle: 'solid',
    });
});

test('штрих без пригодных точек отбрасывается целиком', () => {
    expect(parseStrokeData(null)).toBeNull();
    expect(parseStrokeData('штрих')).toBeNull();
    expect(parseStrokeData({ points: [] })).toBeNull();
    expect(parseStrokeData({ points: [1, 2, 3] })).toBeNull();
    expect(parseStrokeData({ points: [1, 2, Number.NaN, 4] })).toBeNull();
    expect(parseStrokeData({ points: [1, 2, '3', 4] })).toBeNull();
    expect(parseStrokeData({ color: '#000000' })).toBeNull();
});

test('штрих сериализуется своим списком точек', () => {
    const data: StrokeObjectData = {
        points: [0, 0, 4, 4],
        color: '#123456',
        width: 3,
        softness: 10,
        lineStyle: 'dash-dot',
    };
    const serialized = serializeStrokeData(data) as StrokeObjectData;

    expect(serialized).toEqual(data);
    expect(serialized.points).not.toBe(data.points);
    expect(parseStrokeData(serialized)).toEqual(data);
});

test('стиль линии задаёт чередование в долях толщины', () => {
    expect(dashPattern('solid', 10)).toEqual([]);
    expect(dashPattern('dots', 10)).toEqual([1, 15]);
    expect(dashPattern('short-dash', 4)).toEqual([6, 6]);
    expect(dashPattern('long-dash', 2)).toEqual([8, 4]);
    expect(dashPattern('dash-dot', 10)).toEqual([40, 15, 1, 15]);
    expect(parseLineStyle('штриховая')).toBe('solid');
    expect(parseLineStyle('dots')).toBe('dots');
});

/**
 * Узел штриха без холста. Конструктор Konva требует canvas, которого в тестах
 * нет, а проверяется здесь одно: решает ли рендерер перестраивать узел.
 */
function strokeNode() {
    const attrs = new Map<string, unknown>();
    const node = Object.create(Konva.Line.prototype) as Konva.Line;
    const setAttrs = vi.fn((values: Record<string, unknown>) => {
        for (const [name, value] of Object.entries(values)) {
            attrs.set(name, value);
        }

        return node;
    });

    Object.assign(node, {
        setAttrs,
        getAttr: (name: string) => attrs.get(name),
        filters: () => node,
        clearCache: () => node,
    });

    return { node, setAttrs };
}

test('штрих с прежними данными узел не перестраивает', () => {
    const type = strokeObjectType();
    const object = createSceneObject<StrokeObjectData>({
        id: 'штрих',
        type: STROKE_OBJECT_TYPE,
        width: 100,
        data: {
            points: [0, 0, 100, 0],
            color: '#000000',
            width: 8,
            softness: 0,
            lineStyle: 'solid',
        },
    });
    const { node, setAttrs } = strokeNode();

    type.renderer.update(node, object);

    expect(setAttrs).toHaveBeenCalledTimes(1);

    // Рендерер зовёт обновление для каждого объекта на любое изменение
    // документа, а мягкий край стоит кэша узла и прогона размытия.
    type.renderer.update(node, object);

    expect(setAttrs).toHaveBeenCalledTimes(1);

    type.renderer.update(node, { ...object, data: { ...object.data, color: '#ff0000' } });

    expect(setAttrs).toHaveBeenCalledTimes(2);
});

test.each([8, 100, 200])('кисть толщиной %i сохраняет круг после отпускания', (strokeWidth) => {
    const store = useDocumentStore();
    const tool = brushTool(store, settings({ strokeWidth, smoothing: 0 }));
    const points = Array.from({ length: 181 }, (_, index) => ({
        x: 200 + 100 * Math.cos((index * Math.PI) / 90),
        y: 200 + 100 * Math.sin((index * Math.PI) / 90),
    }));
    tool.pointerDown(pointer(points[0]!.x, points[0]!.y));
    for (const point of points.slice(1)) tool.pointerMove(pointer(point.x, point.y));
    tool.pointerUp(pointer(points[180]!.x, points[180]!.y));
    const object = store.document.objects[0]!;
    const contour = unflattenPoints((object.data as StrokeObjectData).points).map((point) => ({
        x: point.x + object.x,
        y: point.y + object.y,
    }));
    for (let index = 1; index < contour.length; index++) {
        const a = contour[index - 1]!;
        const b = contour[index]!;
        // Проверяем середины сегментов: круг не должен превращаться в многоугольник.
        const radius = Math.hypot((a.x + b.x) / 2 - 200, (a.y + b.y) / 2 - 200);
        expect(Math.abs(radius - 100)).toBeLessThanOrEqual(0.5);
    }
    store.undo();
    expect(store.document.objects).toHaveLength(0);
});
