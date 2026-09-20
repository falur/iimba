import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, expect, test } from 'vitest';
import { reactive } from 'vue';
import type { CanvasToolPointer } from '../src/core/canvas-tools';
import type { DrawingSettings } from '../src/plugins/drawing/settings';
import { DEFAULT_DRAWING_SETTINGS, visibleSettingKeys } from '../src/plugins/drawing/settings';
import type { ShapeKind, ShapeObjectData } from '../src/plugins/drawing/shape-data';
import {
    DEFAULT_SHAPE_DATA,
    SHAPE_OBJECT_TYPE,
    parseShapeData,
    serializeShapeData,
} from '../src/plugins/drawing/shape-data';
import { shapeFromDrag } from '../src/plugins/drawing/shape-draft';
import type { ShapePart } from '../src/plugins/drawing/shape-geometry';
import { shapeGeometry } from '../src/plugins/drawing/shape-geometry';
import { shapeTool } from '../src/plugins/drawing/shape-tool';
import { SHAPE_TOOL_ID } from '../src/plugins/drawing/tool-ids';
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

/** Точки первой части рисунка, округлённые до сотых. */
function firstPoints(parts: readonly ShapePart[]): number[] {
    const part = parts[0];

    if (part === undefined || part.type !== 'polyline') {
        return [];
    }

    return part.points.map((value) => Math.round(value * 100) / 100);
}

test('прямоугольник и треугольник строятся по рамке', () => {
    const rectangle = shapeGeometry(shapeData({ kind: 'rectangle' }), 100, 60);

    expect(firstPoints(rectangle.parts)).toEqual([0, 0, 100, 0, 100, 60, 0, 60]);
    expect(rectangle.isFilled).toBe(true);

    const triangle = shapeGeometry(shapeData({ kind: 'triangle' }), 100, 60);

    expect(firstPoints(triangle.parts)).toEqual([50, 0, 100, 60, 0, 60]);
});

test('овал вписан в рамку целиком', () => {
    const geometry = shapeGeometry(shapeData({ kind: 'ellipse' }), 100, 60);

    expect(geometry.parts).toEqual([{ type: 'ellipse', cx: 50, cy: 30, rx: 50, ry: 30 }]);
});

test('линия идёт по своим точкам, а без них — по диагонали рамки', () => {
    const geometry = shapeGeometry(shapeData({ kind: 'line', points: [1, 0, 0, 1] }), 100, 60);

    expect(firstPoints(geometry.parts)).toEqual([100, 0, 0, 60]);
    expect(geometry.isFilled).toBe(false);

    const fallback = shapeGeometry(shapeData({ kind: 'line' }), 100, 60);

    expect(firstPoints(fallback.parts)).toEqual([0, 0, 100, 60]);
});

test('многоугольник вписан в рамку первой вершиной вверх', () => {
    const geometry = shapeGeometry(shapeData({ kind: 'polygon', sides: 4 }), 100, 100);

    expect(firstPoints(geometry.parts)).toEqual([50, 0, 100, 50, 50, 100, 0, 50]);

    const triangleSides = shapeGeometry(shapeData({ kind: 'polygon', sides: 3 }), 100, 100);

    expect(firstPoints(triangleSides.parts)).toHaveLength(6);
});

test('у звезды вдвое больше вершин, а внутренние вдвое ближе к середине', () => {
    const geometry = shapeGeometry(shapeData({ kind: 'star', rays: 4 }), 100, 100);
    const points = firstPoints(geometry.parts);

    expect(points).toHaveLength(16);
    // Первый луч смотрит вверх и достаёт до края рамки, а следующая за ним
    // внутренняя вершина отходит от середины лишь на половину радиуса.
    expect(points.slice(0, 2)).toEqual([50, 0]);
    expect(points.slice(2, 4)).toEqual([67.68, 32.32]);
});

test('сетка состоит из рамки и внутренних линий между ячейками', () => {
    const geometry = shapeGeometry(shapeData({ kind: 'grid', rows: 2, columns: 3 }), 90, 40);

    expect(geometry.parts).toHaveLength(4);
    expect(firstPoints(geometry.parts)).toEqual([0, 0, 90, 0, 90, 40, 0, 40]);
    expect(geometry.parts.slice(1)).toEqual([
        { type: 'polyline', points: [0, 20, 90, 20], isClosed: false },
        { type: 'polyline', points: [30, 0, 30, 40], isClosed: false },
        { type: 'polyline', points: [60, 0, 60, 40], isClosed: false },
    ]);
});

test('рамка строится от опорного угла в любую сторону', () => {
    expect(shapeFromDrag({ x: 10, y: 10 }, { x: 40, y: 50 }, 'rectangle', false)).toEqual({
        x: 10,
        y: 10,
        width: 30,
        height: 40,
        points: [],
    });

    expect(shapeFromDrag({ x: 40, y: 50 }, { x: 10, y: 10 }, 'rectangle', false)).toEqual({
        x: 10,
        y: 10,
        width: 30,
        height: 40,
        points: [],
    });
});

test('Shift делает стороны фигуры равными, сохраняя направление тяги', () => {
    expect(shapeFromDrag({ x: 0, y: 0 }, { x: 30, y: 80 }, 'rectangle', true)).toEqual({
        x: 0,
        y: 0,
        width: 80,
        height: 80,
        points: [],
    });

    expect(shapeFromDrag({ x: 100, y: 100 }, { x: 70, y: 20 }, 'ellipse', true)).toEqual({
        x: 20,
        y: 20,
        width: 80,
        height: 80,
        points: [],
    });
});

test('Shift держит угол линии кратным пятнадцати градусам', () => {
    const horizontal = shapeFromDrag({ x: 0, y: 0 }, { x: 100, y: 10 }, 'line', true);

    expect(horizontal.height).toBeCloseTo(0);
    expect(horizontal.width).toBeCloseTo(Math.hypot(100, 10));

    const diagonal = shapeFromDrag({ x: 0, y: 0 }, { x: 100, y: 95 }, 'line', true);

    expect(diagonal.width).toBeCloseTo(diagonal.height);
    expect(diagonal.points).toEqual([0, 0, 1, 1]);
});

test('линия запоминает направление точками в долях рамки', () => {
    const upward = shapeFromDrag({ x: 100, y: 100 }, { x: 0, y: 0 }, 'line', false);

    expect(upward).toEqual({ x: 0, y: 0, width: 100, height: 100, points: [1, 1, 0, 0] });
});

test('фигура ложится одним шагом истории и остаётся выделенной', () => {
    const store = useDocumentStore();
    const selection = useSelectionStore();
    let isFinished = false;
    const tool = shapeTool({
        documentStore: store,
        selection,
        settings: settings({ shapeKind: 'rectangle', strokeColor: '#ff0000', transparency: 50 }),
        finish: () => {
            isFinished = true;
        },
    });

    tool.pointerDown(pointer(10, 10));
    tool.pointerMove(pointer(60, 40));
    tool.pointerUp(pointer(60, 40));

    const shape = store.document.objects[0];

    expect(store.document.objects).toHaveLength(1);
    expect(shape?.type).toBe(SHAPE_OBJECT_TYPE);
    expect(shape?.name).toBe('Фигура');
    expect(shape).toMatchObject({ x: 10, y: 10, width: 50, height: 30 });
    expect(shape?.opacity).toBeCloseTo(0.5);
    expect(shape?.data as ShapeObjectData).toMatchObject({ strokeColor: '#ff0000' });
    expect(selection.selectedIds).toEqual([shape?.id]);
    expect(isFinished).toBe(true);

    store.undo();

    expect(store.document.objects).toHaveLength(0);
});

test('Shift держит стороны равными и в момент отпускания кнопки', () => {
    const store = useDocumentStore();
    const selection = useSelectionStore();
    const tool = shapeTool({
        documentStore: store,
        selection,
        settings: settings({ shapeKind: 'rectangle' }),
        finish: () => undefined,
    });

    tool.pointerDown(pointer(0, 0));
    tool.pointerMove(pointer(30, 80, true));
    tool.pointerUp(pointer(30, 80, true));

    expect(store.document.objects[0]).toMatchObject({ width: 80, height: 80 });
});

test('щелчок без протягивания фигуры не оставляет', () => {
    const store = useDocumentStore();
    const selection = useSelectionStore();
    const tool = shapeTool({
        documentStore: store,
        selection,
        settings: settings({ shapeKind: 'rectangle' }),
        finish: () => undefined,
    });

    tool.pointerDown(pointer(10, 10));
    tool.pointerUp(pointer(10, 10));

    expect(store.document.objects).toHaveLength(0);
    expect(store.canUndo).toBe(false);
    expect(selection.selectedIds).toEqual([]);
});

test('отменённая фигура не оставляет ни объекта, ни шага истории', () => {
    const store = useDocumentStore();
    const selection = useSelectionStore();
    const tool = shapeTool({
        documentStore: store,
        selection,
        settings: settings(),
        finish: () => undefined,
    });

    tool.pointerDown(pointer(10, 10));
    tool.pointerMove(pointer(60, 40));
    tool.cancel();

    expect(store.document.objects).toHaveLength(0);
    expect(store.canUndo).toBe(false);
});

test('сохранённая фигура разбирается, а параметры вне пределов зажимаются', () => {
    expect(
        parseShapeData({
            kind: 'star',
            strokeColor: '#00FF00',
            strokeWidth: 4,
            lineStyle: 'dots',
            fillColor: '#123456',
            sides: 6,
            rays: 7,
            cornerRadius: 40,
            rows: 4,
            columns: 5,
            points: [0, 0, 1, 1],
        }),
    ).toEqual({
        kind: 'star',
        strokeColor: '#00FF00',
        strokeWidth: 4,
        lineStyle: 'dots',
        fillColor: '#123456',
        sides: 6,
        rays: 7,
        cornerRadius: 40,
        rows: 4,
        columns: 5,
        points: [0, 0, 1, 1],
    });

    expect(
        parseShapeData({
            kind: 'polygon',
            strokeWidth: -10,
            fillColor: 'алый',
            sides: 99,
            rays: 0,
            cornerRadius: 500,
            rows: 0,
            columns: 99,
            points: [1, 2, 3],
        }),
    ).toEqual({
        kind: 'polygon',
        strokeColor: '#000000',
        strokeWidth: 1,
        lineStyle: 'solid',
        fillColor: '#ffffff',
        sides: 12,
        rays: 3,
        cornerRadius: 100,
        rows: 1,
        columns: 20,
        points: [],
    });
});

test('фигура неизвестного вида отбрасывается целиком', () => {
    expect(parseShapeData({ kind: 'спираль' })).toBeNull();
    expect(parseShapeData({ strokeColor: '#000000' })).toBeNull();
    expect(parseShapeData(null)).toBeNull();
    expect(parseShapeData('фигура')).toBeNull();
});

test('фигура сериализуется своим списком точек', () => {
    const data = shapeData({ kind: 'line', points: [0, 0, 1, 1] });
    const serialized = serializeShapeData(data) as ShapeObjectData;

    expect(parseShapeData(serialized)).toEqual(data);
    expect(serialized.points).not.toBe(data.points);
});

test('панель показывает настройки, действующие для выбранного вида фигуры', () => {
    const base = ['strokeColor', 'strokeWidth', 'transparency', 'lineStyle'];

    expect(visibleSettingKeys(SHAPE_TOOL_ID, 'line')).toEqual(base);
    expect(visibleSettingKeys(SHAPE_TOOL_ID, 'rectangle')).toEqual([
        ...base,
        'fillColor',
        'cornerRadius',
    ]);
    expect(visibleSettingKeys(SHAPE_TOOL_ID, 'polygon')).toEqual([...base, 'fillColor', 'sides']);
    expect(visibleSettingKeys(SHAPE_TOOL_ID, 'star')).toEqual([...base, 'fillColor', 'rays']);
    expect(visibleSettingKeys(SHAPE_TOOL_ID, 'grid')).toEqual([
        ...base,
        'fillColor',
        'rows',
        'columns',
    ]);
    expect(visibleSettingKeys(SHAPE_TOOL_ID, null)).toEqual([]);
});

test('вид фигуры из настроек попадает в её данные', () => {
    const store = useDocumentStore();
    const selection = useSelectionStore();
    const kinds: ShapeKind[] = ['line', 'ellipse', 'grid'];

    for (const kind of kinds) {
        const tool = shapeTool({
            documentStore: store,
            selection,
            settings: settings({ shapeKind: kind }),
            finish: () => undefined,
        });

        tool.pointerDown(pointer(0, 0));
        tool.pointerUp(pointer(20, 20));
    }

    expect(store.document.objects.map((object) => (object.data as ShapeObjectData).kind)).toEqual(
        kinds,
    );
});
