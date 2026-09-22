import type { GalleryUploadResult } from '../image';

/**
 * Стоковый источник картинок приходит в плагин снаружи. Плагин сам в сеть
 * не ходит и адресов приложения не знает: он вызывает операции этого объекта.
 * Поэтому та же вкладка работает и с заглушкой в песочнице, и с другим
 * источником картинок.
 */

/**
 * Виды картинок: у каждого своя подвкладка со своим поиском и своей выдачей.
 * Вектора отдельным видом здесь нет: у источника векторные работы входят
 * в рисунки, и отдельная подвкладка почти полностью их повторяла.
 */
export const STOCK_IMAGE_TYPES = ['photo', 'illustration'] as const;

/** Вид картинки. Это фильтр выдачи, а не формат: на холст встаёт растр. */
export type StockImageType = (typeof STOCK_IMAGE_TYPES)[number];

/** Порядок выдачи: свежие работы или то, что уже набрало отклик у источника. */
export const STOCK_IMAGE_ORDERS = ['latest', 'popular'] as const;

/** Порядок выдачи. */
export type StockImageOrder = (typeof STOCK_IMAGE_ORDERS)[number];

/** Картинка стоковой выдачи. */
export interface StockImage {
    readonly id: number;
    /** Адрес превью: его показывает плитка. Сам файл скачивает сервер. */
    readonly previewUrl: string;
    /** Стороны превью: по ним плитка держит пропорции до загрузки картинки. */
    readonly previewWidth: number;
    readonly previewHeight: number;
    /** Страница картинки у источника: ссылку требуют его правила. */
    readonly pageUrl: string;
    readonly authorName: string;
}

/** Страница выдачи: картинки, следующая страница и причина отказа словами. */
export interface StockImagePage {
    readonly images: readonly StockImage[];
    /** Номер следующей страницы; `null` — выдача кончилась. */
    readonly nextPage: number | null;
    /** Причина отказа словами; `null` — выдача пришла. */
    readonly refusalMessage: string | null;
}

/** Запрос страницы выдачи. */
export interface StockSearchRequest {
    readonly type: StockImageType;
    /** Строка поиска; пустая означает всю выдачу этого вида. */
    readonly query: string;
    /** Порядок выдачи: он общий на вкладку, а не на подвкладку. */
    readonly order: StockImageOrder;
    readonly page: number;
}

/** Операции стокового источника, которые плагину передают снаружи. */
export interface StockAdapter {
    /** Страница выдачи по виду картинки, строке поиска, порядку и номеру страницы. */
    searchImages(request: StockSearchRequest): Promise<StockImagePage>;
    /**
     * Добавить выбранную картинку в галерею пользователя. Отвечает тем же,
     * чем загрузка файла: картинка попадает в галерею, и на холст встаёт
     * её адрес в нашем хранилище, а не адрес источника.
     */
    importImage(id: number): Promise<GalleryUploadResult>;
}
