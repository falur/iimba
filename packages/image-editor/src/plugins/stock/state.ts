import { ref } from 'vue';
import type { Ref } from 'vue';
import type { StockImageOrder, StockImageType } from './adapter';
import { STOCK_IMAGE_TYPES } from './adapter';

/** Подписи подвкладок. */
export const STOCK_TYPE_LABELS: Record<StockImageType, string> = {
    photo: 'Фото',
    illustration: 'Рисунки',
};

/** Подписи порядков выдачи. */
export const STOCK_ORDER_LABELS: Record<StockImageOrder, string> = {
    latest: 'Последние',
    popular: 'Популярные',
};

/** Порядок, с которым вкладка открывается: свежие работы источника. */
export const DEFAULT_STOCK_ORDER: StockImageOrder = 'latest';

/**
 * Состояние вкладки стока: выбранная подвкладка, строка поиска каждой из них
 * и общий на всю вкладку порядок выдачи. Живёт оно в плагине, а не в панели:
 * переключение разделов ленты панель размонтирует, и без этого и выбор
 * подвкладки, и набранный запрос, и порядок терялись бы при каждом
 * возвращении.
 */
export interface StockState {
    /** Выбранная подвкладка. */
    readonly activeType: Ref<StockImageType>;
    /** Порядок выдачи: он общий на вкладку, а не на подвкладку. */
    readonly order: Ref<StockImageOrder>;
    /** Строка поиска подвкладки. */
    queryOf(type: StockImageType): string;
    /** Запомнить строку поиска подвкладки. */
    setQuery(type: StockImageType, query: string): void;
}

/**
 * Идёт ли поиск прямо сейчас: либо запрос в пути, либо набранное ещё
 * не ушло искаться — между последней буквой и уходом запроса проходит
 * задержка, и всё это время панель обязана показывать работу.
 */
export function isSearchPending(typed: string, submitted: string, isFetching: boolean): boolean {
    return isFetching || typed.trim() !== submitted.trim();
}

/**
 * Состояние вкладки стока с пустыми запросами и порядком по умолчанию:
 * пустая строка — это вся выдача вида, а не отсутствие поиска.
 */
export function createStockState(): StockState {
    const activeType = ref<StockImageType>(STOCK_IMAGE_TYPES[0]);
    const order = ref<StockImageOrder>(DEFAULT_STOCK_ORDER);
    const queries = ref<Record<StockImageType, string>>({
        photo: '',
        illustration: '',
    });

    return {
        activeType,
        order,
        queryOf: (type) => queries.value[type],
        setQuery: (type, query) => {
            queries.value = { ...queries.value, [type]: query };
        },
    };
}
