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
} from '../src/index';

/**
 * Заглушка адаптера для песочницы: она проводит запуск по тем же состояниям,
 * что и настоящий контур, — очередь, выполнение, готовый результат, — и умеет
 * отказать. Ни сети, ни приложения здесь нет.
 */
export function stubGenerationsAdapter(): GenerationsAdapter {
    const models: readonly GenerationModel[] = [
        {
            id: 1,
            name: 'Быстрая модель',
            description: 'Заглушка песочницы',
            maxImages: 4,
            estimatedPrice: 800,
            parameters: [
                {
                    name: 'image_size',
                    label: 'Размер изображения',
                    values: ['square_hd', 'portrait_4_3'],
                },
                { name: 'output_format', label: 'Формат файла', values: ['jpeg', 'png'] },
            ],
        },
        {
            id: 2,
            name: 'Дорогая модель',
            description: 'Отказывает по нехватке средств',
            maxImages: 1,
            estimatedPrice: 100_000,
            parameters: [
                { name: 'image_size', label: 'Размер изображения', values: ['square_hd'] },
            ],
        },
    ];

    const started = new Map<number, { startedAt: number; prompt: string }>();
    let nextId = 100;

    return {
        listModels: () => delay(models),
        listGenerations: (cursor) => delay(page(cursor)),
        estimatePrice: (request: GenerationEstimateRequest) =>
            delay<GenerationEstimate>({
                estimatedPrice:
                    (models.find((model) => model.id === request.imageModelId)?.estimatedPrice ??
                        0) * request.imagesCount,
                resultSize: { width: 1024, height: 1024 },
            }),
        startGeneration: (request: GenerationStartRequest) => {
            if (request.imageModelId === 2) {
                return delay<GenerationStartResult>({
                    isStarted: false,
                    generationId: null,
                    refusalReason: 'insufficient_funds',
                    refusalMessage:
                        'Не хватает 990,00 ₽ на балансе. Пополните баланс и повторите запуск.',
                    shortfallAmount: 99_000,
                    pendingCount: 0,
                });
            }

            const id = nextId++;

            started.set(id, { startedAt: Date.now(), prompt: request.prompt });

            return delay<GenerationStartResult>({
                isStarted: true,
                generationId: id,
                refusalReason: null,
                refusalMessage: null,
                shortfallAmount: 0,
                pendingCount: 0,
            });
        },
        getGeneration: (id: number) => {
            const run = started.get(id);
            const elapsed = run === undefined ? 0 : Date.now() - run.startedAt;
            const status: GenerationStatus =
                elapsed > 8000 ? 'succeeded' : elapsed > 3000 ? 'running' : 'queued';

            return delay(generation(id, status, run?.prompt ?? 'Генерация'));
        },
    };

    function page(cursor: string | null): GenerationPage {
        return cursor === null
            ? {
                  generations: [
                      generation(3, 'succeeded', 'Кот в скафандре'),
                      generation(2, 'succeeded', 'Город'),
                  ],
                  nextCursor: 'вторая',
              }
            : { generations: [generation(1, 'succeeded', 'Лес')], nextCursor: null };
    }
}

/** Генерация песочницы: картинка рисуется прямо в адресе с данными. */
function generation(id: number, status: GenerationStatus, prompt: string): Generation {
    const labels: Record<GenerationStatus, string> = {
        queued: 'В очереди',
        running: 'Выполняется',
        succeeded: 'Готово',
        failed: 'Ошибка',
        cancelled: 'Отменена',
    };

    return {
        id,
        status,
        statusLabel: labels[status],
        prompt,
        modelName: 'Быстрая модель',
        createdAt: null,
        failureMessage: null,
        images: status === 'succeeded' ? [{ url: placeholder(id), width: 512, height: 512 }] : [],
    };
}

/** Квадрат заданного оттенка: песочнице нужен не результат, а поведение. */
function placeholder(id: number): string {
    const hue = (id * 57) % 360;
    const svg =
        `<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512">` +
        `<rect width="512" height="512" fill="hsl(${hue} 70% 60%)"/></svg>`;

    return `data:image/svg+xml;utf8,${encodeURIComponent(svg)}`;
}

/** Небольшая задержка: без неё состояния запроса не видно. */
async function delay<T>(value: T, ms = 400): Promise<T> {
    return new Promise((resolve) => {
        setTimeout(() => {
            resolve(value);
        }, ms);
    });
}
