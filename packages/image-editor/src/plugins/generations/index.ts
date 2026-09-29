import { Sparkles, WandSparkles } from '@lucide/vue';
import { h, shallowRef } from 'vue';
import type { EditorContext, EditorPlugin } from '../../core/plugins';
import { insertImage } from '../image';
import { IMAGE_OBJECT_TYPE, type ImageObjectData, measureImage } from '../image/image-object';
import type { GalleryAdapter } from '../image/gallery-adapter';
import { findObject } from '../../core/document';
import { updateObject } from '../../core/commands';
import type {
    Generation,
    GenerationImage,
    GenerationSourceImage,
    GenerationStartResult,
    GenerationsAdapter,
} from './adapter';
import GenerationsPanel from './GenerationsPanel.vue';

/** Настройки плагина генераций. */
export interface GenerationsPluginOptions {
    /** Операции над генерациями. Плагин сам в сеть не ходит. */
    readonly adapter: GenerationsAdapter;
    readonly editAdapter?: GenerationsAdapter;
    readonly galleryAdapter?: GalleryAdapter;
    readonly onTopUp?: () => void;
    /** Как часто спрашивать состояние запущенной генерации, миллисекунды. */
    readonly pollIntervalMs?: number;
    /** Место вкладки в ленте. */
    readonly order?: number;
}

/** Частота опроса состояния генерации по умолчанию. */
export const DEFAULT_POLL_INTERVAL_MS = 3000;

/**
 * Генерации пользователя: постраничный список готовых со вставкой изображения
 * на холст и форма новой генерации. Адресов приложения плагин не знает —
 * все обращения идут через переданный адаптер.
 */
export function generationsPlugin(options: GenerationsPluginOptions): EditorPlugin {
    const pollIntervalMs = options.pollIntervalMs ?? DEFAULT_POLL_INTERVAL_MS;

    return {
        id: 'generations',
        setup(context: EditorContext) {
            const editSource = shallowRef<GenerationSourceImage | null>(null);
            const editRuns = new Map<string, GenerationStartResult>();
            if (options.editAdapter) {
                context.registerToolbarAction({
                    id: 'edit-image-with-ai',
                    title: 'Изменить через ИИ',
                    icon: WandSparkles,
                    objectType: IMAGE_OBJECT_TYPE,
                    panelId: 'generations',
                    run() {
                        const object = context.document.document.objects.find(
                            (item) => item.id === context.selection.singleSelectedId,
                        );
                        if (object?.type !== IMAGE_OBJECT_TYPE) return;
                        const data = object.data as ImageObjectData;
                        editSource.value = {
                            url: data.src,
                            width: null,
                            height: null,
                            name: object.name,
                            layerId: object.id,
                        };
                    },
                });
            }
            const applyEdit = async (
                generation: Generation,
                image: GenerationImage,
                source?: GenerationSourceImage,
            ): Promise<void> => {
                if (!source?.layerId) {
                    insert(generation, image);
                    return;
                }
                const object = findObject(context.document.document, source.layerId);
                if (
                    !object ||
                    object.type !== IMAGE_OBJECT_TYPE ||
                    (object.data as ImageObjectData).src !== source.url ||
                    object.isLocked
                ) {
                    context.notify(
                        'Исходный слой удалён, заменён или заблокирован. Результат доступен во вкладке «Мои».',
                    );
                    return;
                }
                try {
                    await measureImage(image.url, true);
                } catch {
                    context.notify(
                        'Результат пока не загрузился. Попробуйте применить его ещё раз.',
                    );
                    return;
                }
                const current = findObject(context.document.document, source.layerId);
                if (
                    !current ||
                    current.isLocked ||
                    current.type !== IMAGE_OBJECT_TYPE ||
                    (current.data as ImageObjectData).src !== source.url
                ) {
                    context.notify('Исходный слой изменился. Результат доступен во вкладке «Мои».');
                    return;
                }
                context.document.apply((document) =>
                    updateObject<ImageObjectData>(document, current.id, {
                        data: { src: image.url, isCrossOrigin: true, origin: 'generation' },
                    }),
                );
                context.selection.select([current.id]);
            };
            const insert = (generation: Generation, image: GenerationImage): void => {
                void insertImage(
                    context,
                    // Изображение лежит в объектном хранилище, то есть на другом
                    // домене: без разрешения стороннего источника браузер
                    // запретит снимок холста с ним.
                    { src: image.url, isCrossOrigin: true, origin: 'generation' },
                    null,
                    generation.prompt,
                );
            };

            context.registerPanelTab({
                id: 'generations',
                title: 'Генерации',
                icon: Sparkles,
                order: options.order ?? 5,
                panel: () =>
                    h(GenerationsPanel, {
                        adapter: options.adapter,
                        editAdapter: options.editAdapter,
                        galleryAdapter: options.galleryAdapter,
                        onTopUp: options.onTopUp,
                        editSource: editSource.value,
                        editRuns,
                        onEditSource: (source: GenerationSourceImage | null) => {
                            editSource.value = source;
                        },
                        onApplyEdit: applyEdit,
                        pollIntervalMs,
                        onInsert: insert,
                    }),
            });
        },
    };
}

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
    GenerationStartRequest,
    GenerationStartResult,
    GenerationStatus,
    GenerationsAdapter,
} from './adapter';
export type { GenerationRunState } from './state';
export { isFinishedStatus, isInsertable, runStateOf, shouldPollGeneration } from './state';
export {
    GENERATIONS_QUERY_ROOT,
    estimateQuery,
    estimateQueryKey,
    flattenGenerationPages,
    generationQueryKey,
    generationStatusQuery,
    generationsPageQuery,
    generationsQueryKey,
    modelsQuery,
    modelsQueryKey,
} from './queries';
