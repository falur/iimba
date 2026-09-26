import type {
    GalleryUploadResult,
    StockAdapter,
    StockImage,
    StockImagePage,
    StockSearchRequest,
} from '@iimba/image-editor';
import type { RequestOptions } from './request';
import { createJsonRequest, readArray, readString } from './request';

/** Адреса маршрутов стока. */
export interface StockRoutes {
    readonly images: string;
    readonly import: string;
}

/** Адреса стока по умолчанию. */
export const DEFAULT_STOCK_ROUTES: StockRoutes = {
    images: '/app/image-editor/stock-images',
    import: '/app/image-editor/gallery-images/from-stock',
};

/** Из чего собирается адаптер стока. */
export interface StockAdapterOptions extends RequestOptions {
    readonly routes?: StockRoutes;
}

/**
 * Адаптер стокового источника поверх JSON-маршрутов приложения. Плагин
 * редактора адресов не знает и в сеть не ходит: сюда приходят только две
 * его операции — страница выдачи и добавление картинки в галерею.
 */
export function createStockAdapter(options: StockAdapterOptions): StockAdapter {
    const routes = options.routes ?? DEFAULT_STOCK_ROUTES;
    const request = createJsonRequest(options);

    return {
        async searchImages(search: StockSearchRequest): Promise<StockImagePage> {
            const query = new URLSearchParams({
                type: search.type,
                order: search.order,
                page: String(search.page),
            });

            if (search.query.trim() !== '') {
                query.set('query', search.query.trim());
            }

            const payload = await request(`${routes.images}?${query.toString()}`);

            return {
                images: readArray(payload, 'images') as readonly StockImage[],
                nextPage: readNextPage(payload),
                refusalMessage: readString(payload, 'refusalMessage'),
            };
        },

        async importImage(id: number): Promise<GalleryUploadResult> {
            const payload = await request(routes.import, {
                method: 'POST',
                body: JSON.stringify({ imageId: id }),
            });

            return payload as GalleryUploadResult;
        },
    };
}

/** Номер следующей страницы; `null` — выдача кончилась. */
function readNextPage(payload: unknown): number | null {
    if (typeof payload !== 'object' || payload === null) {
        return null;
    }

    const value = (payload as Record<string, unknown>).nextPage;

    return typeof value === 'number' && value > 0 ? value : null;
}
