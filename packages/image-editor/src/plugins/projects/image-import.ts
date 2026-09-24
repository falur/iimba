import { createEmptyDocument, createSceneObject } from '../../core/document';
import type { EditorDocument } from '../../core/document';
import type { EditorContext } from '../../core/plugins';
import type { ImageFileRules } from '../image/files';
import type { GalleryAdapter } from '../image/gallery-adapter';
import { uploadToGallery } from '../image/gallery-upload';
import { IMAGE_OBJECT_TYPE, measureImage } from '../image/image-object';
import type { ImageObjectData } from '../image/image-object';
import { refreshGallery } from '../image/insert';
import { createObjectId } from '../object-id';

export function imageProjectName(fileName: string): string {
    return (fileName.replace(/\.[^.]+$/, '').trim() || fileName.trim() || 'Изображение').slice(
        0,
        255,
    );
}

/** Подготовка не меняет текущий холст: проект получает сразу весь документ. */
export async function prepareImageDocument(
    context: Pick<EditorContext, 'notify' | 'queryClient'>,
    adapter: GalleryAdapter,
    file: File,
    rules: ImageFileRules,
): Promise<EditorDocument | null> {
    const outcome = await uploadToGallery(adapter, file, rules);
    if (!outcome.isUploaded) {
        context.notify(outcome.reason);
        return null;
    }
    await refreshGallery(context);
    const image = outcome.image;
    const size = await measureImage(image.url, true);
    return {
        ...createEmptyDocument(size),
        objects: [
            createSceneObject<ImageObjectData>({
                id: createObjectId(IMAGE_OBJECT_TYPE),
                type: IMAGE_OBJECT_TYPE,
                name: image.fileName,
                ...size,
                data: { src: image.url, isCrossOrigin: true },
            }),
        ],
    };
}
