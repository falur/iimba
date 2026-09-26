import { Type, Sparkles } from '@lucide/vue';
import { DEFAULT_FONTS } from './fonts';
export { DEFAULT_FONTS } from './fonts';
import TextEffectsPanel from './TextEffectsPanel.vue';
import { h } from 'vue';
import type { EditorContext, EditorPlugin } from '../../core/plugins';
import { insertTextPreset, type TextPreset } from './presets';
import TextPanel from './TextPanel.vue';
import TextToolbar from './TextToolbar.vue';
import type { TextObjectData } from './text-object';
import { DEFAULT_TEXT_DATA, TEXT_OBJECT_TYPE, textObjectType } from './text-object';

/** Настройки плагина надписей. */
export interface TextPluginOptions {
    /** Шрифты, из которых выбирает пользователь. */
    readonly fonts?: readonly string[];
    /** Значения новой надписи. */
    readonly defaults?: Partial<TextObjectData>;
    /** Место вкладки в ленте. */
    readonly order?: number;
}

/**
 * Надписи на холсте: добавление из панели, правка по двойному щелчку прямо
 * на холсте, а шрифт, размер, цвет, начертание и выравнивание — в тулбаре
 * выделенной надписи.
 */
export function textPlugin(options: TextPluginOptions = {}): EditorPlugin {
    const fonts = options.fonts ?? DEFAULT_FONTS;
    const defaults: TextObjectData = { ...DEFAULT_TEXT_DATA, ...options.defaults };

    return {
        id: 'text',
        setup(context: EditorContext) {
            context.registerObjectType(textObjectType(context.document, context.notify));

            context.registerPanelTab({
                id: 'text',
                title: 'Текст',
                icon: Type,
                order: options.order ?? 10,
                panel: () =>
                    h(TextPanel, {
                        onAdd: (preset: TextPreset) => {
                            insertTextPreset(preset, defaults, context.document, context.selection);
                        },
                    }),
            });

            context.registerPanelTab({
                id: 'text-effects',
                contextualObjectType: TEXT_OBJECT_TYPE,
                title: 'Эффекты',
                icon: Sparkles,
                order: (options.order ?? 10) + 1,
                panel: TextEffectsPanel,
            });

            context.registerObjectToolbar({
                objectType: TEXT_OBJECT_TYPE,
                controls: () => h(TextToolbar, { fonts }),
            });
        },
    };
}

export type { TextEffects } from './text-data';
export type { TextAlign, TextObjectData, TextWeight } from './text-object';
export { DEFAULT_TEXT_DATA, TEXT_OBJECT_TYPE } from './text-object';
