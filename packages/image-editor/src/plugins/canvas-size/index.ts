import { Frame } from '@lucide/vue';
import { h } from 'vue';
import type { EditorContext, EditorPlugin } from '../../core/plugins';
import CanvasSizePanel from './CanvasSizePanel.vue';
import type { CanvasPreset } from './presets';
import { DEFAULT_CANVAS_PRESETS } from './presets';

/** Настройки плагина размера холста. */
export interface CanvasSizePluginOptions {
    /** Готовые размеры холста. Свои стороны пользователь задаёт всегда. */
    readonly presets?: readonly CanvasPreset[];
    /** Место вкладки в ленте. */
    readonly order?: number;
}

/**
 * Размер холста: пресеты и произвольные стороны. Объекты остаются на прежних
 * местах сцены — холст меняет рамку кадра, а не содержимое.
 */
export function canvasSizePlugin(options: CanvasSizePluginOptions = {}): EditorPlugin {
    const presets = options.presets ?? DEFAULT_CANVAS_PRESETS;

    return {
        id: 'canvas-size',
        setup(context: EditorContext) {
            context.registerPanelTab({
                id: 'canvas-size',
                title: 'Холст',
                canvasSettings: true,
                icon: Frame,
                order: options.order ?? 40,
                panel: () => h(CanvasSizePanel, { presets }),
            });
        },
    };
}

export type { CanvasPreset } from './presets';
export {
    DEFAULT_CANVAS_PRESETS,
    MAX_CANVAS_SIDE,
    MIN_CANVAS_SIDE,
    normalizeCanvasSide,
} from './presets';
