/**
 * Галерея пользователя приходит в плагин снаружи. Плагин сам в сеть не ходит
 * и адресов приложения не знает: он вызывает операции этого объекта. Поэтому
 * та же вкладка работает и с заглушкой в песочнице, и с другим хранилищем
 * картинок.
 */

/** Картинка галереи. */
export interface GalleryImage {
    readonly id: number;
    /** Адрес самого файла: он и встаёт на холст. */
    readonly url: string;
    /** Адрес превью для сетки: пока конверсии нет, он совпадает с адресом файла. */
    readonly previewUrl: string;
    /** Стороны хранимой картинки; `null` — их читает браузер из самого файла. */
    readonly width: number | null;
    readonly height: number | null;
    /** Имя исходного файла: им названа плитка и объект на холсте. */
    readonly fileName: string;
    readonly createdAt: string | null;
}

/** Страница галереи со счётчиком занятых мест. */
export interface GalleryPage {
    readonly images: readonly GalleryImage[];
    /** Курсор следующей страницы; `null` — конец списка. */
    readonly nextCursor: string | null;
    readonly usedCount: number;
    readonly limit: number;
}

/** Итог загрузки: картинка принята либо отказана с причиной словами. */
export interface GalleryUploadResult {
    readonly isUploaded: boolean;
    readonly image: GalleryImage | null;
    /** Причина отказа словами; `null` — загрузка принята. */
    readonly refusalMessage: string | null;
    readonly usedCount: number;
    readonly limit: number;
}

/** Операции галереи, которые плагину изображений передают снаружи. */
export interface GalleryAdapter {
    /** Страница галереи пользователя. */
    listImages(cursor: string | null): Promise<GalleryPage>;
    /** Загрузка картинки с устройства. */
    uploadImage(file: File): Promise<GalleryUploadResult>;
    /** Удаление своей картинки вместе с файлами. */
    deleteImage(id: number): Promise<void>;
}
