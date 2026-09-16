import type {
    GenerationPage,
    GenerationRecord,
    GenerationsAdapter,
    GenerationStatus,
} from '../src/plugins/generations/types.ts';

/**
 * Демонстрационный источник генераций для песочницы: он отвечает так же,
 * как JSON-контур приложения, но ничего никуда не отправляет. Настоящий адаптер
 * живёт в приложении — пакет о его адресах не знает.
 */

/** Цветной квадрат вместо изображения генерации: сеть песочнице не нужна. */
function picture(color: string, size = 512): string {
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="${size}" height="${size}"><rect width="${size}" height="${size}" fill="${color}"/></svg>`;

    return `data:image/svg+xml;utf8,${encodeURIComponent(svg)}`;
}

function record(
    id: number,
    status: GenerationStatus,
    color: string,
    prompt = 'Кот в скафандре',
): GenerationRecord {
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
        createdAt: new Date().toISOString(),
        failureMessage: status === 'failed' ? 'Провайдер отказал. Удержание возвращено.' : null,
        images:
            status === 'succeeded' ? [{ url: picture(color), width: 512, height: 512 }] : [],
    };
}

const pages: readonly GenerationPage[] = [
    {
        generations: [
            record(101, 'succeeded', '#2563eb', 'Синий кот'),
            record(102, 'succeeded', '#16a34a', 'Зелёный кот'),
        ],
        nextCursor: 'страница-2',
    },
    {
        generations: [record(103, 'succeeded', '#f59e0b', 'Жёлтый кот')],
        nextCursor: null,
    },
];

export type DemoAdapterOptions = {
    /** Отказывать ли в запуске: так проверяется показ причины с её мерой. */
    readonly isRefusing?: boolean;
};

export function createDemoAdapter(options: DemoAdapterOptions = {}): GenerationsAdapter {
    const statuses: GenerationStatus[] = ['queued', 'running', 'succeeded'];
    let nextId = 200;

    return {
        listModels: async () => [
            {
                id: 7,
                name: 'Быстрая модель',
                description: 'Быстрое создание иллюстраций',
                maxImages: 4,
                parameters: [
                    {
                        name: 'image_size',
                        title: 'Размер изображения',
                        values: ['square_hd', 'portrait_4_3', 'landscape_16_9'],
                    },
                ],
                estimatedPrice: 800,
            },
        ],
        listGenerations: async (cursor) =>
            cursor === null ? (pages[0] ?? { generations: [], nextCursor: null }) : (pages[1] ?? { generations: [], nextCursor: null }),
        estimatePrice: async (request) => ({
            estimatedPrice: 800 * request.imagesCount,
            resultSize: { width: 1024, height: 1024 },
        }),
        startGeneration: async () => {
            if (options.isRefusing === true) {
                return {
                    isStarted: false,
                    generationId: null,
                    refusalMessage: 'Не хватает 12 ₽ на балансе. Пополните баланс и повторите запуск.',
                };
            }

            nextId += 1;

            return { isStarted: true, generationId: nextId, refusalMessage: null };
        },
        getGeneration: async (id) => record(id, statuses.shift() ?? 'succeeded', '#e11d48'),
    };
}
