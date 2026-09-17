/**
 * Отдать файл на скачивание. Временная ссылка на данные снимается сразу
 * после нажатия: браузер держит её до конца страницы, а снимок холста
 * весит десятки мегабайт.
 */
export function downloadBlob(blob: Blob, fileName: string): void {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');

    link.href = url;
    link.download = fileName;
    link.style.display = 'none';

    document.body.append(link);
    link.click();
    link.remove();

    URL.revokeObjectURL(url);
}
