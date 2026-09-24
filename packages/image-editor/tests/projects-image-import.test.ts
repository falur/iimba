import { QueryClient } from '@tanstack/vue-query';
import { expect, test, vi } from 'vitest';
import { DEFAULT_ACCEPTED_TYPES, DEFAULT_MAX_BYTES } from '../src/plugins/image/files';
import type { GalleryAdapter } from '../src/plugins/image/gallery-adapter';
import { measureImage } from '../src/plugins/image/image-object';
import { imageProjectName, prepareImageDocument } from '../src/plugins/projects/image-import';

vi.mock('../src/plugins/image/image-object', () => ({
    IMAGE_OBJECT_TYPE: 'image',
    measureImage: vi.fn(),
}));
const rules = { acceptedTypes: DEFAULT_ACCEPTED_TYPES, maxBytes: DEFAULT_MAX_BYTES };

function adapter(): GalleryAdapter {
    return {
        listImages: vi.fn(),
        deleteImage: vi.fn(),
        uploadImage: vi.fn().mockResolvedValue({
            isUploaded: true,
            image: {
                id: 1,
                url: 'https://example.test/photo.png',
                previewUrl: '',
                width: null,
                height: null,
                fileName: 'Фото.png',
                createdAt: null,
            },
            refusalMessage: null,
            usedCount: 1,
            limit: 100,
        }),
    };
}

test('создаёт холст исходного размера и обычный слой изображения без смещения', async () => {
    vi.mocked(measureImage).mockResolvedValue({ width: 1920, height: 1080 });
    const result = await prepareImageDocument(
        { queryClient: new QueryClient(), notify: vi.fn() },
        adapter(),
        new File(['image'], 'Фото.png', { type: 'image/png' }),
        rules,
    );
    expect(result?.canvas).toMatchObject({ width: 1920, height: 1080 });
    expect(result?.objects).toHaveLength(1);
    expect(result?.objects[0]).toMatchObject({
        type: 'image',
        name: 'Фото.png',
        x: 0,
        y: 0,
        width: 1920,
        height: 1080,
        data: { src: 'https://example.test/photo.png', isCrossOrigin: true },
    });
});

test('неподходящий файл не отправляется в галерею', async () => {
    const gallery = adapter();
    const notify = vi.fn();
    const result = await prepareImageDocument(
        { queryClient: new QueryClient(), notify },
        gallery,
        new File(['text'], 'file.txt', { type: 'text/plain' }),
        rules,
    );
    expect(result).toBeNull();
    expect(gallery.uploadImage).not.toHaveBeenCalled();
    expect(notify).toHaveBeenCalled();
});

test('имя проекта берётся из имени файла без расширения', () => {
    expect(imageProjectName('Моя картинка.final.png')).toBe('Моя картинка.final');
    expect(imageProjectName('.png')).toBe('.png');
    expect(imageProjectName('a'.repeat(300) + '.png')).toHaveLength(255);
});
