import { Image as ImageIcon, Sparkles } from '@lucide/vue';
import { h } from 'vue';
import type { EditorContext, EditorPlugin } from '../../core/plugins';
import { failureReason } from './failure';
import type { ImageFileRules } from './files';
import { DEFAULT_ACCEPTED_TYPES, DEFAULT_MAX_BYTES } from './files';
import type { GalleryAdapter, GalleryImage } from './gallery-adapter';
import ImagePanel from './ImagePanel.vue';
import ImageToolbar from './ImageToolbar.vue';
import ImageEffectsPanel from './ImageEffectsPanel.vue';
import { IMAGE_OBJECT_TYPE, imageObjectType } from './image-object';
import {
    insertGalleryImage,
    refreshGallery,
    uploadAndInsertFiles,
    uploadGalleryFiles,
} from './insert';

/** Настройки плагина изображений. */
export interface ImagePluginOptions {
    /**
     * Операции галереи пользователя. Настройка обязательная: иначе у вкладки
     * было бы два разных поведения в зависимости от наличия сервера.
     */
    readonly adapter: GalleryAdapter;
    /** Разрешённые типы файла. */
    readonly acceptedTypes?: readonly string[];
    /** Наибольший размер файла в байтах. */
    readonly maxBytes?: number;
    /** Место вкладки в ленте. */
    readonly order?: number;
}

/**
 * Галерея пользователя во вкладке «Файл»: загрузка картинок с устройства,
 * вставка любой из них на холст и удаление ненужных. Файл с устройства
 * во всех путях проходит через галерею — и выбором в панели,
 * и перетаскиванием на холст, и заменой в тулбаре выделенного изображения.
 * На холст встаёт адрес хранимой картинки, а не её содержимое.
 */
export function imagePlugin(options: ImagePluginOptions): EditorPlugin {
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

            const remove = async (image: GalleryImage): Promise<void> => {
                try {
                    await options.adapter.deleteImage(image.id);
                } catch (error) {
                    context.notify(
                        failureReason(error, `Картинку «${image.fileName}» удалить не удалось.`),
                    );

                    return;
                }

                await refreshGallery(context);
            };

            context.registerPanelTab({
                id: 'image',
                title: 'Файл',
                icon: ImageIcon,
                order: options.order ?? 20,
                panel: () =>
                    h(ImagePanel, {
                        adapter: options.adapter,
                        rules,
                        onFiles: (files: readonly File[]) =>
                            uploadGalleryFiles(context, options.adapter, files, rules),
                        onInsert: (image: GalleryImage) => {
                            void insertGalleryImage(context, image, null);
                        },
                        onDelete: remove,
                    }),
            });

            context.registerPanelTab({
                id: 'image-effects',
                contextualObjectType: IMAGE_OBJECT_TYPE,
                title: 'Оформление изображения',
                icon: Sparkles,
                order: 21,
                panel: ImageEffectsPanel,
            });

            context.registerObjectToolbar({
                objectType: IMAGE_OBJECT_TYPE,
                controls: () => h(ImageToolbar, { adapter: options.adapter, rules }),
            });

            context.on('canvas:drop', (payload) => {
                void uploadAndInsertFiles(
                    context,
                    options.adapter,
                    payload.files,
                    rules,
                    payload.point,
                );
            });
        },
    };
}

export type { ImageFileRules, InspectedFile, FileCheck } from './files';
export { DEFAULT_ACCEPTED_TYPES, DEFAULT_MAX_BYTES, checkImageFile } from './files';
export type { ImageFitMode } from './fitting';
export { fitImageToCanvas, placeImageAt } from './fitting';
export type {
    GalleryAdapter,
    GalleryImage,
    GalleryPage,
    GalleryUploadResult,
} from './gallery-adapter';
export {
    GALLERY_QUERY_ROOT,
    flattenGalleryPages,
    galleryPageQuery,
    galleryQueryKey,
    galleryUsage,
} from './gallery-queries';
export type { GalleryUploadOutcome } from './gallery-upload';
export { shouldUpload, uploadToGallery } from './gallery-upload';
export type { ImageObjectData } from './image-object';
export { IMAGE_OBJECT_TYPE } from './image-object';
export { insertGalleryImage, insertImage, refreshGallery } from './insert';
