import { QueryClient } from '@tanstack/vue-query';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, expect, test } from 'vitest';
import type { CanvasTool, CanvasToolPointer } from '../src/core/canvas-tools';
import { canvasInputTarget } from '../src/core/canvas-tools';
import type { EditorContext, EditorStores } from '../src/core/plugins';
import { PluginRegistry } from '../src/core/plugins';
import { useDocumentStore } from '../src/stores/document-store';
import { useSelectionStore } from '../src/stores/selection-store';
import { useToolStore } from '../src/stores/tool-store';
import { useViewportStore } from '../src/stores/viewport-store';

beforeEach(() => {
    setActivePinia(createPinia());
});

/** Инструмент, который записывает полученный ввод и отмены. */
function recordingTool(id: string): CanvasTool & { readonly log: string[] } {
    const log: string[] = [];

    return {
        id,
        log,
        cursor: 'crosshair',
        pointerDown: () => log.push('down'),
        pointerMove: () => log.push('move'),
        pointerUp: () => log.push('up'),
        cancel: () => log.push('cancel'),
        doubleClick: () => log.push('double'),
        handleKey: (key: string) => {
            log.push(`key:${key}`);

            return key === 'Enter';
        },
    };
}

function pointer(x = 0, y = 0): CanvasToolPointer {
    return { point: { x, y }, isShiftPressed: false };
}

function createStores(): EditorStores {
    return {
        document: useDocumentStore(),
        selection: useSelectionStore(),
        viewport: useViewportStore(),
        tools: useToolStore(),
    };
}

test('инструмент виден реестру и получает ввод, пока выбран', () => {
    const tools = useToolStore();
    const tool = recordingTool('brush');

    tools.register(tool);

    expect(tools.registry.registered).toEqual(['brush']);
    expect(tools.activeToolId).toBeNull();

    tools.pointerDown(pointer());

    expect(tool.log).toEqual([]);

    tools.activate('brush');
    tools.pointerDown(pointer());
    tools.pointerMove(pointer(5, 5));
    tools.pointerUp(pointer(5, 5));

    expect(tools.activeToolId).toBe('brush');
    expect(tools.cursor).toBe('crosshair');
    expect(tool.log).toEqual(['down', 'move', 'up']);
});

test('снятый плагин не оставляет ни инструмента, ни выбора', () => {
    const stores = createStores();
    const registry = new PluginRegistry(stores, new QueryClient());
    const tool = recordingTool('brush');

    registry.install({
        id: 'drawing',
        setup(context: EditorContext) {
            context.registerCanvasTool(tool);
            context.tools.activate('brush');
        },
    });

    expect(stores.tools.registry.registered).toEqual(['brush']);
    expect(stores.tools.activeToolId).toBe('brush');

    registry.destroy();

    expect(stores.tools.registry.registered).toEqual([]);
    expect(stores.tools.activeToolId).toBeNull();
    expect(stores.tools.cursor).toBe('default');
});

test('два инструмента с одним именем не регистрируются', () => {
    const tools = useToolStore();

    tools.register(recordingTool('brush'));

    expect(() => tools.register(recordingTool('brush'))).toThrow('brush');
});

test('ввод холста достаётся выделению, инструменту или области просмотра', () => {
    expect(canvasInputTarget({ button: 0 }, false)).toBe('selection');
    expect(canvasInputTarget({ touches: 1 }, false)).toBe('selection');
    expect(canvasInputTarget({ button: 0 }, true)).toBe('tool');
    expect(canvasInputTarget({ touches: 1 }, true)).toBe('tool');
    expect(canvasInputTarget({}, true)).toBe('tool');

    expect(canvasInputTarget({ button: 1 }, false)).toBe('viewport');
    expect(canvasInputTarget({ button: 1 }, true)).toBe('viewport');
    expect(canvasInputTarget({ touches: 2 }, false)).toBe('viewport');
    expect(canvasInputTarget({ touches: 2 }, true)).toBe('viewport');

    expect(canvasInputTarget({ button: 2 }, true)).toBe('ignored');
});

test('незавершённое действие отменяется по каждому своему поводу', () => {
    const tools = useToolStore();
    const brush = recordingTool('brush');
    const shape = recordingTool('shape');
    const teardown = tools.register(brush);

    tools.register(shape);
    tools.activate('brush');

    // Escape и начало панорамы или масштаба: рендерер зовёт отмену напрямую.
    tools.pointerDown(pointer());
    tools.cancelAction();

    expect(brush.log).toEqual(['down', 'cancel']);

    // Смена инструмента.
    tools.pointerDown(pointer());
    tools.activate('shape');

    expect(brush.log).toEqual(['down', 'cancel', 'down', 'cancel']);

    // Выключение инструмента.
    tools.pointerDown(pointer());
    tools.activate(null);

    expect(shape.log).toEqual(['down', 'cancel']);
    expect(tools.activeToolId).toBeNull();

    // Снятие регистрации выбранного инструмента.
    tools.activate('brush');
    tools.pointerDown(pointer());
    teardown();

    expect(brush.log.at(-1)).toBe('cancel');
    expect(tools.activeToolId).toBeNull();

    // Уничтожение редактора.
    tools.activate('shape');
    tools.pointerDown(pointer());
    tools.destroy();

    expect(shape.log.at(-1)).toBe('cancel');
    expect(tools.activeToolId).toBeNull();
    expect(tools.registry.registered).toEqual([]);
});

test('повторный выбор того же инструмента действие не отменяет', () => {
    const tools = useToolStore();
    const brush = recordingTool('brush');

    tools.register(brush);
    tools.activate('brush');
    tools.pointerDown(pointer());
    tools.activate('brush');

    expect(brush.log).toEqual(['down']);
});

test('клавиша уходит инструменту, а нерасходованную он возвращает холсту', () => {
    const tools = useToolStore();
    const curve = recordingTool('curve');

    tools.register(curve);
    tools.activate('curve');

    expect(tools.handleKey('Enter')).toBe(true);
    expect(tools.handleKey('Escape')).toBe(false);
    expect(curve.log).toEqual(['key:Enter', 'key:Escape']);
});

test('двойной щелчок достаётся инструменту, который его ждёт', () => {
    const tools = useToolStore();
    const curve = recordingTool('curve');

    tools.register(curve);
    tools.activate('curve');
    tools.doubleClick(pointer(3, 4));

    expect(curve.log).toEqual(['double']);
});

test('курсор холста возвращается к обычному без выбранного инструмента', () => {
    const tools = useToolStore();

    tools.register(recordingTool('brush'));
    tools.activate('brush');
    tools.setCursor('url(brush) 8 8, crosshair');

    expect(tools.cursor).toBe('url(brush) 8 8, crosshair');

    tools.activate(null);

    expect(tools.cursor).toBe('default');
});
