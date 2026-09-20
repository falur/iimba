import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, expect, test } from 'vitest';
import { reactive } from 'vue';
import type { CanvasToolPointer } from '../src/core/canvas-tools';
import { addObject, updateObject } from '../src/core/commands';
import type { SceneObject } from '../src/core/document';
import { createSceneObject } from '../src/core/document';
import {
    changeObjectSetting,
    objectSettingKeys,
    readObjectSetting,
} from '../src/plugins/drawing/object-settings';
import type { DrawingSettings } from '../src/plugins/drawing/settings';
import { DEFAULT_DRAWING_SETTINGS, visibleSettingKeys } from '../src/plugins/drawing/settings';
import type { ShapeObjectData } from '../src/plugins/drawing/shape-data';
import {
    DEFAULT_SHAPE_DATA,
    MAX_GRID_LINES,
    MAX_SHAPE_SIDES,
    SHAPE_OBJECT_TYPE,
} from '../src/plugins/drawing/shape-data';
import type { ShapePart } from '../src/plugins/drawing/shape-geometry';
import { fittingCornerRadius, shapeGeometry } from '../src/plugins/drawing/shape-geometry';
import { shapeTool } from '../src/plugins/drawing/shape-tool';
import type { StrokeObjectData } from '../src/plugins/drawing/stroke-data';
import {
    MAX_STROKE_WIDTH,
    MIN_STROKE_WIDTH,
    STROKE_OBJECT_TYPE,
} from '../src/plugins/drawing/stroke-data';
import { BRUSH_TOOL_ID, SHAPE_TOOL_ID } from '../src/plugins/drawing/tool-ids';
import { useDocumentStore } from '../src/stores/document-store';
import { useSelectionStore } from '../src/stores/selection-store';

beforeEach(() => {
    setActivePinia(createPinia());
});

function pointer(x: number, y: number, isShiftPressed = false): CanvasToolPointer {
    return { point: { x, y }, isShiftPressed };
}

function settings(overrides: Partial<DrawingSettings> = {}): DrawingSettings {
    return reactive<DrawingSettings>({ ...DEFAULT_DRAWING_SETTINGS, ...overrides });
}

function shapeData(overrides: Partial<ShapeObjectData> = {}): ShapeObjectData {
    return { ...DEFAULT_SHAPE_DATA, points: [], ...overrides };
}

function pointsOf(part: ShapePart | undefined): number[] {
    if (part === undefined || part.type !== 'polyline') {
        return [];
    }

    return part.points.map((value) => Math.round(value * 100) / 100);
}

test('стрелка — ось и наконечник из двух отрезков в четверть её длины', () => {
    const geometry = shapeGeometry(shapeData({ kind: 'arrow', points: [0, 0, 1, 0] }), 100, 100);

    expect(geometry.parts).toHaveLength(2);
    expect(pointsOf(geometry.parts[0])).toEqual([0, 0, 100, 0]);
    expect(geometry.isFilled).toBe(false);

    const head = pointsOf(geometry.parts[1]);

    // Крылья отходят от конца оси назад под тридцать градусов, а их длина —
    // четверть длины самой оси.
    expect(head.slice(2, 4)).toEqual([100, 0]);
    expect(Math.hypot(head[0]! - 100, head[1]!)).toBeCloseTo(25);
    expect(Math.hypot(head[4]! - 100, head[5]!)).toBeCloseTo(25);
    // Крылья симметричны оси: одно уходит вверх, другое вниз на столько же.
    expect(Math.abs(head[1]!)).toBeCloseTo(12.5);
    expect(head[5]).toBeCloseTo(-head[1]!);
});

test('выноска — прямоугольник в 0,8 высоты и хвост к точке (0,3; 1)', () => {
    const geometry = shapeGeometry(shapeData({ kind: 'callout' }), 100, 100);

    expect(pointsOf(geometry.parts[0])).toEqual([
        0, 0, 100, 0, 100, 80, 42, 80, 30, 100, 22, 80, 0, 80,
    ]);
    expect(geometry.isFilled).toBe(true);
});

test('крест — две полосы в треть рамки по её осям симметрии', () => {
    const geometry = shapeGeometry(shapeData({ kind: 'cross' }), 90, 60);

    expect(pointsOf(geometry.parts[0])).toEqual([
        30, 0, 60, 0, 60, 20, 90, 20, 90, 40, 60, 40, 60, 60, 30, 60, 30, 40, 0, 40, 0, 20, 30, 20,
    ]);
});

test('галочка — ломаная (0; 0,55) → (0,4; 1) → (1; 0)', () => {
    const geometry = shapeGeometry(shapeData({ kind: 'check' }), 100, 100);

    expect(pointsOf(geometry.parts[0])).toEqual([0, 55, 40, 100, 100, 0]);
});

test('сердце — две полуокружности в четверть ширины, сведённые в нижнюю точку', () => {
    const geometry = shapeGeometry(shapeData({ kind: 'heart' }), 100, 100);
    const part = geometry.parts[0];

    expect(part?.type).toBe('path');

    if (part?.type !== 'path') {
        return;
    }

    expect(part.start).toEqual({ x: 0, y: 30 });
    expect(part.isClosed).toBe(true);
    expect(part.segments).toHaveLength(4);
    expect(part.segments[0]).toEqual({
        type: 'arc',
        center: { x: 25, y: 30 },
        radius: 25,
        startAngle: Math.PI,
        endAngle: 0,
    });
    expect(part.segments[1]).toMatchObject({ center: { x: 75, y: 30 }, radius: 25 });
    expect(part.segments[3]).toMatchObject({ to: { x: 0, y: 30 } });
});

test('кривая строится щелчками и завершается щелчком по первой точке', () => {
    const store = useDocumentStore();
    const selection = useSelectionStore();
    let isFinished = false;
    const tool = shapeTool({
        documentStore: store,
        selection,
        settings: settings({ shapeKind: 'curve', strokeWidth: 8 }),
        finish: () => {
            isFinished = true;
        },
    });

    tool.pointerDown(pointer(0, 0));
    tool.pointerMove(pointer(50, 10));
    tool.pointerDown(pointer(100, 0));
    tool.pointerDown(pointer(100, 100));

    expect(store.document.objects).toHaveLength(1);
    expect(isFinished).toBe(false);

    tool.pointerDown(pointer(2, 2));

    const shape = store.document.objects[0];
    const data = shape?.data as ShapeObjectData;

    expect(isFinished).toBe(true);
    expect(shape).toMatchObject({ x: 0, y: 0, width: 100, height: 100 });
    expect(data.kind).toBe('curve');
    expect(data.points).toEqual([0, 0, 1, 0, 1, 1]);
    expect(selection.selectedIds).toEqual([shape?.id]);

    store.undo();

    expect(store.document.objects).toHaveLength(0);
});

test('кривая завершается двойным щелчком и клавишей Enter', () => {
    const store = useDocumentStore();
    const selection = useSelectionStore();
    const byDoubleClick = shapeTool({
        documentStore: store,
        selection,
        settings: settings({ shapeKind: 'curve' }),
        finish: () => undefined,
    });

    byDoubleClick.pointerDown(pointer(0, 0));
    byDoubleClick.pointerDown(pointer(100, 0));
    byDoubleClick.pointerDown(pointer(100, 2));
    byDoubleClick.doubleClick?.(pointer(100, 2));

    expect(store.document.objects).toHaveLength(1);
    expect(store.document.objects[0]?.data as ShapeObjectData).toMatchObject({
        points: [0, 0, 1, 0],
    });

    const byEnter = shapeTool({
        documentStore: store,
        selection,
        settings: settings({ shapeKind: 'curve' }),
        finish: () => undefined,
    });

    byEnter.pointerDown(pointer(0, 200));
    byEnter.pointerDown(pointer(100, 200));

    expect(byEnter.handleKey?.('Enter')).toBe(true);
    expect(byEnter.handleKey?.('Escape')).toBe(false);
    expect(store.document.objects).toHaveLength(2);
});

test('отменённая кривая не оставляет ни объекта, ни шага истории', () => {
    const store = useDocumentStore();
    const selection = useSelectionStore();
    const tool = shapeTool({
        documentStore: store,
        selection,
        settings: settings({ shapeKind: 'curve' }),
        finish: () => undefined,
    });

    tool.pointerDown(pointer(0, 0));
    tool.pointerDown(pointer(50, 50));
    tool.cancel();

    expect(store.document.objects).toHaveLength(0);
    expect(store.canUndo).toBe(false);

    // Кривой из одной точки не бывает: завершение такого построения
    // отменяет его целиком.
    tool.pointerDown(pointer(10, 10));
    tool.handleKey?.('Enter');

    expect(store.document.objects).toHaveLength(0);
    expect(store.canUndo).toBe(false);
});

test('тулбар правит у выделенного объекта те же свойства, что и панель', () => {
    const stroke = createSceneObject<StrokeObjectData>({
        id: 'штрих',
        type: STROKE_OBJECT_TYPE,
        data: {
            points: [0, 0, 10, 10],
            color: '#000000',
            width: 8,
            softness: 0,
            lineStyle: 'solid',
        },
    });

    // Сглаживание руки сглаживало ввод, а у готового штриха точки уже свои:
    // остальное оформление тулбар и панель показывают одинаково.
    expect(objectSettingKeys(stroke)).toEqual(
        visibleSettingKeys(BRUSH_TOOL_ID).filter((key) => key !== 'smoothing'),
    );

    for (const kind of ['rectangle', 'star', 'grid', 'line', 'callout'] as const) {
        const shape = createSceneObject<ShapeObjectData>({
            id: `фигура-${kind}`,
            type: SHAPE_OBJECT_TYPE,
            data: shapeData({ kind }),
        });

        expect(objectSettingKeys(shape)).toEqual(visibleSettingKeys(SHAPE_TOOL_ID, kind));
    }

    const foreign: SceneObject = createSceneObject({ id: 'картинка', type: 'image', data: null });

    expect(objectSettingKeys(foreign)).toEqual([]);
});

test('правка из тулбара ложится в данные объекта и в его непрозрачность', () => {
    const stroke = createSceneObject<StrokeObjectData>({
        id: 'штрих',
        type: STROKE_OBJECT_TYPE,
        opacity: 1,
        data: {
            points: [0, 0, 10, 10],
            color: '#000000',
            width: 8,
            softness: 0,
            lineStyle: 'solid',
        },
    });

    expect(readObjectSetting(stroke, 'strokeColor')).toBe('#000000');
    expect(readObjectSetting(stroke, 'transparency')).toBe(0);
    expect(changeObjectSetting(stroke, 'strokeColor', '#ff0000')).toEqual({
        data: { ...stroke.data, color: '#ff0000' },
    });
    expect(changeObjectSetting(stroke, 'strokeWidth', 24)).toEqual({
        data: { ...stroke.data, width: 24 },
    });
    expect(changeObjectSetting(stroke, 'transparency', 25)).toEqual({ opacity: 0.75 });

    const shape = createSceneObject<ShapeObjectData>({
        id: 'фигура',
        type: SHAPE_OBJECT_TYPE,
        opacity: 0.5,
        data: shapeData({ kind: 'star', rays: 5 }),
    });

    expect(readObjectSetting(shape, 'rays')).toBe(5);
    expect(readObjectSetting(shape, 'transparency')).toBe(50);
    expect(readObjectSetting(shape, 'fillColor')).toBeNull();
    expect(changeObjectSetting(shape, 'rays', 9)).toEqual({
        data: { ...shape.data, rays: 9 },
    });
    expect(changeObjectSetting(shape, 'fillColor', '#00ff00')).toEqual({
        data: { ...shape.data, fillColor: '#00ff00' },
    });
    expect(changeObjectSetting(shape, 'fillColor', null)).toEqual({
        data: { ...shape.data, fillColor: null },
    });
});

test('правка оформления зажимает число в его пределы', () => {
    const stroke = createSceneObject<StrokeObjectData>({
        id: 'штрих',
        type: STROKE_OBJECT_TYPE,
        data: {
            points: [0, 0, 10, 10],
            color: '#000000',
            width: 8,
            softness: 0,
            lineStyle: 'solid',
        },
    });

    // Числовое поле отдаёт набранное руками значение как есть: атрибуты
    // `min` и `max` браузер применяет только к стрелкам и проверке формы.
    expect(changeObjectSetting(stroke, 'strokeWidth', 5000)).toEqual({
        data: { ...stroke.data, width: MAX_STROKE_WIDTH },
    });
    expect(changeObjectSetting(stroke, 'strokeWidth', 0)).toEqual({
        data: { ...stroke.data, width: MIN_STROKE_WIDTH },
    });
    expect(changeObjectSetting(stroke, 'softness', 300)).toEqual({
        data: { ...stroke.data, softness: 100 },
    });

    // Нечисловое значение оставляет прежнее: очищенное поле не должно терять
    // настройку.
    expect(changeObjectSetting(stroke, 'strokeWidth', Number('вот столько'))).toEqual({
        data: { ...stroke.data, width: 8 },
    });

    const shape = createSceneObject<ShapeObjectData>({
        id: 'фигура',
        type: SHAPE_OBJECT_TYPE,
        data: shapeData({ kind: 'grid' }),
    });

    expect(changeObjectSetting(shape, 'rows', 200)).toEqual({
        data: { ...shape.data, rows: MAX_GRID_LINES },
    });
    expect(changeObjectSetting(shape, 'columns', 0)).toEqual({
        data: { ...shape.data, columns: 1 },
    });
    expect(changeObjectSetting(shape, 'sides', 50)).toEqual({
        data: { ...shape.data, sides: MAX_SHAPE_SIDES },
    });
    expect(changeObjectSetting(shape, 'cornerRadius', 400)).toEqual({
        data: { ...shape.data, cornerRadius: 100 },
    });
});

test('движение ползунка в тулбаре оставляет один шаг истории', () => {
    const store = useDocumentStore();
    const stroke = createSceneObject<StrokeObjectData>({
        id: 'штрих',
        type: STROKE_OBJECT_TYPE,
        opacity: 1,
        data: {
            points: [0, 0, 10, 10],
            color: '#000000',
            width: 8,
            softness: 0,
            lineStyle: 'solid',
        },
    });

    store.apply((document) => addObject(document, stroke));

    // Нажатие на ползунок открывает транзакцию, отпускание закрывает: сколько
    // бы промежуточных значений браузер ни прислал между ними, отменяется
    // одно движение целиком.
    store.begin();

    for (const transparency of [10, 20, 30, 40, 50]) {
        store.apply((document) =>
            updateObject(
                document,
                stroke.id,
                changeObjectSetting(stroke, 'transparency', transparency),
            ),
        );
    }

    store.commit();

    expect(store.document.objects[0]?.opacity).toBeCloseTo(0.5);

    store.undo();

    expect(store.document.objects[0]?.opacity).toBe(1);
});

test('скругление угла не уходит дальше середин его сторон', () => {
    // Прямой угол с длинными сторонами скругление берёт как есть.
    expect(fittingCornerRadius({ x: 0, y: 0 }, { x: 200, y: 0 }, { x: 200, y: 200 }, 50)).toBe(50);

    const geometry = shapeGeometry(shapeData({ kind: 'callout', cornerRadius: 100 }), 200, 200);
    const part = geometry.parts[0];

    if (part?.type !== 'polyline') {
        throw new Error('Выноска рисуется одной замкнутой ломаной.');
    }

    const radius = part.cornerRadius ?? 0;
    const corners = cornersOf(part.points);

    expect(radius).toBe(100);

    // Стороны хвоста выноски вдвое короче запрошенного радиуса: дуга, взятая
    // как есть, коснулась бы их далеко за серединами и увела контур за рамку.
    for (const [index, corner] of corners.entries()) {
        const previous = corners[(index + corners.length - 1) % corners.length];
        const next = corners[(index + 1) % corners.length];

        if (previous === undefined || next === undefined) {
            throw new Error('У каждого угла есть соседи: ломаная замкнута.');
        }

        const fitting = fittingCornerRadius(previous, corner, next, radius);
        const half =
            Math.min(
                Math.hypot(previous.x - corner.x, previous.y - corner.y),
                Math.hypot(next.x - corner.x, next.y - corner.y),
            ) / 2;

        expect(fitting).toBeLessThanOrEqual(radius);
        expect(tangentDistance(previous, corner, next, fitting)).toBeLessThanOrEqual(half + 1e-9);
    }

    // У острия хвоста стороны короче всего, и от запрошенного радиуса остаётся
    // десятая доля.
    const tip = fittingCornerRadius(
        { x: 84, y: 160 },
        { x: 60, y: 200 },
        { x: 44, y: 160 },
        radius,
    );

    expect(tip).toBeCloseTo(10.7, 1);
});

/** Углы замкнутой ломаной парами координат. */
function cornersOf(points: readonly number[]): { x: number; y: number }[] {
    const corners: { x: number; y: number }[] = [];

    for (let index = 0; index + 1 < points.length; index += 2) {
        corners.push({ x: points[index] ?? 0, y: points[index + 1] ?? 0 });
    }

    return corners;
}

/** Насколько далеко от угла дуга такого радиуса касается его сторон. */
function tangentDistance(
    previous: { x: number; y: number },
    corner: { x: number; y: number },
    next: { x: number; y: number },
    radius: number,
): number {
    const back = { x: previous.x - corner.x, y: previous.y - corner.y };
    const forward = { x: next.x - corner.x, y: next.y - corner.y };
    const lengths = Math.hypot(back.x, back.y) * Math.hypot(forward.x, forward.y);
    const cosine = (back.x * forward.x + back.y * forward.y) / lengths;
    const sine = Math.abs(back.x * forward.y - back.y * forward.x) / lengths;

    return (radius * (1 + cosine)) / sine;
}
