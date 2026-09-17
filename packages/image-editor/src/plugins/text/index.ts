import { Type } from '@lucide/vue';
import { h } from 'vue';
import { addObject } from '../../core/commands';
import { createSceneObject } from '../../core/document';
import type { EditorContext, EditorPlugin } from '../../core/plugins';
import { createObjectId } from '../object-id';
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

/** Шрифты по умолчанию: те, что есть в системе у большинства. */
export const DEFAULT_FONTS: readonly string[] = [
    'Inter, system-ui, sans-serif',
    'Georgia, serif',
    'Courier New, monospace',
];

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
            context.registerObjectType(textObjectType(context.document));

            context.registerPanelTab({
                id: 'text',
                title: 'Текст',
                icon: Type,
                order: options.order ?? 10,
                panel: () =>
                    h(TextPanel, {
                        onAdd: () => {
                            addText(context, defaults);
                        },
                    }),
            });

            context.registerObjectToolbar({
                objectType: TEXT_OBJECT_TYPE,
                controls: () => h(TextToolbar, { fonts }),
            });
        },
    };
}

/** Новая надпись в середине холста. */
function addText(context: EditorContext, defaults: TextObjectData): void {
    const canvas = context.document.document.canvas;
    const width = Math.round(canvas.width * 0.6);
    const height = Math.round(defaults.fontSize * 1.4);
    const id = createObjectId(TEXT_OBJECT_TYPE);

    context.document.apply((document) =>
        addObject(
            document,
            createSceneObject<TextObjectData>({
                id,
                type: TEXT_OBJECT_TYPE,
                data: { ...defaults },
                name: defaults.text,
                x: Math.round((canvas.width - width) / 2),
                y: Math.round((canvas.height - height) / 2),
                width,
                height,
            }),
        ),
    );

    context.selection.select([id]);
}

export type { TextAlign, TextObjectData, TextWeight } from './text-object';
export { DEFAULT_TEXT_DATA, TEXT_OBJECT_TYPE } from './text-object';
