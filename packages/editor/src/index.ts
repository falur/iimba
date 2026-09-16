import './styles.css';

export { createEditor } from './create-editor.ts';
export type { DraftOptions, EditorHandle, EditorOptions } from './create-editor.ts';

export { addObject, moveObject, removeObject, resizeCanvas, updateObject } from './core/commands.ts';
export { createDocument, createSceneObject, findObject, indexOfObject } from './core/document.ts';
export type {
    CanvasSettings,
    EditorDocument,
    SceneObject,
    SceneObjectChanges,
    SceneObjectDraft,
    SceneObjectId,
} from './core/document.ts';
export { createEventBus } from './core/events.ts';
export type { Disposer, EditorEventMap, EditorEventName, EventBus } from './core/events.ts';
export { createHistory, defaultHistoryLimit } from './core/history.ts';
export type { History } from './core/history.ts';
export { createExtensionRegistry, setupPlugins } from './core/plugins.ts';
export type {
    EditorContext,
    EditorPlugin,
    ExtensionRegistry,
    InspectorSection,
    PanelContribution,
    SceneObjectDefinition,
    ToolbarItem,
} from './core/plugins.ts';
export { createSelection } from './core/selection.ts';
export type { SelectionModel } from './core/selection.ts';
export {
    deserializeDocument,
    documentFormatVersion,
    serializeDocument,
} from './core/serialization.ts';
export type {
    DocumentReadResult,
    SerializedDocument,
    SerializedObject,
} from './core/serialization.ts';
export { createEditorStore } from './core/store.ts';
export type { EditorStore, EditorStoreOptions } from './core/store.ts';
export {
    clampScale,
    defaultFitPadding,
    defaultScaleLimits,
    fitViewport,
    panViewport,
    toScenePoint,
    toScreenPoint,
    zoomViewport,
} from './core/viewport.ts';
export type {
    EditorView,
    ExportImageOptions,
    Point,
    ScaleLimits,
    Size,
    Viewport,
} from './core/viewport.ts';
export type { Renderer, RendererOptions, SceneNode } from './renderer/renderer.ts';
export { button, element, tab } from './shell/elements.ts';
export { clearDraft, defaultDraftKey, readDraft, writeDraft } from './storage/draft.ts';
export type { DraftReadResult, DraftStorage } from './storage/draft.ts';
export { canvasSizePlugin } from './plugins/canvas-size.ts';
export type { CanvasSizeOptions } from './plugins/canvas-size.ts';
export { createImageObject, imageObjectTypeId, imagePlugin } from './plugins/image.ts';
export type { ImagePayload, ImagePluginOptions } from './plugins/image.ts';
export { layersPlugin } from './plugins/layers.ts';
export { textObjectTypeId, textPlugin } from './plugins/text.ts';
export type { TextPayload, TextPluginOptions } from './plugins/text.ts';
export {
    canvasSideLimits,
    defaultCanvasPresets,
    normalizeCanvasSize,
} from './plugins/support/canvas-presets.ts';
export type { CanvasPreset } from './plugins/support/canvas-presets.ts';
export {
    defaultImageMaxBytes,
    defaultImageTypes,
    formatBytes,
    rejectImageFile,
} from './plugins/support/image-file.ts';
export type { CheckedFile, ImageFileLimits } from './plugins/support/image-file.ts';
export { fitIntoCanvas, placeOnCanvas } from './plugins/support/image-fitting.ts';
export type { FitMode, Placement } from './plugins/support/image-fitting.ts';
export { listedLayers, toDocumentIndex, toListIndex } from './plugins/support/layer-order.ts';
export { exportPlugin } from './plugins/export.ts';
export type { ExportPluginOptions } from './plugins/export.ts';
export {
    clampExportScale,
    defaultExportBaseName,
    defaultExportFormats,
    defaultMaxExportScale,
    exportFileName,
    normalizeExportSettings,
} from './plugins/support/export-file.ts';
export type { ExportFormat, ExportLimits, ExportSettings } from './plugins/support/export-file.ts';
export { formatPrice, generationsPlugin } from './plugins/generations/generations.ts';
export type { GenerationsPluginOptions } from './plugins/generations/generations.ts';
export { createGenerationsState, defaultPollIntervalMs } from './plugins/generations/state.ts';
export type {
    GenerationsSnapshot,
    GenerationsState,
    GenerationsStateOptions,
    LaunchPhase,
    Scheduler,
} from './plugins/generations/state.ts';
export { isFinished } from './plugins/generations/types.ts';
export type {
    GenerationImage,
    GenerationMode,
    GenerationModel,
    GenerationModelParameter,
    GenerationPage,
    GenerationRecord,
    GenerationRequest,
    GenerationsAdapter,
    GenerationStatus,
    PriceEstimate,
    StartResult,
} from './plugins/generations/types.ts';
