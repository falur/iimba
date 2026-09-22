import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, expect, test, vi } from 'vitest';
import { reactive } from 'vue';
import type { CanvasToolPointer } from '../src/core/canvas-tools';
import { addObject } from '../src/core/commands';
import type { SceneObject } from '../src/core/document';
import { createSceneObject } from '../src/core/document';
import type { Point } from '../src/core/viewport';
import { objectsUnderEraser } from '../src/plugins/drawing/eraser';
import { eraserTool } from '../src/plugins/drawing/eraser-tool';
import type { EyedropperDependencies } from '../src/plugins/drawing/eyedropper-tool';
import { eyedropperTool } from '../src/plugins/drawing/eyedropper-tool';
import type { DrawingSettings } from '../src/plugins/drawing/settings';
import { DEFAULT_DRAWING_SETTINGS, visibleSettingKeys } from '../src/plugins/drawing/settings';
import type { StrokeObjectData } from '../src/plugins/drawing/stroke-data';
import { STROKE_OBJECT_TYPE } from '../src/plugins/drawing/stroke-data';
import { BRUSH_TOOL_ID, ERASER_TOOL_ID, EYEDROPPER_TOOL_ID } from '../src/plugins/drawing/tool-ids';
import { useDocumentStore } from '../src/stores/document-store';
import { useToolStore } from '../src/stores/tool-store';
import { brushTool } from '../src/plugins/drawing/brush-tool';

beforeEach(() => {
    setActivePinia(createPinia());
});

function pointer(x: number, y: number): CanvasToolPointer {
    return { point: { x, y }, isShiftPressed: false };
}

function settings(overrides: Partial<DrawingSettings> = {}): DrawingSettings {
    return reactive<DrawingSettings>({ ...DEFAULT_DRAWING_SETTINGS, ...overrides });
}

/** Горизонтальный штрих длиной сто пикселей из точки (`x`; `y`). */
function stroke(
    id: string,
    x: number,
    y: number,
    overrides: Partial<Omit<SceneObject, 'data'>> = {},
): SceneObject<StrokeObjectData> {
    const data: StrokeObjectData = {
        points: [0, 0, 100, 0],
        color: '#000000',
        width: 10,
        softness: 0,
        lineStyle: 'solid',
    };

    return createSceneObject<StrokeObjectData>({
        id,
        type: STROKE_OBJECT_TYPE,
        x,
        y,
        width: 100,
        height: 0,
        data,
        ...overrides,
    });
}

test('ластик стирает только нарисованное этой вкладкой', () => {
    const objects = [
        stroke('штрих', 0, 0),
        createSceneObject({
            id: 'картинка',
            type: 'image',
            x: 0,
            y: 0,
            width: 100,
            height: 100,
            data: null,
        }),
        createSceneObject({
            id: 'надпись',
            type: 'text',
            x: 0,
            y: 0,
            width: 100,
            height: 100,
            data: null,
        }),
    ];

    expect(objectsUnderEraser(objects, { x: 50, y: 0 }, 5)).toEqual(['штрих']);
});

test('ластик не трогает заблокированный и скрытый объект', () => {
    const objects = [
        stroke('обычный', 0, 0),
        stroke('заблокированный', 0, 20, { isLocked: true }),
        stroke('скрытый', 0, 40, { isVisible: false }),
    ];

    expect(objectsUnderEraser(objects, { x: 50, y: 0 }, 5)).toEqual(['обычный']);
    expect(objectsUnderEraser(objects, { x: 50, y: 20 }, 5)).toEqual([]);
    expect(objectsUnderEraser(objects, { x: 50, y: 40 }, 5)).toEqual([]);
});

test('круг ластика достаёт штрих с учётом его толщины', () => {
    const objects = [stroke('штрих', 0, 0)];

    // Полтолщины штриха — пять пикселей, радиус ластика — три: вместе
    // они дотягиваются до восьми, но не до девяти.
    expect(objectsUnderEraser(objects, { x: 50, y: 8 }, 3)).toEqual(['штрих']);
    expect(objectsUnderEraser(objects, { x: 50, y: 9 }, 3)).toEqual([]);
    expect(objectsUnderEraser(objects, { x: 150, y: 0 }, 3)).toEqual([]);
});

test('повёрнутый объект стирается по своему рисунку, а не по прежнему месту', () => {
    const turned = [stroke('штрих', 0, 0, { rotation: 90 })];

    expect(objectsUnderEraser(turned, { x: 0, y: 50 }, 3)).toEqual(['штрих']);
    expect(objectsUnderEraser(turned, { x: 50, y: 0 }, 3)).toEqual([]);
});

test('один проход ластиком — один шаг истории на все стёртые объекты', () => {
    const store = useDocumentStore();

    store.apply((document) => addObject(document, stroke('первый', 0, 0)));
    store.apply((document) => addObject(document, stroke('второй', 0, 30)));

    const tool = eraserTool(store, settings({ strokeWidth: 10 }));

    tool.pointerDown(pointer(50, 0));
    tool.pointerMove(pointer(50, 30));
    tool.pointerUp(pointer(50, 30));

    expect(store.document.objects).toHaveLength(0);

    store.undo();

    expect(store.document.objects.map((object) => object.id)).toEqual(['первый', 'второй']);
});

test('отменённый проход ластиком возвращает стёртое', () => {
    const store = useDocumentStore();

    store.apply((document) => addObject(document, stroke('штрих', 0, 0)));

    const tool = eraserTool(store, settings({ strokeWidth: 10 }));

    tool.pointerDown(pointer(50, 0));

    expect(store.document.objects).toHaveLength(0);

    tool.cancel();

    expect(store.document.objects.map((object) => object.id)).toEqual(['штрих']);
    expect(store.canRedo).toBe(false);
});

test('проход ластиком мимо объектов шага истории не оставляет', () => {
    const store = useDocumentStore();

    store.apply((document) => addObject(document, stroke('штрих', 0, 0)));

    const tool = eraserTool(store, settings({ strokeWidth: 10 }));

    tool.pointerDown(pointer(500, 500));
    tool.pointerUp(pointer(600, 500));

    expect(store.document.objects).toHaveLength(1);

    // Отмена возвращает к состоянию до добавления штриха: пустой проход
    // собственного шага истории не занял.
    store.undo();

    expect(store.document.objects).toHaveLength(0);
});

/** Пипетка с подменёнными зависимостями: холст ей не нужен. */
function eyedropperDeps(overrides: Partial<EyedropperDependencies> = {}) {
    const deps = {
        pickColor: vi.fn((): string | null => '#123456'),
        isOnCanvas: vi.fn((_point: Point) => true),
        applyColor: vi.fn((_color: string) => undefined),
        restorePreviousTool: vi.fn(),
        notify: vi.fn((_message: string) => undefined),
    };

    return { deps, tool: eyedropperTool({ ...deps, ...overrides }) };
}

test('пипетка делает цвет точки цветом обводки и возвращает прежний инструмент', () => {
    const { deps, tool } = eyedropperDeps();

    tool.pointerDown(pointer(10, 20));

    expect(deps.pickColor).toHaveBeenCalledWith({ x: 10, y: 20 });
    expect(deps.applyColor).toHaveBeenCalledWith('#123456');
    expect(deps.restorePreviousTool).toHaveBeenCalledTimes(1);
    expect(deps.notify).not.toHaveBeenCalled();
});

test('отказ снимка холста цвет не меняет и объясняется пользователю', () => {
    const { deps, tool } = eyedropperDeps({ pickColor: vi.fn((): string | null => null) });

    tool.pointerDown(pointer(10, 20));

    expect(deps.applyColor).not.toHaveBeenCalled();
    expect(deps.notify).toHaveBeenCalledTimes(1);
    expect(deps.notify.mock.calls[0]?.[0]).toContain('браузер');
    expect(deps.restorePreviousTool).toHaveBeenCalledTimes(1);
});

test('щелчок за границей холста пипетку не тратит', () => {
    const { deps, tool } = eyedropperDeps({ isOnCanvas: vi.fn(() => false) });

    tool.pointerDown(pointer(-10, -10));

    expect(deps.pickColor).not.toHaveBeenCalled();
    expect(deps.applyColor).not.toHaveBeenCalled();
    expect(deps.restorePreviousTool).not.toHaveBeenCalled();
});

test('панель показывает настройки, действующие для выбранного инструмента', () => {
    expect(visibleSettingKeys(BRUSH_TOOL_ID)).toEqual([
        'strokeColor',
        'strokeWidth',
        'transparency',
        'softness',
        'smoothing',
        'lineStyle',
    ]);
    expect(visibleSettingKeys(ERASER_TOOL_ID)).toEqual(['strokeWidth']);
    expect(visibleSettingKeys(EYEDROPPER_TOOL_ID)).toEqual([]);
    expect(visibleSettingKeys(null)).toEqual([]);
});

test('Escape выключает инструмент и отменяет незавершённый штрих', () => {
    const document = useDocumentStore();
    const tools = useToolStore();
    tools.register(brushTool(document, settings()));
    tools.activate(BRUSH_TOOL_ID);
    tools.pointerDown(pointer(10, 10));
    tools.pointerMove(pointer(50, 50));
    expect(document.document.objects).toHaveLength(1);
    expect(tools.handleKey('Escape')).toBe(true);
    expect(tools.activeToolId).toBeNull();
    expect(document.document.objects).toHaveLength(0);
    expect(document.canUndo).toBe(false);
    tools.activate(BRUSH_TOOL_ID);
    expect(tools.handleKey('Escape')).toBe(true);
    expect(tools.activeToolId).toBeNull();
    expect(tools.handleKey('Escape')).toBe(false);
});
