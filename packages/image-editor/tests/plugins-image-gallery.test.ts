import { expect, test } from 'vitest';
import type { GalleryAdapter, GalleryImage, GalleryPage, GalleryUploadResult } from '../src/index';
import {
    DEFAULT_ACCEPTED_TYPES,
    DEFAULT_MAX_BYTES,
    GALLERY_QUERY_ROOT,
    flattenGalleryPages,
    galleryPageQuery,
    galleryQueryKey,
    galleryUsage,
    shouldUpload,
    uploadToGallery,
} from '../src/index';

const rules = { acceptedTypes: DEFAULT_ACCEPTED_TYPES, maxBytes: DEFAULT_MAX_BYTES };

/** Картинка галереи. */
function image(id: number, fileName = `кадр-${id}.jpg`): GalleryImage {
    return {
        id,
        url: `https://storage.test/${id}.jpg`,
        previewUrl: `https://storage.test/${id}-preview.jpg`,
        width: 2600,
        height: 1950,
        fileName,
        createdAt: null,
    };
}

/** Страница галереи. */
function page(images: readonly GalleryImage[], nextCursor: string | null): GalleryPage {
    return { images, nextCursor, usedCount: images.length, limit: 100 };
}

/** Заглушка адаптера: плагин ходит только через него. */
function stubAdapter(overrides: Partial<GalleryAdapter> = {}): GalleryAdapter {
    return {
        listImages: () => Promise.resolve(page([], null)),
        uploadImage: () =>
            Promise.resolve<GalleryUploadResult>({
                isUploaded: true,
                image: image(1),
                refusalMessage: null,
                usedCount: 1,
                limit: 100,
            }),
        deleteImage: () => Promise.resolve(),
        ...overrides,
    };
}

/** Файл в том виде, в каком его принимает загрузка. */
function file(name: string, type: string, size: number): File {
    return new File([new Uint8Array(size)], name, { type });
}

test('ключ запроса галереи чужих запросов редактора не задевает', () => {
    expect(galleryQueryKey()).toEqual([GALLERY_QUERY_ROOT, 'list']);
    expect(galleryQueryKey()[0]).not.toBe('image-editor:generations');
});

test('страницы галереи склеиваются подряд, свежие сверху', () => {
    const pages = [page([image(3), image(2)], 'вторая'), page([image(1)], null)];

    expect(flattenGalleryPages(pages).map((item) => item.id)).toEqual([3, 2, 1]);
});

test('счётчик занятых мест берётся со свежей страницы', () => {
    const first = { ...page([image(3)], 'вторая'), usedCount: 3, limit: 100 };
    const second = { ...page([image(1)], null), usedCount: 3, limit: 100 };

    expect(galleryUsage([first, second])).toEqual({ usedCount: 3, limit: 100 });
    expect(galleryUsage([])).toEqual({ usedCount: 0, limit: 0 });
});

test('постраничный запрос идёт по курсору и кончается пустым', async () => {
    const query = galleryPageQuery(
        stubAdapter({
            listImages: (cursor) =>
                Promise.resolve(
                    cursor === null ? page([image(2)], 'вторая') : page([image(1)], null),
                ),
        }),
    );

    const first = await query.queryFn({ pageParam: query.initialPageParam });

    expect(query.getNextPageParam(first)).toBe('вторая');

    const second = await query.queryFn({ pageParam: 'вторая' });

    expect(query.getNextPageParam(second)).toBeNull();
});

test('до адаптера доходит только файл, прошедший правила типа и размера', () => {
    expect(shouldUpload({ name: 'кот.png', type: 'image/png', size: 1024 }, rules)).toBe(true);
    expect(shouldUpload({ name: 'ролик.mp4', type: 'video/mp4', size: 1024 }, rules)).toBe(false);
    expect(
        shouldUpload({ name: 'кот.png', type: 'image/png', size: DEFAULT_MAX_BYTES + 1 }, rules),
    ).toBe(false);
});

test('файл чужого типа до адаптера не доходит и объясняет причину', async () => {
    let calls = 0;

    const outcome = await uploadToGallery(
        stubAdapter({
            uploadImage: () => {
                calls += 1;

                return Promise.reject(new Error('сюда дойти не должно'));
            },
        }),
        file('ролик.mp4', 'video/mp4', 16),
        rules,
    );

    expect(calls).toBe(0);
    expect(outcome.isUploaded).toBe(false);
    expect(outcome.isUploaded === false ? outcome.reason : '').toContain('JPEG, PNG и WEBP');
});

test('принятый файл возвращает картинку галереи', async () => {
    const outcome = await uploadToGallery(stubAdapter(), file('кот.png', 'image/png', 16), rules);

    expect(outcome.isUploaded).toBe(true);
    expect(outcome.isUploaded === true ? outcome.image.id : 0).toBe(1);
});

test('отказ сервера показывается его же формулировкой', async () => {
    const outcome = await uploadToGallery(
        stubAdapter({
            uploadImage: () =>
                Promise.resolve<GalleryUploadResult>({
                    isUploaded: false,
                    image: null,
                    refusalMessage: 'В галерее помещается 100 картинок.',
                    usedCount: 100,
                    limit: 100,
                }),
        }),
        file('кот.png', 'image/png', 16),
        rules,
    );

    expect(outcome.isUploaded).toBe(false);
    expect(outcome.isUploaded === false ? outcome.reason : '').toBe(
        'В галерее помещается 100 картинок.',
    );
});

test('сорвавшаяся отправка показывается сообщением ошибки', async () => {
    const outcome = await uploadToGallery(
        stubAdapter({
            uploadImage: () =>
                Promise.reject(
                    new Error('Картинка слишком большая: в ней больше 80 миллионов точек.'),
                ),
        }),
        file('кот.png', 'image/png', 16),
        rules,
    );

    expect(outcome.isUploaded).toBe(false);
    expect(outcome.isUploaded === false ? outcome.reason : '').toBe(
        'Картинка слишком большая: в ней больше 80 миллионов точек.',
    );
});

test('отказ без сообщения объясняется общим текстом', async () => {
    const silent = await uploadToGallery(
        stubAdapter({ uploadImage: () => Promise.reject(new Error('')) }),
        file('кот.png', 'image/png', 16),
        rules,
    );

    expect(silent.isUploaded).toBe(false);
    expect(silent.isUploaded === false ? silent.reason : '').toContain('кот.png');

    const unknown = await uploadToGallery(
        stubAdapter({ uploadImage: () => Promise.reject('обрыв связи') }),
        file('кот.png', 'image/png', 16),
        rules,
    );

    expect(unknown.isUploaded).toBe(false);
    expect(unknown.isUploaded === false ? unknown.reason : '').toContain('кот.png');
});

test('предельный размер файла галереи — 100 МБ', () => {
    expect(DEFAULT_MAX_BYTES).toBe(100 * 1024 * 1024);
});
