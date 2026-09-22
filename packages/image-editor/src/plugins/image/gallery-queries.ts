import type { GalleryAdapter, GalleryImage, GalleryPage } from './gallery-adapter';

/** Начало ключей запросов галереи: чужих запросов редактора она не задевает. */
export const GALLERY_QUERY_ROOT = 'image-editor:gallery';

/** Ключ постраничного списка картинок галереи. */
export function galleryQueryKey(): readonly unknown[] {
    return [GALLERY_QUERY_ROOT, 'list'];
}

/** Постраничный запрос галереи с догрузкой по курсору. */
export function galleryPageQuery(adapter: GalleryAdapter): {
    queryKey: readonly unknown[];
    queryFn: (context: { pageParam: string | null }) => Promise<GalleryPage>;
    initialPageParam: string | null;
    getNextPageParam: (lastPage: GalleryPage) => string | null;
} {
    return {
        queryKey: galleryQueryKey(),
        queryFn: ({ pageParam }) => adapter.listImages(pageParam),
        initialPageParam: null,
        getNextPageParam: (lastPage) => lastPage.nextCursor,
    };
}

/** Картинки всех загруженных страниц подряд: свежие сверху. */
export function flattenGalleryPages(pages: readonly GalleryPage[]): readonly GalleryImage[] {
    return pages.flatMap((page) => page.images);
}

/**
 * Сколько мест в галерее занято. Счётчик приходит с каждой страницей,
 * а показывается по свежей: загрузка и удаление перечитывают список.
 */
export function galleryUsage(pages: readonly GalleryPage[]): {
    readonly usedCount: number;
    readonly limit: number;
} {
    const last = pages[pages.length - 1];

    return { usedCount: last?.usedCount ?? 0, limit: last?.limit ?? 0 };
}
