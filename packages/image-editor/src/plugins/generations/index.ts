import { Sparkles } from '@lucide/vue';
import { h } from 'vue';
import type { EditorContext, EditorPlugin } from '../../core/plugins';
import { insertImage } from '../image';
import type { Generation, GenerationImage, GenerationsAdapter } from './adapter';
import GenerationsPanel from './GenerationsPanel.vue';

/** Настройки плагина генераций. */
export interface GenerationsPluginOptions {
    /** Операции над генерациями. Плагин сам в сеть не ходит. */
    readonly adapter: GenerationsAdapter;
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
