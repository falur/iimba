import { Layers } from '@lucide/vue';
import type { EditorContext, EditorPlugin } from '../../core/plugins';
import LayersPanel from './LayersPanel.vue';

/** Настройки плагина слоёв. */
export interface LayersPluginOptions {
    /** Место вкладки в ленте. */
    readonly order?: number;
}

/**
 * Слои: список в обратном порядке с перестановкой, видимостью, блокировкой,
 * переименованием и удалением. Этот же список — доступная альтернатива холсту,
 * поэтому выделение и порядок объектов достижимы с клавиатуры и экранному
 * диктору.
 */
export function layersPlugin(options: LayersPluginOptions = {}): EditorPlugin {
    return {
        id: 'layers',
        setup(context: EditorContext) {
            context.registerPanelTab({
                id: 'layers',
                title: 'Слои',
                icon: Layers,
                order: options.order ?? 30,
                panel: LayersPanel,
            });
        },
    };
}

export {
    documentIndexForListDrop,
    documentIndexFromListIndex,
    listIndexFromDocumentIndex,
} from './layer-order';
