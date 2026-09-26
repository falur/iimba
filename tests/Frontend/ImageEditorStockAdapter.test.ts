import { beforeEach, expect, test } from 'vitest';
import { createStockAdapter } from '../../resources/js/image-editor/stock-adapter';

/** Запрос, который адаптер отправил. */
interface SentRequest {
    url: string;
    init: RequestInit | undefined;
}

let sent: SentRequest[] = [];

beforeEach(() => {
    sent = [];
});

/** Подменённая сеть: адаптер проверяется без сервера. */
function respondWith(body: unknown, status = 200): typeof fetch {
    return ((url: string, init?: RequestInit) => {
        sent.push({ url, init });

        return Promise.resolve({
            ok: status >= 200 && status < 300,
            status,
            json: () => Promise.resolve(body),
        } as Response);
    }) as unknown as typeof fetch;
}

/** Адаптер стока поверх подменённой сети. */
function adapterWith(body: unknown, status = 200) {
    return createStockAdapter({ csrfToken: 'токен', fetchJson: respondWith(body, status) });
}

/** Страница выдачи в форме ответа контура. */
function page() {
    return {
        images: [
            {
                id: 101,
                previewUrl: 'https://cdn.stock.test/101_640.jpg',
                previewWidth: 640,
                previewHeight: 480,
                pageUrl: 'https://stock.test/photos/101',
                authorName: 'Аня',
            },
        ],
        nextPage: 2,
        refusalMessage: null,
    };
}

test('запрос выдачи несёт вид картинки, порядок и номер страницы', async () => {
    const result = await adapterWith(page()).searchImages({
        type: 'photo',
        query: '',
        order: 'latest',
        page: 1,
    });

    expect(sent).toHaveLength(1);
    expect(sent[0]?.url).toContain('type=photo');
    expect(sent[0]?.url).toContain('order=latest');
    expect(sent[0]?.url).toContain('page=1');
    // Пустая строка поиска в запрос не попадает: это выдача без слова поиска.
    expect(sent[0]?.url).not.toContain('query=');
    expect(result.images).toHaveLength(1);
    expect(result.nextPage).toBe(2);
    expect(result.refusalMessage).toBeNull();
});

test('выбранный порядок и строка поиска уходят в запрос', async () => {
    await adapterWith(page()).searchImages({
        type: 'illustration',
        query: '  кот  ',
        order: 'popular',
        page: 3,
    });

    expect(sent[0]?.url).toContain('type=illustration');
    expect(sent[0]?.url).toContain('order=popular');
    expect(sent[0]?.url).toContain('page=3');
    expect(decodeURIComponent(sent[0]?.url ?? '')).toContain('query=кот');
});

test('отказ выдачи приходит причиной словами, а не ошибкой', async () => {
    const result = await adapterWith({
        images: [],
        nextPage: null,
        refusalMessage: 'Сейчас слишком много запросов к Pixabay.',
    }).searchImages({ type: 'illustration', query: 'кот', order: 'latest', page: 1 });

    expect(result.images).toHaveLength(0);
    expect(result.nextPage).toBeNull();
    expect(result.refusalMessage).toBe('Сейчас слишком много запросов к Pixabay.');
});

test('добавление картинки уходит идентификатором с токеном запроса', async () => {
    const result = await adapterWith({
        isUploaded: true,
        image: null,
        refusalMessage: null,
        usedCount: 1,
        limit: 100,
    }).importImage(777);

    expect(sent[0]?.url).toBe('/app/image-editor/gallery-images/from-stock');
    expect(sent[0]?.init?.method).toBe('POST');
    expect(sent[0]?.init?.body).toBe(JSON.stringify({ imageId: 777 }));
    expect((sent[0]?.init?.headers as Record<string, string>)['X-CSRF-TOKEN']).toBe('токен');
    expect(result.isUploaded).toBe(true);
});
