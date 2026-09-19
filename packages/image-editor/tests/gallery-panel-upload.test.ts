import { expect, test, vi } from 'vitest';
import { QueryClient } from '@tanstack/vue-query';
import { uploadGalleryFiles } from '../src/plugins/image/insert';
import type { GalleryAdapter, GalleryImage } from '../src/plugins/image/gallery-adapter';
import { galleryQueryKey } from '../src/plugins/image/gallery-queries';

const image: GalleryImage = {
    id: 1,
    url: '/image.png',
    previewUrl: '/image.png',
    fileName: 'image.png',
    width: 100,
    height: 100,
    createdAt: null,
};
const rules = { acceptedTypes: ['image/png'], maxBytes: 1024 };

test('загрузка из панели обновляет галерею без доступа к холсту', async () => {
    const queryClient = new QueryClient();
    queryClient.setQueryData(galleryQueryKey(), { images: [] });
    const notify = vi.fn();
    const uploadImage = vi.fn(async () => ({
        isUploaded: true,
        image,
        refusalMessage: null,
        usedCount: 1,
        limit: 10,
    }));
    const adapter: GalleryAdapter = {
        uploadImage,
        listImages: async () => ({ images: [image], nextCursor: null, usedCount: 1, limit: 10 }),
        deleteImage: async () => {},
    };
    await uploadGalleryFiles(
        { queryClient, notify },
        adapter,
        [new File(['a'], 'image.png', { type: 'image/png' })],
        rules,
    );
    expect(uploadImage).toHaveBeenCalledOnce();
    expect(queryClient.getQueryState(galleryQueryKey())?.isInvalidated).toBe(true);
    expect(notify).not.toHaveBeenCalled();
    await uploadGalleryFiles(
        { queryClient, notify },
        adapter,
        [new File(['a'], 'text.txt', { type: 'text/plain' })],
        rules,
    );
    expect(uploadImage).toHaveBeenCalledOnce();
    expect(notify).toHaveBeenCalledOnce();
});
