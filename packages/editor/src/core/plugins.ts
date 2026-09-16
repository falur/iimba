import type { SceneObject } from './document.ts';
import type { Disposer, EventBus } from './events.ts';
import type { SelectionModel } from './selection.ts';
import type { EditorStore } from './store.ts';
import type { EditorView } from './viewport.ts';

/**
 * Тип объекта сцены, объявленный плагином: как его нагрузка сохраняется и читается
 * и чем он рисуется. Ядро вызывает только сериализацию — узел отрисовки берёт рендерер,
 * поэтому о Konva ядро по-прежнему не знает.
 */
export type SceneObjectDefinition<TPayload = unknown, TNode = unknown> = {
    readonly type: string;
    /** Раскладывает нагрузку в простые значения для хранения. */
    serialize(payload: TPayload): unknown;
    /** Читает сохранённую нагрузку; `null` означает, что данные не её. */
    deserialize(raw: unknown): TPayload | null;
    /** Сохранять ли пропорции при изменении размера: у изображений это обязательно. */
    readonly keepsAspectRatio?: boolean;
    /** Создаёт узел отрисовки объекта. */
    createNode?(object: SceneObject<TPayload>): TNode;
    /** Приводит уже созданный узел к текущему состоянию объекта. */
    updateNode?(node: TNode, object: SceneObject<TPayload>): void;
};

/** Кнопка или группа кнопок верхнего тулбара. */
export type ToolbarItem = {
    readonly id: string;
    readonly title: string;
    readonly order?: number;
    render(): HTMLElement;
};

/** Панель бокового дока: на узком экране она же уезжает в нижний лист. */
export type PanelContribution = {
    readonly id: string;
    readonly title: string;
    readonly order?: number;
    render(): HTMLElement;
};

/** Раздел инспектора свойств выделенного объекта. */
export type InspectorSection = {
    readonly id: string;
    readonly title: string;
    readonly order?: number;
    /** Показывать ли раздел для этого объекта. */
    appliesTo(object: SceneObject): boolean;
    render(object: SceneObject): HTMLElement;
};

/** Точки расширения, которыми плагин вносит вклад в редактор. */
export type ExtensionRegistry = {
    registerObjectType(definition: SceneObjectDefinition): Disposer;
    getObjectType(type: string): SceneObjectDefinition | null;
    getObjectTypes(): readonly SceneObjectDefinition[];
    registerToolbarItem(item: ToolbarItem): Disposer;
    getToolbarItems(): readonly ToolbarItem[];
    registerPanel(panel: PanelContribution): Disposer;
    getPanels(): readonly PanelContribution[];
    registerInspectorSection(section: InspectorSection): Disposer;
    getInspectorSections(): readonly InspectorSection[];
};

/** Контекст, который ядро передаёт плагину при настройке. */
export type EditorContext = {
    readonly store: EditorStore;
    readonly selection: SelectionModel;
    readonly registry: ExtensionRegistry;
    readonly events: EventBus;
    /** Вид сцены: вписать, приблизить, снять холст изображением. */
    readonly view: EditorView;
};

/**
 * Плагин: идентификатор и настройка, которой ядро передаёт контекст. Возвращённый
 * способ отката снимает то, что плагин сделал помимо регистраций.
 */
export type EditorPlugin = {
    readonly id: string;
    setup(context: EditorContext): Disposer | void;
};

export function createExtensionRegistry(): ExtensionRegistry {
    const objectTypes = new Map<string, SceneObjectDefinition>();
    const toolbarItems = new Set<ToolbarItem>();
    const panels = new Set<PanelContribution>();
    const inspectorSections = new Set<InspectorSection>();

    return {
        registerObjectType(definition: SceneObjectDefinition): Disposer {
            if (objectTypes.has(definition.type)) {
                throw new Error(`Тип объекта «${definition.type}» уже зарегистрирован`);
            }

            objectTypes.set(definition.type, definition);

            return () => {
                objectTypes.delete(definition.type);
            };
        },
        getObjectType(type: string): SceneObjectDefinition | null {
            return objectTypes.get(type) ?? null;
        },
        getObjectTypes(): readonly SceneObjectDefinition[] {
            return [...objectTypes.values()];
        },
        registerToolbarItem(item: ToolbarItem): Disposer {
            toolbarItems.add(item);

            return () => {
                toolbarItems.delete(item);
            };
        },
        getToolbarItems(): readonly ToolbarItem[] {
            return byOrder([...toolbarItems]);
        },
        registerPanel(panel: PanelContribution): Disposer {
            panels.add(panel);

            return () => {
                panels.delete(panel);
            };
        },
        getPanels(): readonly PanelContribution[] {
            return byOrder([...panels]);
        },
        registerInspectorSection(section: InspectorSection): Disposer {
            inspectorSections.add(section);

            return () => {
                inspectorSections.delete(section);
            };
        },
        getInspectorSections(): readonly InspectorSection[] {
            return byOrder([...inspectorSections]);
        },
    };
}

/**
 * Настраивает плагины по порядку и возвращает общий откат: он снимает и то,
 * что плагины зарегистрировали, и то, что они вернули сами.
 */
export function setupPlugins(
    context: EditorContext,
    plugins: readonly EditorPlugin[],
): Disposer {
    const seen = new Set<string>();
    const disposers: Disposer[] = [];

    for (const plugin of plugins) {
        if (seen.has(plugin.id)) {
            throw new Error(`Плагин «${plugin.id}» передан дважды`);
        }

        seen.add(plugin.id);

        const scoped = scopeRegistry(context.registry, disposers);
        const own = plugin.setup({ ...context, registry: scoped });

        if (typeof own === 'function') {
            disposers.push(own);
        }
    }

    return () => {
        for (const dispose of disposers.reverse()) {
            dispose();
        }

        disposers.length = 0;
    };
}

/** Оборачивает реестр так, чтобы каждая регистрация плагина попала в общий откат. */
function scopeRegistry(registry: ExtensionRegistry, disposers: Disposer[]): ExtensionRegistry {
    function track(dispose: Disposer): Disposer {
        disposers.push(dispose);

        return dispose;
    }

    return {
        ...registry,
        registerObjectType: (definition) => track(registry.registerObjectType(definition)),
        registerToolbarItem: (item) => track(registry.registerToolbarItem(item)),
        registerPanel: (panel) => track(registry.registerPanel(panel)),
        registerInspectorSection: (section) => track(registry.registerInspectorSection(section)),
    };
}

function byOrder<TItem extends { readonly order?: number }>(items: TItem[]): TItem[] {
    return items
        .map((item, index) => ({ item, index }))
        .sort((left, right) => {
            const difference = (left.item.order ?? 0) - (right.item.order ?? 0);

            return difference === 0 ? left.index - right.index : difference;
        })
        .map(({ item }) => item);
}
