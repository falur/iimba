import type {
    Generation,
    GenerationEstimate,
    GenerationEstimateRequest,
    GenerationModel,
    GenerationPage,
    GenerationsAdapter,
} from './adapter';
import { shouldPollGeneration } from './state';

/** Начало ключей запросов плагина: чужих запросов редактора он не задевает. */
export const GENERATIONS_QUERY_ROOT = 'image-editor:generations';

/** Ключ запроса перечня моделей. */
export function modelsQueryKey(mode = 'create'): readonly unknown[] {
    return [GENERATIONS_QUERY_ROOT, 'models', mode];
}

/** Ключ постраничного списка готовых генераций. */
export function generationsQueryKey(): readonly unknown[] {
    return [GENERATIONS_QUERY_ROOT, 'list'];
}

/** Ключ состояния одной генерации. */
export function generationQueryKey(id: number): readonly unknown[] {
    return [GENERATIONS_QUERY_ROOT, 'item', id];
}

/**
 * Ключ примерной цены. В него входит всё, что на цену влияет, включая промпт:
 * у части моделей провайдер тарифицирует его токены.
 */
export function estimateQueryKey(request: GenerationEstimateRequest): readonly unknown[] {
    return [
        GENERATIONS_QUERY_ROOT,
        'estimate',
        request.imageModelId,
        request.imagesCount,
        request.prompt,
        request.inputPixels ?? 0,
        request.parameters.map((parameter) => `${parameter.name}=${parameter.value}`).join('&'),
    ];
}

/** Запрос перечня моделей. */
export function modelsQuery(
    adapter: GenerationsAdapter,
    mode = 'create',
): {
    queryKey: readonly unknown[];
    queryFn: () => Promise<readonly GenerationModel[]>;
} {
    return { queryKey: modelsQueryKey(mode), queryFn: () => adapter.listModels() };
}

/** Постраничный запрос готовых генераций с догрузкой по курсору. */
export function generationsPageQuery(adapter: GenerationsAdapter): {
    queryKey: readonly unknown[];
    queryFn: (context: { pageParam: string | null }) => Promise<GenerationPage>;
    initialPageParam: string | null;
    getNextPageParam: (lastPage: GenerationPage) => string | null;
} {
    return {
        queryKey: generationsQueryKey(),
        queryFn: ({ pageParam }) => adapter.listGenerations(pageParam),
        initialPageParam: null,
        getNextPageParam: (lastPage) => lastPage.nextCursor,
    };
}

/** Запрос примерной цены при выбранных параметрах. */
export function estimateQuery(
    adapter: GenerationsAdapter,
    request: GenerationEstimateRequest,
): { queryKey: readonly unknown[]; queryFn: () => Promise<GenerationEstimate> } {
    return { queryKey: estimateQueryKey(request), queryFn: () => adapter.estimatePrice(request) };
}

/**
 * Запрос состояния генерации с повтором по объявленной частоте. Повтор
 * прекращается сам, когда генерация завершилась или отказала.
 */
export function generationStatusQuery(
    adapter: GenerationsAdapter,
    id: number,
    pollIntervalMs: number,
): {
    queryKey: readonly unknown[];
    queryFn: () => Promise<Generation>;
    refetchInterval: (query: { state: { data: Generation | undefined } }) => number | false;
} {
    return {
        queryKey: generationQueryKey(id),
        queryFn: () => adapter.getGeneration(id),
        refetchInterval: (query) =>
            shouldPollGeneration(query.state.data ?? null) ? pollIntervalMs : false,
    };
}

/** Генерации всех загруженных страниц подряд: свежие сверху. */
export function flattenGenerationPages(pages: readonly GenerationPage[]): readonly Generation[] {
    return pages.flatMap((page) => page.generations);
}
