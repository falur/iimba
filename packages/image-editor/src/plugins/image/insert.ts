import { addObject } from '../../core/commands';
import { createSceneObject } from '../../core/document';
import type { EditorContext } from '../../core/plugins';
import type { Point } from '../../core/viewport';
import { createObjectId } from '../object-id';
import type { ImageFileRules } from './files';
import { checkImageFile } from './files';
import { fitImageToCanvas, placeImageAt } from './fitting';
import type { ImageObjectData } from './image-object';
import { IMAGE_OBJECT_TYPE, measureImage, readFileAsDataUrl } from './image-object';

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
 * Положить на холст файлы с устройства. Файл, не прошедший правила типа
 * и размера, не принимается — с объяснением, что именно не подошло.
 */
export async function insertImageFiles(
    context: EditorContext,
    files: readonly File[],
    rules: ImageFileRules,
    point: Point | null,
): Promise<void> {
    for (const file of files) {
        const check = checkImageFile(file, rules);

        if (!check.isAccepted) {
            context.notify(check.reason);

            continue;
        }

        try {
            const src = await readFileAsDataUrl(file);

            await insertImage(context, { src, isCrossOrigin: false }, point, file.name);
        } catch {
            context.notify(`Файл «${file.name}» прочитать не удалось.`);
        }
    }
}
