import { addObject } from '../../core/commands';
import { createSceneObject } from '../../core/document';
import type { EditorContext } from '../../core/plugins';
import type { Point } from '../../core/viewport';
import { createObjectId } from '../object-id';
import type { ImageFileRules } from './files';
import { fitImageToCanvas, placeImageAt } from './fitting';
import type { GalleryAdapter, GalleryImage } from './gallery-adapter';
import { galleryQueryKey } from './gallery-queries';
import { uploadToGallery } from './gallery-upload';
import type { ImageObjectData } from './image-object';
import { IMAGE_OBJECT_TYPE, measureImage } from './image-object';

/**
 * Положить изображение на холст. Без точки вставки картинка вписывается
 * в холст целиком, с точкой — встаёт серединой под указатель.
 */
export async function insertImage(
    context: EditorContext,
    source: ImageObjectData,
    point: Point | null,
    name: string,
): Promise<string | null> {
    let size: { width: number; height: number };

    try {
        size = await measureImage(source.src, source.isCrossOrigin);
    } catch {
        context.notify(`Изображение «${name}» не загрузилось и на холст не попало.`);

        return null;
    }

    const canvas = context.document.document.canvas;
    const bounds =
        point === null ? fitImageToCanvas(size, canvas) : placeImageAt(size, canvas, point);
    const id = createObjectId(IMAGE_OBJECT_TYPE);

    context.document.apply((document) =>
        addObject(
            document,
            createSceneObject<ImageObjectData>({
                id,
                type: IMAGE_OBJECT_TYPE,
                data: source,
                name,
                ...bounds,
            }),
        ),
    );

    context.selection.select([id]);

    return id;
}

/**
 * Положить на холст картинку галереи. На холст встаёт адрес файла в объектном
 * хранилище, а не его содержимое: черновик тогда хранит короткую ссылку,
 * а не картинку целиком. Хранилище лежит на другом домене, поэтому изображение
 * запрашивается с разрешением стороннего источника — без него браузер
 * запретит снимок холста.
 */
export function insertGalleryImage(
    context: EditorContext,
    image: GalleryImage,
    point: Point | null,
): Promise<string | null> {
    return insertImage(context, { src: image.url, isCrossOrigin: true }, point, image.fileName);
}

/**
 * Провести файлы с устройства через галерею и положить их на холст. Файл,
 * не прошедший правила типа и размера, до сервера не доходит — с объяснением,
 * что именно не подошло. После загрузки сетка галереи перечитывается,
 * и загруженное видно в ней сразу.
 */
export async function uploadAndInsertFiles(
    context: EditorContext,
    adapter: GalleryAdapter,
    files: readonly File[],
    rules: ImageFileRules,
    point: Point | null,
): Promise<void> {
    for (const file of files) {
        const outcome = await uploadToGallery(adapter, file, rules);

        if (!outcome.isUploaded) {
            context.notify(outcome.reason);

            continue;
        }

        await refreshGallery(context);
        await insertGalleryImage(context, outcome.image, point);
    }
}

/** Перечитать сетку галереи: загруженное и удалённое видно сразу. */
export function refreshGallery(context: Pick<EditorContext, 'queryClient'>): Promise<void> {
    return context.queryClient.invalidateQueries({ queryKey: galleryQueryKey() });
}

/** Загрузка из панели пополняет галерею без изменения сцены. */
export async function uploadGalleryFiles(
    context: Pick<EditorContext, 'notify' | 'queryClient'>,
    adapter: GalleryAdapter,
    files: readonly File[],
    rules: ImageFileRules,
): Promise<void> {
    for (const file of files) {
        const outcome = await uploadToGallery(adapter, file, rules);
        if (!outcome.isUploaded) context.notify(outcome.reason);
        else await refreshGallery(context);
    }
}
