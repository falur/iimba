import type { GalleryAdapter, GalleryImage, GalleryPage, GalleryUploadResult } from '../src/index';

/** Сколько картинок помещается в галерее песочницы. */
const LIMIT = 6;

/** Сколько картинок отдаётся одной страницей. */
const PER_PAGE = 4;

/**
 * Заглушка галереи для песочницы: она ведёт тот же путь, что и настоящий
 * контур, — страницы по курсору, загрузка с уменьшением на стороне «сервера»,
 * удаление и отказ по исчерпанному пределу. Ни сети, ни приложения здесь нет.
 */
export function stubGalleryAdapter(): GalleryAdapter {
    let nextId = 4;
    let images: GalleryImage[] = [
        image(3, 'закат.jpg'),
        image(2, 'город.png'),
        image(1, 'кот.jpg'),
    ];

    return {
        listImages: (cursor) => {
            const offset = cursor === null ? 0 : Number(cursor);
            const slice = images.slice(offset, offset + PER_PAGE);
            const next = offset + PER_PAGE;

            return delay<GalleryPage>({
                images: slice,
                nextCursor: next < images.length ? String(next) : null,
                usedCount: images.length,
                limit: LIMIT,
            });
        },
        uploadImage: (file) => {
            if (images.length >= LIMIT) {
                return delay<GalleryUploadResult>({
                    isUploaded: false,
                    image: null,
                    refusalMessage: `В галерее помещается ${LIMIT} картинок. Удалите ненужные, чтобы загрузить новую.`,
                    usedCount: images.length,
                    limit: LIMIT,
                });
            }

            const uploaded = image(nextId++, file.name);

            images = [uploaded, ...images];

            return delay<GalleryUploadResult>({
                isUploaded: true,
                image: uploaded,
                refusalMessage: null,
                usedCount: images.length,
                limit: LIMIT,
            });
        },
        deleteImage: (id) => {
            images = images.filter((candidate) => candidate.id !== id);

            return delay(undefined);
        },
    };
}

/** Картинка галереи песочницы: квадрат рисуется прямо в адресе с данными. */
function image(id: number, fileName: string): GalleryImage {
    return {
        id,
        url: placeholder(id),
        previewUrl: placeholder(id),
        width: 512,
        height: 512,
        fileName,
        createdAt: null,
    };
}

/** Квадрат заданного оттенка: песочнице нужен не файл, а поведение. */
function placeholder(id: number): string {
    const hue = (id * 83) % 360;
    const svg =
        `<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512">` +
        `<rect width="512" height="512" fill="hsl(${hue} 55% 55%)"/></svg>`;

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
