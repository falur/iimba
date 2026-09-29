import { QueryClient, VueQueryPlugin } from '@tanstack/vue-query';
import { createPinia } from 'pinia';
import { createApp, ref, shallowRef, watch } from 'vue';
import EditorShell from './components/EditorShell.vue';
import type { EditorDocument } from './core/document';
import type { DraftStorage } from './core/draft';
import {
    DRAFT_STORAGE_KEY,
    browserStorage,
    discardDraft,
    readDraft,
    saveDraft,
} from './core/draft';
import type { EditorStores } from './core/plugins';
import { PluginRegistry } from './core/plugins';
import type { Point } from './core/viewport';
import type { ExportOptions, SceneRenderer } from './renderer/scene-renderer';
import type { EditorSession } from './session';
import { editorSessionKey } from './session';
import { useDocumentStore } from './stores/document-store';
import { useSelectionStore } from './stores/selection-store';
import { useToolStore } from './stores/tool-store';
import { useViewportStore } from './stores/viewport-store';
import './styles/index.css';
import type { CreateEditorOptions, EditorHandle } from './types';

export type { CreateEditorOptions, EditorHandle } from './types';
export type { CanvasSettings, EditorDocument, SceneObject, SceneObjectBase } from './core/document';
export {
    DOCUMENT_VERSION,
    createEmptyDocument,
    createSceneObject,
    findObject,
    indexOfObject,
} from './core/document';
export type { LayerMove, SceneObjectChanges } from './core/commands';
export {
    addObject,
    removeObject,
    reorderObject,
    updateCanvas,
    updateObject,
} from './core/commands';
export { DEFAULT_HISTORY_DEPTH, DocumentHistory } from './core/history';
export type { DocumentChange, DocumentListener } from './core/editor-core';
export { EditorCore } from './core/editor-core';
export type { EditorEventHandler, EditorEventMap } from './core/events';
export { EditorEventBus } from './core/events';
export type { SceneObjectRenderer, SceneObjectType } from './core/object-types';
export { SceneObjectTypeRegistry } from './core/object-types';
export type {
    CanvasInput,
    CanvasInputTarget,
    CanvasTool,
    CanvasToolPointer,
} from './core/canvas-tools';
export { CanvasToolRegistry, DEFAULT_CANVAS_CURSOR, canvasInputTarget } from './core/canvas-tools';
export type {
    DeserializationResult,
    SerializedDocument,
    SerializedSceneObject,
} from './core/serialization';
export { deserializeDocument, serializeDocument } from './core/serialization';
export type { Bounds, Guide, SnapResult } from './core/snapping';
export { SNAP_THRESHOLD, snapBounds } from './core/snapping';
export type { Point, Size, ViewportState } from './core/viewport';
export {
    FIT_PADDING,
    MAX_SCALE,
    MIN_SCALE,
    clampScale,
    fitToContainer,
    toScenePoint,
    toScreenPoint,
    zoomAt,
} from './core/viewport';
export type { DraftStorage } from './core/draft';
export { DRAFT_STORAGE_KEY, discardDraft, readDraft, saveDraft } from './core/draft';
export type {
    EditorContext,
    EditorPlugin,
    EditorStores,
    ObjectToolbarContribution,
    PanelTabContribution,
    PluginTeardown,
    ToolbarActionContribution,
} from './core/plugins';
export { PluginRegistry } from './core/plugins';
export type { ExportOptions, SceneRendererOptions } from './renderer/scene-renderer';
export { SceneRenderer } from './renderer/scene-renderer';
export type { CanvasSizePluginOptions } from './plugins/canvas-size';
export { canvasSizePlugin } from './plugins/canvas-size';
export type { CanvasPreset } from './plugins/canvas-size';
export {
    DEFAULT_CANVAS_PRESETS,
    MAX_CANVAS_SIDE,
    MIN_CANVAS_SIDE,
    normalizeCanvasSide,
} from './plugins/canvas-size';
export type { LayersPluginOptions } from './plugins/layers';
export { layersPlugin } from './plugins/layers';
export {
    documentIndexForListDrop,
    documentIndexFromListIndex,
    listIndexFromDocumentIndex,
} from './plugins/layers';
export type { ImagePluginOptions } from './plugins/image';
export { imagePlugin } from './plugins/image';
export type {
    FileCheck,
    GalleryAdapter,
    GalleryImage,
    GalleryPage,
    GalleryUploadOutcome,
    GalleryUploadResult,
    ImageFileRules,
    ImageFitMode,
    ImageObjectData,
    InspectedFile,
} from './plugins/image';
export {
    DEFAULT_ACCEPTED_TYPES,
    DEFAULT_MAX_BYTES,
    GALLERY_QUERY_ROOT,
    IMAGE_OBJECT_TYPE,
    checkImageFile,
    fitImageToCanvas,
    flattenGalleryPages,
    galleryPageQuery,
    galleryQueryKey,
    galleryUsage,
    insertGalleryImage,
    insertImage,
    placeImageAt,
    refreshGallery,
    shouldUpload,
    uploadToGallery,
} from './plugins/image';
export type { TextPluginOptions } from './plugins/text';
export { DEFAULT_FONTS, textPlugin } from './plugins/text';
export type { TextAlign, TextObjectData, TextWeight, TextEffects } from './plugins/text';
export { DEFAULT_TEXT_DATA, TEXT_OBJECT_TYPE } from './plugins/text';
export type { DrawingPluginOptions } from './plugins/drawing';
export { drawingPlugin } from './plugins/drawing';
export type {
    DrawingSettingKey,
    DrawingSettingValue,
    DrawingSettings,
    EyedropperDependencies,
    LineStyle,
    PathSegment,
    ShapeDraft,
    ShapeGeometry,
    ShapeKind,
    ShapeObjectData,
    ShapePart,
    ShapeSize,
    ShapeToolDependencies,
    StrokeObjectData,
} from './plugins/drawing';
export {
    BRUSH_TOOL_ID,
    DEFAULT_DRAWING_SETTINGS,
    DEFAULT_STROKE_DATA,
    ERASABLE_OBJECT_TYPES,
    ERASER_TOOL_ID,
    EYEDROPPER_TOOL_ID,
    LINE_STYLES,
    LINE_STYLE_LABELS,
    MAX_GRID_LINES,
    MAX_SHAPE_SIDES,
    MAX_STROKE_WIDTH,
    MIN_GRID_LINES,
    MIN_SHAPE_SIDES,
    MIN_STROKE_WIDTH,
    SHAPE_KINDS,
    SHAPE_KIND_LABELS,
    SHAPE_LAYER_NAME,
    SHAPE_OBJECT_TYPE,
    SHAPE_TOOL_ID,
    STROKE_LAYER_NAME,
    STROKE_OBJECT_TYPE,
    brushTool,
    changeObjectSetting,
    closesCurve,
    curveFromPoints,
    dashPattern,
    eraserTool,
    eyedropperTool,
    hasFill,
    isDrawnByClicks,
    isErasable,
    isShapeKind,
    objectSettingKeys,
    readObjectSetting,
    normalizeStrokePoints,
    objectsUnderEraser,
    opacityFromTransparency,
    parseLineStyle,
    parseShapeData,
    parseStrokeData,
    serializeShapeData,
    serializeStrokeData,
    shapeFromDrag,
    shapeGeometry,
    shapeObjectType,
    shapeTool,
    simplifyPoints,
    smoothPoint,
    strokeObjectType,
    transparencyFromOpacity,
    visibleSettingKeys,
} from './plugins/drawing';
export type { ExportPluginOptions } from './plugins/export';
export { exportPlugin } from './plugins/export';
export type { ExportFormat, ExportScaleLimits, ExportSettings } from './plugins/export';
export {
    DEFAULT_EXPORT_FORMATS,
    DEFAULT_MAX_EXPORT_SCALE,
    DEFAULT_MIN_EXPORT_SCALE,
    MAX_EXPORT_QUALITY,
    MIN_EXPORT_QUALITY,
    clampExportQuality,
    clampExportScale,
    downloadBlob,
    exportFileExtension,
    exportFileName,
    resolveExportFormat,
} from './plugins/export';
export type { GenerationsPluginOptions } from './plugins/generations';
export { DEFAULT_POLL_INTERVAL_MS, generationsPlugin } from './plugins/generations';
export type {
    Generation,
    GenerationEstimate,
    GenerationEstimateRequest,
    GenerationImage,
    GenerationSourceImage,
    GenerationModel,
    GenerationModelParameter,
    GenerationPage,
    GenerationParameter,
    GenerationRunState,
    GenerationStartRequest,
    GenerationStartResult,
    GenerationStatus,
    GenerationsAdapter,
} from './plugins/generations';
export {
    GENERATIONS_QUERY_ROOT,
    estimateQuery,
    estimateQueryKey,
    flattenGenerationPages,
    generationQueryKey,
    generationStatusQuery,
    generationsPageQuery,
    generationsQueryKey,
    isFinishedStatus,
    isInsertable,
    modelsQuery,
    modelsQueryKey,
    runStateOf,
    shouldPollGeneration,
} from './plugins/generations';
export type { StockPluginOptions } from './plugins/stock';
export { stockPlugin } from './plugins/stock';
export type {
    StockAdapter,
    StockImage,
    StockImageOrder,
    StockImagePage,
    StockImageType,
    StockImportOutcome,
    StockPages,
    StockSearchRequest,
    StockState,
} from './plugins/stock';
export {
    DEFAULT_STOCK_ORDER,
    STOCK_IMAGE_ORDERS,
    STOCK_IMAGE_TYPES,
    STOCK_ORDER_LABELS,
    STOCK_QUERY_ROOT,
    STOCK_STALE_TIME_MS,
    STOCK_TYPE_LABELS,
    createStockState,
    flattenStockPages,
    importAndInsertStockImage,
    importStockImage,
    isSearchPending,
    normalizeStockQuery,
    previousStockPages,
    stockPageQuery,
    stockQueryKey,
    stockRefusal,
} from './plugins/stock';
export type { ProjectsPluginOptions } from './plugins/projects';
export { projectsPlugin } from './plugins/projects';
export type {
    Autosave,
    AutosaveOptions,
    Defer,
    EditorProject,
    ProjectDocument,
    ProjectPage,
    ProjectSaveState,
    ProjectSaved,
    ProjectsAdapter,
    ProjectsSession,
    ProjectsSessionOptions,
    ProjectsState,
} from './plugins/projects';
export {
    DEFAULT_AUTOSAVE_DELAY_MS,
    PROJECTS_QUERY_ROOT,
    PROJECT_SAVE_LABELS,
    UNTITLED_PROJECT_NAME,
    createAutosave,
    createProjectsSession,
    createProjectsState,
    flattenProjectPages,
    formatUpdatedAt,
    freshestProject,
    projectsPageQuery,
    projectsQueryKey,
    refreshProjects,
} from './plugins/projects';
export type { CanvasDropPayload } from './core/events';
export type { EditorSession } from './session';
export { editorSessionKey } from './session';
export { useEditorSession } from './composables/use-editor-session';
export type { DocumentStore } from './stores/document-store';
export type { SelectionStore } from './stores/selection-store';
export type { ToolStore } from './stores/tool-store';
export type { ViewportStore } from './stores/viewport-store';
export { useDocumentStore } from './stores/document-store';
export { useSelectionStore } from './stores/selection-store';
export { useToolStore } from './stores/tool-store';
export { useViewportStore } from './stores/viewport-store';

/**
 * Смонтировать редактор в контейнер. Приложение Vue, хранилище Pinia и клиент
 * TanStack Query у каждого редактора свои: два редактора на одной странице
 * не делят ни состояние, ни кэш запросов, ни события.
 *
 * Состав плагинов задаётся здесь и только здесь: включает плагин само его
 * присутствие в списке, а уничтожение редактора снимает вклад каждого из них.
 */
export function createEditor(
    container: HTMLElement,
    options: CreateEditorOptions = {},
): EditorHandle {
    const app = createApp(EditorShell);
    const pinia = createPinia();
    const queryClient = new QueryClient();

    app.use(pinia);
    app.use(VueQueryPlugin, { queryClient });

    const stores: EditorStores = {
        document: useDocumentStore(pinia),
        selection: useSelectionStore(pinia),
        viewport: useViewportStore(pinia),
        tools: useToolStore(pinia),
    };

    const messages = ref<string[]>([]);
    const renderer = shallowRef<SceneRenderer | null>(null);

    const notify = (message: string): void => {
        messages.value = [...messages.value, message];
    };

    const snapshot = async (exportOptions?: ExportOptions): Promise<Blob> => {
        const scene = renderer.value;

        if (scene === null) {
            throw new Error('Холст ещё не смонтирован: снимать нечего.');
        }

        return scene.exportImage(exportOptions);
    };

    const pickColor = (point: Point): string | null => renderer.value?.pickColor(point) ?? null;

    const registry = new PluginRegistry(stores, queryClient, notify, snapshot, pickColor);

    const draftKey = options.draftKey ?? DRAFT_STORAGE_KEY;
    const draftStorage: DraftStorage | null =
        options.draftStorage === undefined ? browserStorage() : options.draftStorage;

    const pendingDraft = ref<EditorDocument | null>(null);
    const fullscreenTarget = shallowRef<HTMLElement | null>(null);
    const isFullscreen = ref(false);

    const session: EditorSession = {
        stores,
        registry,
        queryClient,
        renderer,
        draftStorage,
        pendingDraft,
        messages,
        fullscreenTarget,
        activePanelTab: ref<string | null>(null),
        isFullscreen,
        notify,
        dismissMessage(index: number): void {
            messages.value = messages.value.filter((_, position) => position !== index);
        },
        async toggleFullscreen(): Promise<void> {
            await switchFullscreen(fullscreenTarget.value ?? container, isFullscreen);
        },
        continueDraft(): void {
            const draft = pendingDraft.value;

            pendingDraft.value = null;

            if (draft !== null) {
                stores.document.setDocument(draft);
            }
        },
        startFresh(): void {
            pendingDraft.value = null;

            if (draftStorage !== null) {
                discardDraft(draftStorage, draftKey);
            }
        },
    };

    if (options.document !== undefined) {
        stores.document.setDocument(options.document);
    }

    // Плагины ставятся до чтения черновика: типы объектов приносят они,
    // а без зарегистрированного типа объект черновика был бы отброшен.
    for (const plugin of options.plugins ?? []) {
        registry.install(plugin);
    }

    if (options.document === undefined && draftStorage !== null) {
        const draft = readDraft(draftStorage, registry.objectTypes, draftKey);

        if (draft !== null) {
            pendingDraft.value = draft.document;

            for (const warning of draft.warnings) {
                session.notify(warning);
            }
        }
    }

    const stopDocumentEvents = stores.document.core.subscribe((document: EditorDocument) => {
        registry.events.emit('document:changed', document);

        // Черновик сохраняется после завершённой транзакции: снимок посреди
        // перетаскивания записал бы в хранилище недоделанное действие.
        if (draftStorage !== null && !stores.document.core.isTransactionOpen) {
            saveDraft(draftStorage, document, registry.objectTypes, draftKey);
        }
    });

    const stopSelectionEvents = watch(
        () => stores.selection.selectedIds,
        (selectedIds) => {
            registry.events.emit('selection:changed', selectedIds);
        },
    );

    const stopFullscreenSync = watchFullscreenExit(container, isFullscreen);

    app.provide(editorSessionKey, session);
    app.mount(container);

    let isDestroyed = false;

    return {
        getDocument: () => stores.document.document,
        setDocument: (document: EditorDocument) => {
            stores.document.setDocument(document);
        },
        exportImage: snapshot,
        toggleFullscreen: () => session.toggleFullscreen(),
        on: (event, handler) => registry.events.on(event, handler),
        destroy(): void {
            if (isDestroyed) {
                return;
            }

            isDestroyed = true;

            registry.events.emit('editor:destroyed', undefined);
            stopFullscreenSync();
            stopSelectionEvents();
            stopDocumentEvents();
            registry.destroy();
            stores.tools.destroy();
            app.unmount();
            container.innerHTML = '';
        },
    };
}

/**
 * Развернуть элемент на весь экран или вернуть его обратно. Там, где браузер
 * Fullscreen API не даёт, редактор занимает весь видимый экран средствами
 * разметки: поведение и выход из режима одинаковы в обоих случаях.
 */
async function switchFullscreen(
    target: HTMLElement,
    isFullscreen: { value: boolean },
): Promise<void> {
    const ownerDocument = target.ownerDocument;

    if (isFullscreen.value) {
        isFullscreen.value = false;

        if (ownerDocument.fullscreenElement !== null) {
            try {
                await ownerDocument.exitFullscreen();
            } catch {
                // Браузер отказал в выходе: разметочный режим уже снят.
            }
        }

        return;
    }

    try {
        await target.requestFullscreen();
    } catch {
        // Fullscreen API недоступен: остаётся режим на весь видимый экран.
    }

    isFullscreen.value = true;
}

/**
 * Выход из полного экрана средствами браузера — по Escape или кнопке — снимает
 * и разметочный режим: иначе редактор остался бы развёрнутым в обычной странице.
 */
function watchFullscreenExit(container: HTMLElement, isFullscreen: { value: boolean }): () => void {
    const ownerDocument = container.ownerDocument;

    const onChange = (): void => {
        if (ownerDocument.fullscreenElement === null) {
            isFullscreen.value = false;
        }
    };

    ownerDocument.addEventListener('fullscreenchange', onChange);

    return () => {
        ownerDocument.removeEventListener('fullscreenchange', onChange);
    };
}
