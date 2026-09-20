import type {
    GalleryImage,
    GalleryUploadResult,
    StockAdapter,
    StockImage,
    StockImageOrder,
    StockImagePage,
    StockImageType,
} from '../src/index';

/** Сколько картинок отдаётся одной страницей. */
const PER_PAGE = 8;

/** Сколько страниц у выдачи заглушки. */
const PAGES = 3;

/**
 * Заглушка стокового источника для песочницы: она ведёт тот же путь, что
 * и настоящий контур, — страницы по номеру, своя выдача у каждого вида
 * картинки, отказ по слову «отказ» и добавление в галерею. Ни сети,
 * ни приложения здесь нет.
 */
export function stubStockAdapter(): StockAdapter {
    let nextGalleryId = 1000;

    return {
        searchImages: ({ type, query, order, page }) => {
            if (query.trim() === 'отказ') {
                return delay<StockImagePage>({
                    images: [],
                    nextPage: null,
                    refusalMessage: 'Сейчас слишком много запросов к источнику. Повторите позже.',
                });
            }

            return delay<StockImagePage>({
                images: Array.from({ length: PER_PAGE }, (_, index) =>
                    stockImage(type, order, page, index),
                ),
                nextPage: page < PAGES ? page + 1 : null,
                refusalMessage: null,
            });
        },
        importImage: (id) => {
            const image: GalleryImage = {
                id: nextGalleryId++,
                url: placeholder(id, 512, 512),
                previewUrl: placeholder(id, 512, 512),
                width: 512,
                height: 512,
                fileName: `сток-${id}.jpg`,
                createdAt: null,
            };

            return delay<GalleryUploadResult>({
                isUploaded: true,
                image,
                refusalMessage: null,
                usedCount: nextGalleryId - 1000,
                limit: 100,
            });
        },
    };
}

/** Картинка выдачи: у каждой свои пропорции, иначе кладка не видна. */
function stockImage(
    type: StockImageType,
    order: StockImageOrder,
    page: number,
    index: number,
): StockImage {
    // Порядок меняет выдачу так же, как у настоящего источника: иначе
    // переключатель в песочнице ничего бы не показывал.
    const id = (order === 'latest' ? 0 : 5000) + page * 100 + index;
    const width = 320;
    const height = 200 + ((id * 37) % 220);

    return {
        id,
        previewUrl: placeholder(id, width, height),
        previewWidth: width,
        previewHeight: height,
        pageUrl: `https://example.test/${type}/${id}`,
        authorName: `Автор ${id}`,
    };
}

/** Прямоугольник заданного оттенка: песочнице нужен не файл, а поведение. */
function placeholder(id: number, width: number, height: number): string {
    const hue = (id * 47) % 360;
    const svg =
        `<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}">` +
        `<rect width="${width}" height="${height}" fill="hsl(${hue} 55% 55%)"/></svg>`;

    return `data:image/svg+xml;utf8,${encodeURIComponent(svg)}`;
}

/** Небольшая задержка: без неё состояний запроса не видно. */
async function delay<T>(value: T, ms = 400): Promise<T> {
    return new Promise((resolve) => {
        setTimeout(() => {
            resolve(value);
        }, ms);
    });
}
