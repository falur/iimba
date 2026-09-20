import type { EditorContext } from '../../core/plugins';
import type { GalleryImage } from '../image';
import { insertGalleryImage, refreshGallery } from '../image';
import type { StockAdapter, StockImage } from './adapter';

/** Что вышло из добавления картинки стока: она в галерее либо причина отказа. */
export interface StockImportOutcome {
    readonly isImported: boolean;
    /** Картинка галереи; `null` — добавления не было. */
    readonly image: GalleryImage | null;
    /** Причина отказа словами; пустая строка не бывает. */
    readonly reason: string;
}

/**
 * Добавить картинку стока в галерею. Отказ — исчерпанный предел галереи,
 * исчезнувшая у источника картинка, его недоступность — приходит причиной
 * словами, а сбой сети объясняется отдельно: без ответа сервера причины нет.
 */
export async function importStockImage(
    adapter: StockAdapter,
    image: StockImage,
): Promise<StockImportOutcome> {
    let result;

    try {
        result = await adapter.importImage(image.id);
    } catch {
        return {
            isImported: false,
            image: null,
            reason: 'Картинку добавить не удалось: нет связи с сервером.',
        };
    }

    if (!result.isUploaded || result.image === null) {
        return {
            isImported: false,
            image: null,
            reason: result.refusalMessage ?? 'Картинку добавить не удалось.',
        };
    }

    return { isImported: true, image: result.image, reason: '' };
}

/**
 * Провести картинку стока через галерею и положить её на холст. На холст
 * встаёт адрес хранимой у нас копии: адрес источника там запрещён его
 * правилами, да и снимок холста с чужим доменом браузер не дал бы сделать.
 * Сетка галереи после добавления перечитывается — картинка видна в ней сразу.
 */
export async function importAndInsertStockImage(
    context: EditorContext,
    adapter: StockAdapter,
    image: StockImage,
): Promise<string | null> {
    const outcome = await importStockImage(adapter, image);

    if (!outcome.isImported || outcome.image === null) {
        context.notify(outcome.reason);

        return null;
    }

    await refreshGallery(context);

    return insertGalleryImage(context, outcome.image, null);
}
