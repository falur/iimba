import { Image as ImageIcon } from '@lucide/vue';
import { h } from 'vue';
import type { EditorContext, EditorPlugin } from '../../core/plugins';
import type { ImageFileRules } from './files';
import { DEFAULT_ACCEPTED_TYPES, DEFAULT_MAX_BYTES } from './files';
import ImagePanel from './ImagePanel.vue';
import ImageToolbar from './ImageToolbar.vue';
import { IMAGE_OBJECT_TYPE, imageObjectType } from './image-object';
import { insertImageFiles } from './insert';

/** Настройки плагина изображений. */
export interface ImagePluginOptions {
    /** Разрешённые типы файла. */
    readonly acceptedTypes?: readonly string[];
    /** Наибольший размер файла в байтах. */
    readonly maxBytes?: number;
    /** Место вкладки в ленте. */
    readonly order?: number;
}

/**
 * Изображение с устройства: выбором в панели и перетаскиванием на холст,
 * где точка вставки берётся из-под указателя. В тулбаре изображения — замена
 * файла и вписывание в холст по стороне или заполнением.
 */
export function imagePlugin(options: ImagePluginOptions = {}): EditorPlugin {
    const rules: ImageFileRules = {
        acceptedTypes: options.acceptedTypes ?? DEFAULT_ACCEPTED_TYPES,
        maxBytes: options.maxBytes ?? DEFAULT_MAX_BYTES,
    };

    return {
        id: 'image',
        setup(context: EditorContext) {
            context.registerObjectType(
                imageObjectType((message) => {
                    context.notify(message);
                }),
            );

            context.registerPanelTab({
                id: 'image',
                title: 'Файл',
                icon: ImageIcon,
                order: options.order ?? 20,
                panel: () =>
                    h(ImagePanel, {
                        rules,
                        onFiles: (files: readonly File[]) => {
                            void insertImageFiles(context, files, rules, null);
                        },
                    }),
            });

            context.registerObjectToolbar({
                objectType: IMAGE_OBJECT_TYPE,
                controls: () => h(ImageToolbar, { rules }),
            });

            context.on('canvas:drop', (payload) => {
                void insertImageFiles(context, payload.files, rules, payload.point);
            });
        },
    };
}

export type { ImageFileRules, InspectedFile, FileCheck } from './files';
export { DEFAULT_ACCEPTED_TYPES, DEFAULT_MAX_BYTES, checkImageFile } from './files';
export type { ImageFitMode } from './fitting';
export { fitImageToCanvas, placeImageAt } from './fitting';
export type { ImageObjectData } from './image-object';
export { IMAGE_OBJECT_TYPE } from './image-object';
export { insertImage } from './insert';
