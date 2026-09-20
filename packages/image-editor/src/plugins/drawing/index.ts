import { Brush } from '@lucide/vue';
import { h, reactive, watch, watchEffect } from 'vue';
import type { EditorContext, EditorPlugin } from '../../core/plugins';
import type { Point } from '../../core/viewport';
import { brushTool } from './brush-tool';
import { circleCursor } from './cursors';
import DrawingPanel from './DrawingPanel.vue';
import DrawingToolbar from './DrawingToolbar.vue';
import { eraserTool } from './eraser-tool';
import { eyedropperTool } from './eyedropper-tool';
import type { DrawingSettings } from './settings';
import { DEFAULT_DRAWING_SETTINGS } from './settings';
import { SHAPE_OBJECT_TYPE } from './shape-data';
import { shapeObjectType } from './shape-object';
import { shapeTool } from './shape-tool';
import { STROKE_OBJECT_TYPE } from './stroke-data';
import { strokeObjectType } from './stroke-object';
import { BRUSH_TOOL_ID, ERASER_TOOL_ID, EYEDROPPER_TOOL_ID } from './tool-ids';

/** Настройки плагина рисования. */
export interface DrawingPluginOptions {
    /** Начальные значения панели. */
    readonly defaults?: Partial<DrawingSettings>;
    /** Место вкладки в ленте. */
    readonly order?: number;
}

/** Инструменты, которые ведут холст кругом в свою толщину. */
const CIRCLE_CURSOR_TOOLS: readonly string[] = [BRUSH_TOOL_ID, ERASER_TOOL_ID];

/**
 * Рисование на холсте: кисть, ластик, пипетка и фигуры. Нарисованное становится
 * обычным объектом сцены, поэтому выделение, слои, история, черновик
 * и скачивание работают с ним существующими средствами.
 */
export function drawingPlugin(options: DrawingPluginOptions = {}): EditorPlugin {
    return {
        id: 'drawing',
        setup(context: EditorContext) {
            const settings = reactive<DrawingSettings>({
                ...DEFAULT_DRAWING_SETTINGS,
                ...options.defaults,
            });

            // Инструмент, выбранный до пипетки: к нему редактор возвращается,
            // как только цвет взят.
            let previousToolId: string | null = null;

            const stopPreviousTool = watch(
                () => context.tools.activeToolId,
                (activeToolId, formerToolId) => {
                    if (activeToolId === EYEDROPPER_TOOL_ID) {
                        previousToolId = formerToolId ?? null;
                    }
                },
            );

            context.registerObjectType(strokeObjectType());
            context.registerObjectType(shapeObjectType());
            context.registerCanvasTool(brushTool(context.document, settings));
            context.registerCanvasTool(eraserTool(context.document, settings));
            context.registerCanvasTool(
                shapeTool({
                    documentStore: context.document,
                    selection: context.selection,
                    settings,
                    finish: () => {
                        context.tools.activate(null);
                    },
                }),
            );
            context.registerCanvasTool(
                eyedropperTool({
                    pickColor: (point: Point) => context.pickColor(point),
                    isOnCanvas: (point: Point) => {
                        const canvas = context.document.document.canvas;

                        return (
                            point.x >= 0 &&
                            point.y >= 0 &&
                            point.x <= canvas.width &&
                            point.y <= canvas.height
                        );
                    },
                    applyColor: (color: string) => {
                        settings.strokeColor = color;
                    },
                    restorePreviousTool: () => {
                        context.tools.activate(previousToolId);
                    },
                    notify: (message: string) => {
                        context.notify(message);
                    },
                }),
            );

            for (const objectType of [STROKE_OBJECT_TYPE, SHAPE_OBJECT_TYPE]) {
                context.registerObjectToolbar({ objectType, controls: DrawingToolbar });
            }

            context.registerPanelTab({
                id: 'drawing',
                title: 'Рисование',
                icon: Brush,
                order: options.order ?? 15,
                panel: () => h(DrawingPanel, { settings }),
            });

            // Курсор кисти и ластика — кружок в их толщину на экране, поэтому он
            // следует и за настройкой толщины, и за масштабом холста.
            const stopCursor = watchEffect(() => {
                const activeToolId = context.tools.activeToolId;

                if (activeToolId !== null && CIRCLE_CURSOR_TOOLS.includes(activeToolId)) {
                    context.tools.setCursor(
                        circleCursor(settings.strokeWidth * context.viewport.scale),
                    );
                }
            });

            return () => {
                stopCursor();
                stopPreviousTool();
            };
        },
    };
}

export type { DrawingSettings, DrawingSettingKey } from './settings';
export { DEFAULT_DRAWING_SETTINGS, visibleSettingKeys } from './settings';
export type { LineStyle } from './line-style';
export { LINE_STYLES, LINE_STYLE_LABELS, dashPattern, parseLineStyle } from './line-style';
export type { StrokeObjectData } from './stroke-data';
export {
    DEFAULT_STROKE_DATA,
    MAX_STROKE_WIDTH,
    MIN_STROKE_WIDTH,
    STROKE_LAYER_NAME,
    STROKE_OBJECT_TYPE,
    opacityFromTransparency,
    parseStrokeData,
    serializeStrokeData,
    transparencyFromOpacity,
} from './stroke-data';
export type { NormalizedStroke } from './geometry';
export {
    distanceToSegment,
    flattenPoints,
    normalizeStrokePoints,
    simplifyPoints,
    smoothPoint,
    unflattenPoints,
} from './geometry';
export { ERASABLE_OBJECT_TYPES, isErasable, objectsUnderEraser } from './eraser';
export type { DrawingSettingValue } from './object-settings';
export { changeObjectSetting, objectSettingKeys, readObjectSetting } from './object-settings';
export { closeThreshold, closesCurve, curveFromPoints } from './curve-draft';
export type { ShapeKind, ShapeObjectData } from './shape-data';
export {
    DEFAULT_SHAPE_DATA,
    MAX_GRID_LINES,
    MAX_SHAPE_SIDES,
    MIN_GRID_LINES,
    MIN_SHAPE_SIDES,
    SHAPE_KINDS,
    SHAPE_KIND_LABELS,
    SHAPE_LAYER_NAME,
    SHAPE_OBJECT_TYPE,
    hasFill,
    isShapeKind,
    parseShapeData,
    serializeShapeData,
} from './shape-data';
export type { PathSegment, ShapeGeometry, ShapePart, ShapeSize } from './shape-geometry';
export { cornerRadiusOf, isDrawnByClicks, shapeGeometry, usesPoints } from './shape-geometry';
export type { ShapeDraft } from './shape-draft';
export { shapeFromDrag } from './shape-draft';
export type { ShapeToolDependencies } from './shape-tool';
export { shapeTool } from './shape-tool';
export { shapeObjectType } from './shape-object';
export { SHAPE_KIND_ICONS } from './shape-icons';
export type { EyedropperDependencies } from './eyedropper-tool';
export { brushTool } from './brush-tool';
export { eraserTool } from './eraser-tool';
export { eyedropperTool } from './eyedropper-tool';
export { strokeObjectType } from './stroke-object';
export { BRUSH_TOOL_ID, ERASER_TOOL_ID, EYEDROPPER_TOOL_ID, SHAPE_TOOL_ID } from './tool-ids';
