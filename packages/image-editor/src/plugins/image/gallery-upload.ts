import type { ImageFileRules, InspectedFile } from './files';
import { checkImageFile } from './files';
import type { GalleryAdapter, GalleryImage } from './gallery-adapter';

/** Итог загрузки файла в галерею: картинка либо причина отказа словами. */
export type GalleryUploadOutcome =
    | { readonly isUploaded: true; readonly image: GalleryImage }
    | { readonly isUploaded: false; readonly reason: string };

/**
 * Дошёл ли файл до адаптера. Правила типа и размера проверяются в браузере
 * до отправки: смысла гнать заведомо неподходящий файл на сервер нет.
 * Сервер проверяет их заново — браузеру верить нельзя.
 */
export function shouldUpload(file: InspectedFile, rules: ImageFileRules): boolean {
    return checkImageFile(file, rules).isAccepted;
}

/**
 * Загрузить файл в галерею. Отказ объясняется словами: не прошедшие правила
 * файлы — своей причиной, отказ сервера — его формулировкой, сорвавшаяся
 * отправка — общим объяснением.
 */
export async function uploadToGallery(
    adapter: GalleryAdapter,
    file: File,
    rules: ImageFileRules,
): Promise<GalleryUploadOutcome> {
    const check = checkImageFile(file, rules);

    if (!check.isAccepted) {
        return { isUploaded: false, reason: check.reason };
    }

    let result;

    try {
        result = await adapter.uploadImage(file);
    } catch {
        return {
            isUploaded: false,
            reason: `Файл «${file.name}» не загрузился: попробуйте ещё раз.`,
        };
    }

    if (!result.isUploaded || result.image === null) {
        return {
            isUploaded: false,
            reason:
                result.refusalMessage ?? `Файл «${file.name}» не загрузился: попробуйте ещё раз.`,
        };
    }

    return { isUploaded: true, image: result.image };
}
