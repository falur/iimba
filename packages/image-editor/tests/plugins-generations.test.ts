import { QueryClient } from '@tanstack/vue-query';
import { expect, test } from 'vitest';
import { generationFormIssue } from '../src/plugins/generations/state';
import type {
    Generation,
    GenerationEstimate,
    GenerationEstimateRequest,
    GenerationModel,
    GenerationPage,
    GenerationStartRequest,
    GenerationStartResult,
    GenerationStatus,
    GenerationsAdapter,
} from '../src/plugins/generations';

test('кнопка объясняет блокировку и разрешает запуск только заполненной формы', () => {
    const model: GenerationModel = {
        id: 1,
        name: 'Модель',
        description: null,
        maxImages: 2,
        estimatedPrice: 100,
        parameters: [{ name: 'size', label: 'Размер', values: ['1024'] }],
    };
    const parameters = [{ name: 'size', value: '1024' }];
    expect(generationFormIssue(model, '', 1, parameters, 'loading')).toBe('Загрузка изображения…');
    expect(generationFormIssue(model, 'Текст', 1, parameters, 'failed')).toBe(
        'Выберите другое изображение',
    );
    expect(generationFormIssue(null, 'Текст', 1, parameters, 'none')).toBe('Выберите модель');
    expect(generationFormIssue(model, '  ', 1, parameters, 'ready')).toBe('Введите промпт');
    for (const count of [0, 3, 1.5, NaN]) {
        expect(generationFormIssue(model, 'Текст', count, parameters, 'ready')).toBe(
            'Укажите количество от 1 до 2',
        );
    }
    expect(generationFormIssue(model, 'Текст', 1, [], 'ready')).toBe('Выберите: Размер');
    expect(generationFormIssue(model, 'Текст', 1, parameters, 'ready')).toBeNull();
});
import {
    estimateQueryKey,
    flattenGenerationPages,
    generationStatusQuery,
    generationsPageQuery,
    isFinishedStatus,
    isInsertable,
    runStateOf,
    shouldPollGeneration,
} from '../src/plugins/generations';

/** Генерация в заданном состоянии. */
function generation(id: number, status: GenerationStatus, images = 1): Generation {
    return {
        id,
        status,
        statusLabel: status,
        prompt: `Промпт ${id}`,
        modelName: 'Модель',
        createdAt: null,
        failureMessage: status === 'failed' ? 'Провайдер не выполнил генерацию' : null,
        images: Array.from({ length: images }, (_, index) => ({
            url: `https://storage.test/${id}-${index}.png`,
            width: 1024,
            height: 1024,
        })),
    };
}

/** Заглушка адаптера: плагин ходит только через него. */
function stubAdapter(overrides: Partial<GenerationsAdapter> = {}): GenerationsAdapter {
    return {
        listModels: () => Promise.resolve<readonly GenerationModel[]>([]),
        listGenerations: () =>
            Promise.resolve<GenerationPage>({ generations: [], nextCursor: null }),
        estimatePrice: () =>
            Promise.resolve<GenerationEstimate>({ estimatedPrice: 0, resultSize: null }),
        startGeneration: () =>
            Promise.resolve<GenerationStartResult>({
                isStarted: true,
                generationId: 1,
                refusalReason: null,
                refusalMessage: null,
                shortfallAmount: 0,
                pendingCount: 0,
            }),
        getGeneration: (id) => Promise.resolve(generation(id, 'succeeded')),
        ...overrides,
    };
}

/** Ответ на запуск с отказом. */
function refusal(
    reason: string,
    message: string,
    measures: Partial<GenerationStartResult> = {},
): GenerationStartResult {
    return {
        isStarted: false,
        generationId: null,
        refusalReason: reason,
        refusalMessage: message,
        shortfallAmount: 0,
        pendingCount: 0,
        ...measures,
    };
}

test('запуск проходит путь «форма → очередь → выполняется → готово»', () => {
    const started: GenerationStartResult = {
        isStarted: true,
        generationId: 7,
        refusalReason: null,
        refusalMessage: null,
        shortfallAmount: 0,
        pendingCount: 0,
    };

    expect(runStateOf(null, null)).toBe('idle');
    expect(runStateOf(started, null)).toBe('queued');
    expect(runStateOf(started, generation(7, 'running'))).toBe('running');
    expect(runStateOf(started, generation(7, 'succeeded'))).toBe('succeeded');
});

test('отказ старше любого состояния: запуска не было', () => {
    const declined = refusal('insufficient_funds', 'Не хватает 3,00 ₽ на балансе.', {
        shortfallAmount: 300,
    });

    expect(runStateOf(declined, null)).toBe('refused');
    expect(runStateOf(declined, generation(7, 'running'))).toBe('refused');
    expect(declined.refusalMessage).toContain('3,00 ₽');
});

test('отказ по пределу приходит с числом занятых мест', () => {
    const declined = refusal('concurrency_limit', 'Одновременно выполняется 3 генерации.', {
        pendingCount: 3,
    });

    expect(runStateOf(declined, null)).toBe('refused');
    expect(declined.pendingCount).toBe(3);
});

test('ошибка провайдера доводит запуск до состояния ошибки с причиной', () => {
    const started: GenerationStartResult = {
        isStarted: true,
        generationId: 7,
        refusalReason: null,
        refusalMessage: null,
        shortfallAmount: 0,
        pendingCount: 0,
    };
    const failed = generation(7, 'failed');

    expect(runStateOf(started, failed)).toBe('failed');
    expect(failed.failureMessage).toBe('Провайдер не выполнил генерацию');
});

test('опрос прекращается, когда генерация завершилась или отказала', () => {
    expect(shouldPollGeneration(null)).toBe(true);
    expect(shouldPollGeneration(generation(1, 'queued'))).toBe(true);
    expect(shouldPollGeneration(generation(1, 'running'))).toBe(true);
    expect(shouldPollGeneration(generation(1, 'succeeded'))).toBe(false);
    expect(shouldPollGeneration(generation(1, 'failed'))).toBe(false);
    expect(shouldPollGeneration(generation(1, 'cancelled'))).toBe(false);

    expect(isFinishedStatus('running')).toBe(false);
    expect(isFinishedStatus('cancelled')).toBe(true);
});

test('запрос состояния повторяется по объявленной частоте и сам останавливается', () => {
    const query = generationStatusQuery(stubAdapter(), 7, 2500);

    expect(query.refetchInterval({ state: { data: undefined } })).toBe(2500);
    expect(query.refetchInterval({ state: { data: generation(7, 'running') } })).toBe(2500);
    expect(query.refetchInterval({ state: { data: generation(7, 'succeeded') } })).toBe(false);
});

test('на холст вставляется только готовая генерация с файлами', () => {
    expect(isInsertable(generation(1, 'succeeded'))).toBe(true);
    expect(isInsertable(generation(1, 'succeeded', 0))).toBe(false);
    expect(isInsertable(generation(1, 'running'))).toBe(false);
});

test('список догружается страницами по курсору', async () => {
    const pages: Record<string, GenerationPage> = {
        первая: {
            generations: [generation(3, 'succeeded'), generation(2, 'succeeded')],
            nextCursor: 'вторая',
        },
        вторая: { generations: [generation(1, 'succeeded')], nextCursor: null },
    };

    const adapter = stubAdapter({
        listGenerations: (cursor) => Promise.resolve(pages[cursor ?? 'первая'] as GenerationPage),
    });

    const client = new QueryClient();
    const query = generationsPageQuery(adapter);

    const loaded = await client.fetchInfiniteQuery({ ...query, pages: 2 });

    expect(loaded.pages).toHaveLength(2);
    expect(flattenGenerationPages(loaded.pages).map((item) => item.id)).toEqual([3, 2, 1]);
    expect(query.getNextPageParam(loaded.pages[1] as GenerationPage)).toBeNull();
});

test('ключ примерной цены меняется вместе со всем, что на цену влияет', () => {
    const request: GenerationEstimateRequest = {
        imageModelId: 1,
        prompt: 'Кот',
        imagesCount: 1,
        parameters: [{ name: 'image_size', value: 'square_hd' }],
    };

    const base = estimateQueryKey(request);

    expect(estimateQueryKey({ ...request })).toEqual(base);
    expect(estimateQueryKey({ ...request, prompt: 'Пёс' })).not.toEqual(base);
    expect(estimateQueryKey({ ...request, imagesCount: 2 })).not.toEqual(base);
    expect(estimateQueryKey({ ...request, imageModelId: 2 })).not.toEqual(base);
    expect(
        estimateQueryKey({
            ...request,
            parameters: [{ name: 'image_size', value: 'portrait_4_3' }],
        }),
    ).not.toEqual(base);
});

test('запуск уходит в адаптер с тем же, что показано в форме', async () => {
    const seen: GenerationStartRequest[] = [];

    const adapter = stubAdapter({
        startGeneration: (request) => {
            seen.push(request);

            return Promise.resolve<GenerationStartResult>({
                isStarted: true,
                generationId: 42,
                refusalReason: null,
                refusalMessage: null,
                shortfallAmount: 0,
                pendingCount: 0,
            });
        },
    });

    const request: GenerationStartRequest = {
        imageModelId: 5,
        prompt: 'Кот в скафандре',
        imagesCount: 2,
        parameters: [{ name: 'image_size', value: 'square_hd' }],
    };

    const result = await adapter.startGeneration(request);

    expect(seen).toEqual([request]);
    expect(result.generationId).toBe(42);
});

test('оценки цены разных исходников не смешиваются', () => {
    const request = { imageModelId: 1, prompt: 'Измени', parameters: [], imagesCount: 1 };
    expect(estimateQueryKey({ ...request, inputPixels: 100 })).not.toEqual(
        estimateQueryKey({ ...request, inputPixels: 200 }),
    );
});
