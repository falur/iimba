import type { ExportFormat } from './settings';

/** Расширение файла по формату снимка. */
export function exportFileExtension(format: ExportFormat): string {
    return format === 'jpeg' ? 'jpg' : 'png';
}

/**
 * Имя скачиваемого файла: по нему видно, что это результат редактора и когда
 * он собран. Дата в имени разводит несколько скачиваний одной работы —
 * иначе браузер добавлял бы к ним «(1)», «(2)».
 */
export function exportFileName(
    prefix: string,
    format: ExportFormat,
    at: Date = new Date(),
): string {
    const stamp = [
        at.getFullYear(),
        pad(at.getMonth() + 1),
        pad(at.getDate()),
        `${pad(at.getHours())}${pad(at.getMinutes())}`,
    ].join('-');

    return `${sanitize(prefix)}-${stamp}.${exportFileExtension(format)}`;
}

/** Двузначное число: «07», а не «7». */
function pad(value: number): string {
    return String(value).padStart(2, '0');
}

/**
 * Начало имени без того, что ломает имя файла: разделители пути, запрещённые
 * знаки и пробелы становятся дефисом, повторы схлопываются, края обрезаются.
 * Пустое начало заменяется словом «изображение».
 */
function sanitize(prefix: string): string {
    const cleaned = prefix
        .replaceAll(/[\\/:*?"<>|\s]+/g, '-')
        .replaceAll(/-{2,}/g, '-')
        .replaceAll(/^-+|-+$/g, '');

    return cleaned === '' ? 'изображение' : cleaned;
}
