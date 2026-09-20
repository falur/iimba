import type { InfiniteData } from '@tanstack/vue-query';
import type {
    StockAdapter,
    StockImage,
    StockImageOrder,
    StockImagePage,
    StockImageType,
} from './adapter';

/** Начало ключей запросов плагина: чужих запросов редактора он не задевает. */
export const STOCK_QUERY_ROOT = 'image-editor:stock';

/**
 * Сколько уже полученная выдача считается свежей, миллисекунды. Источник
 * отвечает секундами, а его выдача за минуты не меняется, поэтому возврат
 * к прежней подвкладке или к прежнему слову показывает готовое вместо
 * нового ожидания.
 */
export const STOCK_STALE_TIME_MS = 5 * 60 * 1000;

/**
 * Строка поиска в том виде, в каком она попадает в ключ запроса: лишние
 * пробелы и регистр выдачу не меняют, и запрос из-за них не повторяется.
 */
export function normalizeStockQuery(query: string): string {
    return query.trim().toLowerCase();
}

/**
 * Ключ постраничной выдачи. В него входят вид картинки, строка поиска
 * и порядок, поэтому подвкладки не смешивают выдачи, смена порядка показывает
 * свою, а возврат к прежней подвкладке — её результат сразу.
 */
export function stockQueryKey(
    type: StockImageType,
    query: string,
    order: StockImageOrder,
): readonly unknown[] {
    return [STOCK_QUERY_ROOT, 'list', type, normalizeStockQuery(query), order];
}

/**
 * Постраничный запрос выдачи. Постраничность номерная: выдача источника
 * при одном и том же запросе не сдвигается, а кнопка «Показать ещё»
 * дочитывает следующую страницу.
 */
export function stockPageQuery(
    adapter: StockAdapter,
    type: StockImageType,
    query: string,
    order: StockImageOrder,
): {
    queryKey: readonly unknown[];
    queryFn: (context: { pageParam: number }) => Promise<StockImagePage>;
    initialPageParam: number;
    getNextPageParam: (lastPage: StockImagePage) => number | null;
    staleTime: number;
    refetchOnWindowFocus: false;
    placeholderData: (
        previousData: StockPages | undefined,
        previousQuery: { queryKey: readonly unknown[] } | undefined,
    ) => StockPages | undefined;
} {
    return {
        queryKey: stockQueryKey(type, query, order),
        queryFn: ({ pageParam }) => adapter.searchImages({ type, query, order, page: pageParam }),
        initialPageParam: 1,
        getNextPageParam: (lastPage) => lastPage.nextPage,
        staleTime: STOCK_STALE_TIME_MS,
        // Возврат в окно редактора выдачу не перезапрашивает: она не устаревает
        // от того, что человек отвлёкся на другую вкладку браузера.
        refetchOnWindowFocus: false,
        // Пока новая выдача по тому же разделу идёт, на месте остаётся прежняя:
        // источник отвечает секундами, и пустая панель на это время выглядела бы
        // поломкой. Смена подвкладки или порядка прежнюю плитку убирает.
        placeholderData: (previousData, previousQuery) =>
            previousStockPages(type, order, previousData, previousQuery),
    };
}

/** Выдача всех загруженных страниц в том виде, в каком её держит запрос. */
export type StockPages = InfiniteData<StockImagePage, number>;

/**
 * Прежняя выдача, которую видно, пока идёт новая. Она остаётся только тогда,
 * когда меняется слово поиска: подвкладка и порядок — это другая выдача,
 * и чужие картинки под сменившимся заголовком сбивали бы с толку.
 */
export function previousStockPages(
    type: StockImageType,
    order: StockImageOrder,
    previousData: StockPages | undefined,
    previousQuery: { queryKey: readonly unknown[] } | undefined,
): StockPages | undefined {
    const key = previousQuery?.queryKey;

    if (key === undefined || key[2] !== type || key[4] !== order) {
        return undefined;
    }

    return previousData;
}

/** Картинки всех загруженных страниц подряд, в порядке источника. */
export function flattenStockPages(pages: readonly StockImagePage[]): readonly StockImage[] {
    return pages.flatMap((page) => page.images);
}

/**
 * Причина отказа по свежей странице; `null` — отказа не было. Уже показанная
 * плитка при отказе остаётся на месте, поэтому причина живёт рядом с ней,
 * а не вместо неё.
 */
export function stockRefusal(pages: readonly StockImagePage[]): string | null {
    return pages[pages.length - 1]?.refusalMessage ?? null;
}
