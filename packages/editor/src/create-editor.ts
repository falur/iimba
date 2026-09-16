import type { EditorDocument, SceneObject } from './core/document.ts';
import { createDocument, findObject } from './core/document.ts';
import type { Disposer, EditorEventMap, EditorEventName } from './core/events.ts';
import { createEventBus } from './core/events.ts';
import type { EditorContext, EditorPlugin } from './core/plugins.ts';
import { createExtensionRegistry, setupPlugins } from './core/plugins.ts';
import { createSelection } from './core/selection.ts';
import { createEditorStore } from './core/store.ts';
import type { ExportImageOptions, ScaleLimits } from './core/viewport.ts';
import { createRenderer } from './renderer/renderer.ts';
import { button, element } from './shell/elements.ts';
import { createShell } from './shell/shell.ts';
import type { DraftStorage } from './storage/draft.ts';
import { clearDraft, defaultDraftKey, readDraft, writeDraft } from './storage/draft.ts';

/** Настройки черновика сцены в браузере. */
export type DraftOptions = {
    /** Хранить ли сцену между заходами. По умолчанию — да. */
    readonly enabled?: boolean;
    readonly key?: string;
    /** Хранилище браузера; `null` отключает черновик так же, как `enabled: false`. */
    readonly storage?: DraftStorage | null;
};

/** Настройки монтирования редактора. */
export type EditorOptions = {
    /** Документ, с которого редактор начинает. Переданный документ отменяет вопрос о черновике. */
    readonly document?: EditorDocument;
    /** Состав плагинов: присутствие в списке и включает возможность, и настраивает её. */
    readonly plugins?: readonly EditorPlugin[];
    readonly historyLimit?: number;
    readonly scaleLimits?: ScaleLimits;
    readonly draft?: DraftOptions;
};

/** Управление смонтированным редактором. */
export type EditorHandle = {
    getDocument(): EditorDocument;
    /** Ставит другой документ и начинает историю заново. */
    setDocument(document: EditorDocument): void;
    undo(): boolean;
    redo(): boolean;
    /** Вписывает холст в контейнер целиком. */
    fit(): void;
    /** Снимает холст без служебного слоя и отдаёт data-адрес изображения. */
    exportImage(options?: ExportImageOptions): string;
    toggleFullscreen(): Promise<void>;
    isFullscreen(): boolean;
    /** Показывает пользователю сообщение редактора. */
    notify(message: string): void;
    on<TName extends EditorEventName>(
        name: TName,
        listener: (payload: EditorEventMap[TName]) => void,
    ): Disposer;
    /** Снимает редактор с контейнера и освобождает всё, что он занял. */
    destroy(): void;
};

/** Монтирует редактор в контейнер и возвращает управление им. */
export function createEditor(container: HTMLElement, options: EditorOptions = {}): EditorHandle {
    const shell = createShell(container);
    const store = createEditorStore(options.document ?? createDocument(), {
        ...(options.historyLimit === undefined ? {} : { historyLimit: options.historyLimit }),
    });
    const selection = createSelection(store);
    const registry = createExtensionRegistry();
    const events = createEventBus();
    const renderer = createRenderer({
        container: shell.canvasContainer,
        store,
        selection,
        registry,
        events,
        ...(options.scaleLimits === undefined ? {} : { scaleLimits: options.scaleLimits }),
    });

    const context: EditorContext = { store, selection, registry, events, view: renderer };
    const disposers: Disposer[] = [];

    const undoButton = button('Отменить', () => {
        store.undo();
    });
    const redoButton = button('Повторить', () => {
        store.redo();
    });

    function refreshHistoryButtons(): void {
        undoButton.disabled = !store.canUndo();
        redoButton.disabled = !store.canRedo();
    }

    const coreToolbar = element('div', { className: 'flex shrink-0 items-center gap-1' });

    coreToolbar.append(
        undoButton,
        redoButton,
        button('−', () => renderer.zoomBy(1 / 1.2), 'Отдалить'),
        button('Вписать', () => renderer.fit(), 'Вписать холст в окно'),
        button('+', () => renderer.zoomBy(1.2), 'Приблизить'),
        button('Во весь экран', () => {
            void shell.toggleFullscreen();
        }),
    );

    disposers.push(
        registry.registerToolbarItem({
            id: 'ядро:вид',
            title: 'Отмена, масштаб и полный экран',
            order: -100,
            render: () => coreToolbar,
        }),
    );

    const disposePlugins = setupPlugins(context, options.plugins ?? []);

    disposers.push(disposePlugins);

    function selectedObject(): SceneObject | null {
        const [first] = selection.getSelected();

        return first === undefined ? null : findObject(store.getDocument(), first);
    }

    function refreshShell(): void {
        shell.setToolbarItems(registry.getToolbarItems());
        shell.setPanels(registry.getPanels());
        shell.setInspector(registry.getInspectorSections(), selectedObject());
    }

    const draftOptions = options.draft ?? {};
    const draftKey = draftOptions.key ?? defaultDraftKey;
    const draftStorage =
        draftOptions.enabled === false
            ? null
            : (draftOptions.storage ?? browserStorage());

    disposers.push(
        store.subscribe((document) => {
            refreshHistoryButtons();
            shell.setInspector(registry.getInspectorSections(), selectedObject());
            events.emit('document:changed', { document });

            if (draftStorage !== null) {
                writeDraft(draftStorage, draftKey, document, registry);
            }
        }),
    );

    disposers.push(
        selection.subscribe((selected) => {
            shell.setInspector(registry.getInspectorSections(), selectedObject());
            events.emit('selection:changed', { selected });
        }),
    );

    disposers.push(
        events.on('editor:notice', ({ message }) => {
            shell.notify(message);
        }),
    );

    refreshShell();
    refreshHistoryButtons();

    if (draftStorage !== null && options.document === undefined) {
        void offerDraft(draftStorage, draftKey);
    }

    async function offerDraft(storage: DraftStorage, key: string): Promise<void> {
        const draft = readDraft(storage, key, registry);

        for (const message of draft.messages) {
            shell.notify(message);
        }

        if (draft.document === null || draft.document.objects.length === 0) {
            return;
        }

        const isContinued = await shell.ask(
            'Продолжить черновик прошлого захода? Он хранится только в этом браузере.',
            'Продолжить',
            'Начать заново',
        );

        if (isContinued) {
            store.replaceDocument(draft.document);

            return;
        }

        clearDraft(storage, key);
    }

    return {
        getDocument: () => store.getDocument(),
        setDocument(document: EditorDocument): void {
            store.replaceDocument(document);
        },
        undo: () => store.undo(),
        redo: () => store.redo(),
        fit: () => renderer.fit(),
        exportImage: (exportOptions?: ExportImageOptions) => renderer.exportImage(exportOptions),
        toggleFullscreen: () => shell.toggleFullscreen(),
        isFullscreen: () => shell.isFullscreen(),
        notify: (message: string) => shell.notify(message),
        on: (name, listener) => events.on(name, listener),
        destroy(): void {
            const document = store.getDocument();

            for (const dispose of disposers.reverse()) {
                dispose();
            }

            disposers.length = 0;
            renderer.destroy();
            selection.destroy();
            shell.destroy();
            events.emit('editor:destroyed', { document });
            events.clear();
        },
    };
}

/** Хранилище браузера, если оно доступно: закрытая вкладка его не даёт. */
function browserStorage(): DraftStorage | null {
    try {
        return window.localStorage;
    } catch {
        return null;
    }
}
