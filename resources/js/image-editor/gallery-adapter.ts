import type {
    GalleryAdapter,
    GalleryImage,
    GalleryPage,
    GalleryUploadResult,
} from '@iimba/image-editor';
import type { RequestOptions } from './request';
import { createJsonRequest, readArray, readNumber, readString } from './request';

/** Адреса маршрутов галереи. */
export interface GalleryRoutes {
    readonly images: string;
    /** Адрес одной картинки: `{media}` заменяется её идентификатором. */
    readonly image: string;
}

/** Адреса галереи по умолчанию. */
export const DEFAULT_GALLERY_ROUTES: GalleryRoutes = {
    images: '/app/image-editor/gallery-images',
    image: '/app/image-editor/gallery-images/{media}',
};

/** Из чего собирается адаптер галереи. */
export interface GalleryAdapterOptions extends RequestOptions {
    readonly routes?: GalleryRoutes;
}

/**
 * Адаптер галереи поверх JSON-маршрутов приложения. Плагин редактора адресов
 * не знает и в сеть не ходит: сюда приходят только три его операции.
 */
export function createGalleryAdapter(options: GalleryAdapterOptions): GalleryAdapter {
    const routes = options.routes ?? DEFAULT_GALLERY_ROUTES;
    const request = createJsonRequest(options);

    return {
        async listImages(cursor: string | null): Promise<GalleryPage> {
            const query = cursor === null ? '' : `?cursor=${encodeURIComponent(cursor)}`;
            const payload = await request(`${routes.images}${query}`);

            return {
                images: readArray(payload, 'images') as readonly GalleryImage[],
                nextCursor: readString(payload, 'nextCursor'),
                usedCount: readNumber(payload, 'usedCount'),
                limit: readNumber(payload, 'limit'),
            };
        },

        async uploadImage(file: File): Promise<GalleryUploadResult> {
            const body = new FormData();

            body.append('file', file);

            // Заголовок типа содержимого запросу не навязывается: его вместе
            // с границей частей проставляет браузер сам.
            const payload = await request(routes.images, { method: 'POST', body });

            return payload as GalleryUploadResult;
        },

        async deleteImage(id: number): Promise<void> {
            await request(routes.image.replace('{media}', String(id)), { method: 'DELETE' });
        },
    };
}
