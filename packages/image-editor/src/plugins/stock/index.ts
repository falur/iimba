import { Images } from '@lucide/vue';
import { h } from 'vue';
import type { EditorContext, EditorPlugin } from '../../core/plugins';
import type { StockAdapter, StockImage } from './adapter';
import { importAndInsertStockImage } from './insert';
import { createStockState } from './state';
import StockPanel from './StockPanel.vue';

/** Настройки плагина стокового источника. */
export interface StockPluginOptions {
    /**
     * Операции стокового источника. Настройка обязательная: иначе у вкладки
     * было бы два разных поведения в зависимости от наличия сервера.
     */
    readonly adapter: StockAdapter;
    /**
     * Имя источника: им названа вкладка, им подписана строка о происхождении
     * картинок. Об именах источников пакет ничего не знает — их даёт тот,
     * кто собирает редактор.
     */
    readonly sourceName: string;
    /** Адрес источника для строки о происхождении картинок. */
    readonly sourceUrl: string;
    /** Место вкладки в ленте. */
    readonly order?: number;
}

/**
 * Картинки стокового источника: три подвкладки со своим поиском и своей
 * выдачей, добавление выбранной картинки в галерею пользователя и вставка
 * её на холст. Адрес источника на холст не попадает — туда встаёт адрес
 * хранимой копии, поэтому объект на холсте остаётся обычным изображением
 * и работает вместе с плагином изображений.
 */
export function stockPlugin(options: StockPluginOptions): EditorPlugin {
    const state = createStockState();

    return {
        id: 'stock',
        setup(context: EditorContext) {
            context.registerPanelTab({
                id: 'stock',
                title: options.sourceName,
                icon: Images,
                order: options.order ?? 25,
                panel: () =>
                    h(StockPanel, {
                        adapter: options.adapter,
                        state,
                        sourceName: options.sourceName,
                        sourceUrl: options.sourceUrl,
                        onInsert: async (image: StockImage): Promise<void> => {
                            await importAndInsertStockImage(context, options.adapter, image);
                        },
                    }),
            });
        },
    };
}

export type {
    StockAdapter,
    StockImage,
    StockImageOrder,
    StockImagePage,
    StockImageType,
    StockSearchRequest,
} from './adapter';
export { STOCK_IMAGE_ORDERS, STOCK_IMAGE_TYPES } from './adapter';
export type { StockImportOutcome } from './insert';
export { importAndInsertStockImage, importStockImage } from './insert';
export type { StockPages } from './queries';
export {
    STOCK_QUERY_ROOT,
    STOCK_STALE_TIME_MS,
    flattenStockPages,
    normalizeStockQuery,
    previousStockPages,
    stockPageQuery,
    stockQueryKey,
    stockRefusal,
} from './queries';
export type { StockState } from './state';
export {
    DEFAULT_STOCK_ORDER,
    STOCK_ORDER_LABELS,
    STOCK_TYPE_LABELS,
    createStockState,
    isSearchPending,
} from './state';
