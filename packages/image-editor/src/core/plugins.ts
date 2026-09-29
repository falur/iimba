import type { QueryClient } from '@tanstack/vue-query';
import type { Component } from 'vue';
import type { CanvasTool } from './canvas-tools';
import type { EditorDocument } from './document';
import type { EditorEventHandler, EditorEventMap } from './events';
import { EditorEventBus } from './events';
import type { SceneObjectType } from './object-types';
import { SceneObjectTypeRegistry } from './object-types';
import type { DeserializationResult, SerializedDocument } from './serialization';
import { deserializeDocument, serializeDocument } from './serialization';
import type { Point } from './viewport';
import type { ExportOptions } from '../renderer/scene-renderer';
import type { DocumentStore } from '../stores/document-store';
import type { SelectionStore } from '../stores/selection-store';
import type { ToolStore } from '../stores/tool-store';
import type { ViewportStore } from '../stores/viewport-store';

/** Вкладка боковой панели, которую приносит плагин. */
export interface PanelTabContribution {
    readonly id: string;
    /** Подпись под иконкой в ленте вкладок. */
    readonly title: string;
    readonly icon: Component;
    /** Содержимое раскрывающейся панели. */
    readonly panel: Component;
    /** Место в ленте: меньше — выше. */
    readonly order?: number;
    /** Контекстная панель объекта, скрытая из ленты разделов. */
    readonly contextualObjectType?: string;
    /** Открывать обычную вкладку при выборе одного из этих типов объектов. */
    readonly selectionObjectTypes?: readonly string[];
    readonly canvasSettings?: boolean;
}

/** Контролы тулбара для объекта своего типа. */
export interface ObjectToolbarContribution {
    /** Тип объекта, при выделении которого показываются эти контролы. */
    readonly objectType: string;
    readonly controls: Component;
}

/** Действие в общей части тулбара: оно не зависит от типа выделения. */
export interface ToolbarActionContribution {
    /** Контекстное действие возле выделенного объекта. */
    readonly objectType?: string;
    readonly panelId?: string;
    readonly id: string;
    readonly title: string;
    readonly icon: Component;
    /** Место в общей части тулбара: меньше — левее. */
    readonly order?: number;
    run(): void | Promise<void>;
    /** Доступно ли действие прямо сейчас. */
    isDisabled?(): boolean;
}

/**
 * Точки расширения, которые ядро даёт плагину. Больше ядро о плагине не знает:
 * его вклад целиком проходит через этот контекст, поэтому снятие плагина
 * убирает его без следа.
 */
export interface EditorContext {
    readonly document: DocumentStore;
    readonly selection: SelectionStore;
    readonly viewport: ViewportStore;
    /** Инструменты холста: какой выбран и каким курсором он ведёт. */
    readonly tools: ToolStore;
    /** Клиент запросов редактора: он нужен плагинам с серверными данными. */
    readonly queryClient: QueryClient;
    /**
     * Показать пользователю сообщение текстом в интерфейсе редактора.
     * В рабочей сборке вывода в консоль браузера нет, поэтому отказ файла,
     * ошибка сети и незагрузившееся изображение объясняются только так.
     */
    notify(message: string): void;
    /**
     * Снять холст в файл. Служебный слой с границей холста, ручками
     * трансформации и направляющими в снимок не попадает: это интерфейс,
     * а не изображение.
     */
    exportImage(options?: ExportOptions): Promise<Blob>;
    /**
     * Цвет точки холста без служебного слоя; `null` — браузер запретил читать
     * точки холста или холст ещё не смонтирован.
     */
    pickColor(point: Point): string | null;
    /**
     * Привести документ к виду, пригодному для JSON. Данные каждого объекта
     * сохраняет его тип, поэтому реестр типов остаётся внутри ядра: плагину,
     * который хранит сцену, нужен сохранённый документ, а не доступ к чужим
     * регистрациям.
     */
    serializeDocument(document: EditorDocument): SerializedDocument;
    /**
     * Разобрать сохранённый документ. Незнакомый тип объекта разбор не рушит:
     * объект отбрасывается, а причина приходит предупреждением.
     */
    parseDocument(raw: unknown): DeserializationResult;
    registerObjectType(type: SceneObjectType): void;
    /**
     * Зарегистрировать инструмент холста. Пока он выбран, ввод холста идёт
     * ему целиком; снятие плагина снимает и инструмент, и его выбор.
     */
    registerCanvasTool(tool: CanvasTool): void;
    registerPanelTab(tab: PanelTabContribution): void;
    /** Постоянный интерфейс плагина поверх редактора, независимо от открытой вкладки. */
    registerOverlay(component: Component): void;
    registerObjectToolbar(toolbar: ObjectToolbarContribution): void;
    registerToolbarAction(action: ToolbarActionContribution): void;
    on<K extends keyof EditorEventMap>(event: K, handler: EditorEventHandler<K>): () => void;
}

/** Способ откатить вклад плагина. */
export type PluginTeardown = () => void;

/**
 * Плагин редактора. Объявляется фабрикой, поэтому настройка задаётся
 * аргументом на месте вызова `createEditor`.
 */
export interface EditorPlugin {
    readonly id: string;
    setup(context: EditorContext): PluginTeardown | void;
}

/** Сторы, поверх которых собирается контекст плагина. */
export interface EditorStores {
    readonly document: DocumentStore;
    readonly selection: SelectionStore;
    readonly viewport: ViewportStore;
    readonly tools: ToolStore;
}

/**
 * Реестр плагинов: устанавливает их, собирает вклад для оболочки и умеет снять
 * всё обратно. Каждая регистрация запоминает свой откат, поэтому снятый плагин
 * не оставляет ни типа объекта, ни вкладки, ни слушателя.
 */
export class PluginRegistry {
    public readonly objectTypes = new SceneObjectTypeRegistry();

    public readonly events = new EditorEventBus();

    private readonly installed = new Map<string, PluginTeardown[]>();

    private readonly tabs: PanelTabContribution[] = [];

    private readonly objectToolbars = new Map<string, ObjectToolbarContribution>();

    private readonly actions: ToolbarActionContribution[] = [];

    private readonly overlayComponents: Component[] = [];

    public get overlays(): readonly Component[] {
        return [...this.overlayComponents];
    }

    public constructor(
        private readonly stores: EditorStores,
        private readonly queryClient: QueryClient,
        private readonly notifyUser: (message: string) => void = () => undefined,
        private readonly snapshot: (options?: ExportOptions) => Promise<Blob> = () =>
            Promise.reject(new Error('Холст ещё не смонтирован: снимать нечего.')),
        private readonly readColor: (point: Point) => string | null = () => null,
    ) {}

    /**
     * Установить плагин. Повторная установка того же идентификатора запрещена:
     * состав плагинов задаётся один раз при монтировании.
     */
    public install(plugin: EditorPlugin): void {
        if (this.installed.has(plugin.id)) {
            throw new Error(`Плагин «${plugin.id}» уже установлен.`);
        }

        const teardowns: PluginTeardown[] = [];

        this.installed.set(plugin.id, teardowns);

        const ownTeardown = plugin.setup(this.createContext(teardowns));

        if (typeof ownTeardown === 'function') {
            teardowns.push(ownTeardown);
        }
    }

    /** Вкладки боковой панели в порядке показа. */
    public get panelTabs(): readonly PanelTabContribution[] {
        return [...this.tabs].sort((left, right) => (left.order ?? 0) - (right.order ?? 0));
    }

    /** Действия общей части тулбара в порядке показа. */
    public get toolbarActions(): readonly ToolbarActionContribution[] {
        return [...this.actions].sort((left, right) => (left.order ?? 0) - (right.order ?? 0));
    }

    /** Контролы тулбара для этого типа объекта. */
    public objectToolbar(objectType: string): Component | null {
        return this.objectToolbars.get(objectType)?.controls ?? null;
    }

    /** Идентификаторы установленных плагинов. */
    public get installedIds(): readonly string[] {
        return [...this.installed.keys()];
    }

    /**
     * Снять вклад всех плагинов. Откаты выполняются в обратном порядке
     * установки: снятое позже может опираться на снятое раньше.
     */
    public destroy(): void {
        for (const teardowns of [...this.installed.values()].reverse()) {
            for (const teardown of [...teardowns].reverse()) {
                teardown();
            }
        }

        this.installed.clear();
        this.events.clear();
    }

    private createContext(teardowns: PluginTeardown[]): EditorContext {
        return {
            document: this.stores.document,
            selection: this.stores.selection,
            viewport: this.stores.viewport,
            tools: this.stores.tools,
            queryClient: this.queryClient,
            notify: (message) => {
                this.notifyUser(message);
            },
            exportImage: (exportOptions) => this.snapshot(exportOptions),
            pickColor: (point) => this.readColor(point),
            serializeDocument: (document) => serializeDocument(document, this.objectTypes),
            parseDocument: (raw) => deserializeDocument(raw, this.objectTypes),
            registerObjectType: (type) => {
                teardowns.push(this.objectTypes.register(type));
            },
            registerCanvasTool: (tool) => {
                teardowns.push(this.stores.tools.register(tool));
            },
            registerOverlay: (component) => {
                this.overlayComponents.push(component);
                teardowns.push(() => remove(this.overlayComponents, component));
            },
            registerPanelTab: (tab) => {
                this.tabs.push(tab);
                teardowns.push(() => remove(this.tabs, tab));
            },
            registerObjectToolbar: (toolbar) => {
                this.objectToolbars.set(toolbar.objectType, toolbar);
                teardowns.push(() => {
                    if (this.objectToolbars.get(toolbar.objectType) === toolbar) {
                        this.objectToolbars.delete(toolbar.objectType);
                    }
                });
            },
            registerToolbarAction: (action) => {
                this.actions.push(action);
                teardowns.push(() => remove(this.actions, action));
            },
            on: (event, handler) => {
                const off = this.events.on(event, handler);

                teardowns.push(off);

                return off;
            },
        };
    }
}

function remove<T>(items: T[], item: T): void {
    const index = items.indexOf(item);

    if (index !== -1) {
        items.splice(index, 1);
    }
}
