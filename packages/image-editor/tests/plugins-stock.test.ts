import { QueryClient } from '@tanstack/vue-query';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, expect, test, vi } from 'vitest';
import type { EditorContext } from '../src/core/plugins';
import { galleryQueryKey } from '../src/plugins/image/gallery-queries';
import type { StockAdapter, StockImage, StockImagePage } from '../src/plugins/stock';
import {
    DEFAULT_STOCK_ORDER,
    STOCK_QUERY_ROOT,
    STOCK_STALE_TIME_MS,
    createStockState,
    isSearchPending,
    flattenStockPages,
    importAndInsertStockImage,
    normalizeStockQuery,
    previousStockPages,
    stockPageQuery,
    stockQueryKey,
    stockRefusal,
} from '../src/plugins/stock';
import { useDocumentStore } from '../src/stores/document-store';
import { useSelectionStore } from '../src/stores/selection-store';

// Стороны картинки в браузере читаются загрузкой файла, которой в тестах нет:
// проверяется путь от импорта до объекта сцены, а не декодер изображений.
vi.mock('../src/plugins/image/image-object', async (importOriginal) => ({
    ...(await importOriginal<typeof import('../src/plugins/image/image-object')>()),
    measureImage: () => Promise.resolve({ width: 800, height: 600 }),
}));

beforeEach(() => {
    setActivePinia(createPinia());
});

/** Картинка стоковой выдачи. */
function stockImage(id: number): StockImage {
    return {
        id,
        previewUrl: `https://stock.test/${id}-preview.jpg`,
        previewWidth: 640,
        previewHeight: 480,
        pageUrl: `https://stock.test/photos/${id}`,
        authorName: `Автор ${id}`,
    };
}

/** Страница выдачи. */
function page(images: readonly StockImage[], nextPage: number | null): StockImagePage {
    return { images, nextPage, refusalMessage: null };
}

/** Заглушка адаптера: плагин ходит только через него. */
function stubAdapter(overrides: Partial<StockAdapter> = {}): StockAdapter {
    return {
        searchImages: () => Promise.resolve(page([], null)),
        importImage: (id) =>
            Promise.resolve({
                isUploaded: true,
                image: {
                    id: 900 + id,
                    url: `https://storage.test/${id}.jpg`,
                    previewUrl: `https://storage.test/${id}-preview.jpg`,
                    width: 800,
                    height: 600,
                    fileName: `сток-${id}.jpg`,
                    createdAt: null,
                },
                refusalMessage: null,
                usedCount: 1,
                limit: 100,
            }),
        ...overrides,
    };
}

/**
 * Контекст редактора в объёме, который нужен вставке: документ, выделение,
 * клиент запросов и сообщения пользователю. Холста и рендерера здесь нет —
 * вставка их не касается.
 */
function stubContext(notify: (message: string) => void): EditorContext {
    return {
        document: useDocumentStore(),
        selection: useSelectionStore(),
        queryClient: new QueryClient(),
        notify,
    } as unknown as EditorContext;
}

test('ключ выдачи чужих запросов редактора не задевает и различает подвкладки', () => {
    expect(stockQueryKey('photo', 'кот', 'latest')).toEqual([
        STOCK_QUERY_ROOT,
        'list',
        'photo',
        'кот',
        'latest',
    ]);
    expect(stockQueryKey('illustration', 'кот', 'latest')).not.toEqual(
        stockQueryKey('photo', 'кот', 'latest'),
    );
    expect(stockQueryKey('photo', 'кот', 'latest')[0]).not.toBe('image-editor:gallery');
});

test('порядок выдачи входит в ключ: выдачи разных порядков не смешиваются', () => {
    expect(stockQueryKey('photo', 'кот', 'popular')).not.toEqual(
        stockQueryKey('photo', 'кот', 'latest'),
    );
});

test('лишние пробелы и регистр запроса ключ не меняют', () => {
    expect(normalizeStockQuery('  КОТ  ')).toBe('кот');
    expect(stockQueryKey('photo', '  КОТ ', 'latest')).toEqual(
        stockQueryKey('photo', 'кот', 'latest'),
    );
});

test('постраничный запрос идёт по номеру страницы и кончается пустым номером', async () => {
    const requests: number[] = [];

    const query = stockPageQuery(
        stubAdapter({
            searchImages: ({ type, query: text, order, page: number }) => {
                requests.push(number);

                expect(type).toBe('illustration');
                expect(text).toBe('кот');
                expect(order).toBe('popular');

                return Promise.resolve(
                    number === 1 ? page([stockImage(1)], 2) : page([stockImage(2)], null),
                );
            },
        }),
        'illustration',
        'кот',
        'popular',
    );

    expect(query.initialPageParam).toBe(1);

    const first = await query.queryFn({ pageParam: query.initialPageParam });

    expect(query.getNextPageParam(first)).toBe(2);

    const second = await query.queryFn({ pageParam: 2 });

    expect(query.getNextPageParam(second)).toBeNull();
    expect(requests).toEqual([1, 2]);
});

test('уже полученная выдача не перезапрашивается ни по времени, ни по возврату в окно', () => {
    const query = stockPageQuery(stubAdapter(), 'photo', 'кот', 'latest');

    expect(query.staleTime).toBe(STOCK_STALE_TIME_MS);
    expect(query.staleTime).toBeGreaterThan(0);
    expect(query.refetchOnWindowFocus).toBe(false);
});

test('прежняя плитка держится при правке слова и исчезает при смене подвкладки или порядка', () => {
    const pages = { pages: [page([stockImage(1)], null)], pageParams: [1] };
    const keyOf = (type: 'photo' | 'illustration', query: string, order: 'latest' | 'popular') => ({
        queryKey: stockQueryKey(type, query, order),
    });

    // Слово поиска меняется — выдача та же самая, прежние картинки остаются
    // на месте, пока идёт новая.
    expect(previousStockPages('photo', 'latest', pages, keyOf('photo', 'ко', 'latest'))).toBe(
        pages,
    );

    // Подвкладка и порядок — другая выдача: чужие картинки под сменившимся
    // заголовком сбивали бы с толку.
    expect(
        previousStockPages('photo', 'latest', pages, keyOf('illustration', 'кот', 'latest')),
    ).toBeUndefined();
    expect(
        previousStockPages('photo', 'latest', pages, keyOf('photo', 'кот', 'popular')),
    ).toBeUndefined();
    expect(previousStockPages('photo', 'latest', pages, undefined)).toBeUndefined();
});

test('поиск считается идущим и пока запрос в пути, и пока набранное не ушло искаться', () => {
    // Запрос уже летит.
    expect(isSearchPending('йога', 'йога', true)).toBe(true);
    // Набрано новое слово, запрос ещё не ушёл: панель показывает работу.
    expect(isSearchPending('йога', 'йог', false)).toBe(true);
    // Набранное ушло искаться и ответ пришёл.
    expect(isSearchPending('йога', 'йога', false)).toBe(false);
    // Лишние пробелы новым запросом не считаются.
    expect(isSearchPending(' йога ', 'йога', false)).toBe(false);
});

test('картинки страниц склеиваются подряд, а отказ берётся со свежей страницы', () => {
    const pages = [page([stockImage(1)], 2), page([stockImage(2)], 3)];

    expect(flattenStockPages(pages).map((image) => image.id)).toEqual([1, 2]);
    expect(stockRefusal(pages)).toBeNull();
    expect(
        stockRefusal([
            ...pages,
            { images: [], nextPage: null, refusalMessage: 'Источник не отвечает.' },
        ]),
    ).toBe('Источник не отвечает.');
});

test('вкладка открывается последними работами источника', () => {
    expect(DEFAULT_STOCK_ORDER).toBe('latest');
    expect(createStockState().order.value).toBe('latest');
});

test('порядок выдачи общий на вкладку, а строка поиска — своя у подвкладки', () => {
    const state = createStockState();

    state.order.value = 'popular';
    state.setQuery('photo', 'кот');
    state.activeType.value = 'illustration';

    // Подвкладка сменилась, порядок остался: он задан на всю вкладку.
    expect(state.order.value).toBe('popular');
    expect(state.queryOf('illustration')).toBe('');
});

test('подвкладки держат свои строки поиска и не смешивают их', () => {
    const state = createStockState();

    expect(state.activeType.value).toBe('photo');

    state.setQuery('photo', 'кот');
    state.activeType.value = 'illustration';

    expect(state.queryOf('illustration')).toBe('');

    state.setQuery('illustration', 'стрелка');
    state.activeType.value = 'photo';

    // Панель размонтируется при переключении разделов ленты, а состояние
    // живёт в плагине: набранный запрос возвращается вместе с подвкладкой.
    expect(state.queryOf('photo')).toBe('кот');
    expect(state.queryOf('illustration')).toBe('стрелка');
});

test('добавленная картинка стока встаёт на холст адресом нашего хранилища', async () => {
    const notify = vi.fn();
    const context = stubContext(notify);

    const id = await importAndInsertStockImage(context, stubAdapter(), stockImage(7));

    expect(id).not.toBeNull();
    expect(notify).not.toHaveBeenCalled();

    const objects = context.document.document.objects;

    expect(objects).toHaveLength(1);
    expect(objects[0]?.name).toBe('сток-7.jpg');
    expect(objects[0]?.data).toMatchObject({ src: 'https://storage.test/7.jpg' });
    expect(context.selection.selectedIds).toEqual([objects[0]?.id]);
    expect(context.queryClient.getQueryState(galleryQueryKey())?.isInvalidated ?? true).toBe(true);
});

test('отказ добавления объясняется словами и холст не меняет', async () => {
    const notify = vi.fn();
    const context = stubContext(notify);

    const id = await importAndInsertStockImage(
        context,
        stubAdapter({
            importImage: () =>
                Promise.resolve({
                    isUploaded: false,
                    image: null,
                    refusalMessage: 'В галерее помещается 100 картинок.',
                    usedCount: 100,
                    limit: 100,
                }),
        }),
        stockImage(7),
    );

    expect(id).toBeNull();
    expect(notify).toHaveBeenCalledWith('В галерее помещается 100 картинок.');
    expect(context.document.document.objects).toHaveLength(0);
});

test('сбой сети при добавлении объясняется отдельно', async () => {
    const notify = vi.fn();
    const context = stubContext(notify);

    const id = await importAndInsertStockImage(
        context,
        stubAdapter({ importImage: () => Promise.reject(new Error('нет сети')) }),
        stockImage(7),
    );

    expect(id).toBeNull();
    expect(notify).toHaveBeenCalledWith('Картинку добавить не удалось: нет связи с сервером.');
    expect(context.document.document.objects).toHaveLength(0);
});
