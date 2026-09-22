import { QueryClient } from '@tanstack/vue-query';
import Konva from 'konva';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, expect, test } from 'vitest';
import { defineComponent } from 'vue';
import { addObject } from '../src/core/commands';
import { createSceneObject } from '../src/core/document';
import type { EditorContext, EditorPlugin, EditorStores } from '../src/core/plugins';
import { PluginRegistry } from '../src/core/plugins';
import { useDocumentStore } from '../src/stores/document-store';
import { useSelectionStore } from '../src/stores/selection-store';
import { useToolStore } from '../src/stores/tool-store';
import { useViewportStore } from '../src/stores/viewport-store';

const Stub = defineComponent({ template: '<div />' });

beforeEach(() => {
    setActivePinia(createPinia());
});

/** Сторы и реестр одного редактора. */
function createRegistry(): { registry: PluginRegistry; stores: EditorStores } {
    const stores: EditorStores = {
        document: useDocumentStore(),
        selection: useSelectionStore(),
        viewport: useViewportStore(),
        tools: useToolStore(),
    };

    return { registry: new PluginRegistry(stores, new QueryClient()), stores };
}

/** Плагин, который приносит вклад во все точки расширения. */
function fullPlugin(id = 'demo', onSetup?: (context: EditorContext) => void): EditorPlugin {
    return {
        id,
        setup(context: EditorContext) {
            context.registerObjectType({
                type: `${id}-object`,
                parse: (data) => data ?? null,
                serialize: (data) => data,
                renderer: { create: () => new Konva.Rect(), update: () => undefined },
            });
            context.registerPanelTab({
                id: `${id}-tab`,
                title: 'Вкладка',
                icon: Stub,
                panel: Stub,
            });
            context.registerObjectToolbar({ objectType: `${id}-object`, controls: Stub });
            context.registerToolbarAction({
                id: `${id}-action`,
                title: 'Действие',
                icon: Stub,
                run: () => undefined,
            });
            context.on('document:changed', () => undefined);

            onSetup?.(context);
        },
    };
}

test('плагин приносит вклад во все точки расширения', () => {
    const { registry } = createRegistry();

    registry.install(fullPlugin());

    expect(registry.installedIds).toEqual(['demo']);
    expect(registry.objectTypes.registered).toEqual(['demo-object']);
    expect(registry.panelTabs.map((tab) => tab.id)).toEqual(['demo-tab']);
    expect(registry.toolbarActions.map((action) => action.id)).toEqual(['demo-action']);
    expect(registry.objectToolbar('demo-object')).toBe(Stub);
});

test('снятый плагин не оставляет ни одной регистрации', () => {
    const { registry } = createRegistry();

    registry.install(fullPlugin());
    registry.destroy();

    expect(registry.installedIds).toEqual([]);
    expect(registry.objectTypes.registered).toEqual([]);
    expect(registry.panelTabs).toEqual([]);
    expect(registry.toolbarActions).toEqual([]);
    expect(registry.objectToolbar('demo-object')).toBeNull();
});

test('собственный откат плагина вызывается при уничтожении', () => {
    const { registry } = createRegistry();
    let isTornDown = false;

    registry.install({
        id: 'own-teardown',
        setup: () => () => {
            isTornDown = true;
        },
    });

    registry.destroy();

    expect(isTornDown).toBe(true);
});

test('подписка снятого плагина больше не срабатывает', () => {
    const { registry, stores } = createRegistry();
    const seen: number[] = [];

    registry.install({
        id: 'listener',
        setup(context: EditorContext) {
            context.on('document:changed', (document) => {
                seen.push(document.objects.length);
            });
        },
    });

    stores.document.core.subscribe((document) => {
        registry.events.emit('document:changed', document);
    });

    stores.document.apply((document) =>
        addObject(document, createSceneObject({ id: 'a', type: 'rect', data: null })),
    );

    registry.destroy();

    stores.document.apply((document) =>
        addObject(document, createSceneObject({ id: 'b', type: 'rect', data: null })),
    );

    expect(seen).toEqual([1]);
});

test('два плагина с одним идентификатором не устанавливаются', () => {
    const { registry } = createRegistry();

    registry.install(fullPlugin('demo'));

    expect(() => registry.install(fullPlugin('demo'))).toThrow('demo');
});

test('два плагина не регистрируют один тип объекта сцены', () => {
    const { registry } = createRegistry();

    registry.install(fullPlugin('first'));

    expect(() =>
        registry.install({
            id: 'second',
            setup(context: EditorContext) {
                context.registerObjectType({
                    type: 'first-object',
                    parse: (data) => data ?? null,
                    serialize: (data) => data,
                    renderer: { create: () => new Konva.Rect(), update: () => undefined },
                });
            },
        }),
    ).toThrow('first-object');
});

test('вкладки и действия показываются в объявленном порядке', () => {
    const { registry } = createRegistry();

    registry.install({
        id: 'ordered',
        setup(context: EditorContext) {
            context.registerPanelTab({
                id: 'второй',
                title: 'Второй',
                icon: Stub,
                panel: Stub,
                order: 20,
            });
            context.registerPanelTab({
                id: 'первый',
                title: 'Первый',
                icon: Stub,
                panel: Stub,
                order: 10,
            });
            context.registerToolbarAction({
                id: 'правое',
                title: 'Правое',
                icon: Stub,
                order: 5,
                run: () => undefined,
            });
            context.registerToolbarAction({
                id: 'левое',
                title: 'Левое',
                icon: Stub,
                order: 1,
                run: () => undefined,
            });
        },
    });

    expect(registry.panelTabs.map((tab) => tab.id)).toEqual(['первый', 'второй']);
    expect(registry.toolbarActions.map((action) => action.id)).toEqual(['левое', 'правое']);
});

test('плагин получает сторы и клиент запросов того же редактора', () => {
    const { registry, stores } = createRegistry();
    const seen: EditorContext[] = [];

    registry.install(
        fullPlugin('context', (context) => {
            seen.push(context);
        }),
    );

    expect(seen).toHaveLength(1);
    expect(seen[0]?.document).toBe(stores.document);
    expect(seen[0]?.selection).toBe(stores.selection);
    expect(seen[0]?.viewport).toBe(stores.viewport);
    expect(seen[0]?.queryClient).toBeInstanceOf(QueryClient);
});
