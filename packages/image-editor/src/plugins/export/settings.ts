/** Формат снимка холста. */
export type ExportFormat = 'png' | 'jpeg';

/** Форматы, в которых редактор отдаёт результат по умолчанию. */
export const DEFAULT_EXPORT_FORMATS: readonly ExportFormat[] = ['png', 'jpeg'];

/** Пределы масштаба снимка по умолчанию. */
export const DEFAULT_MIN_EXPORT_SCALE = 0.25;
export const DEFAULT_MAX_EXPORT_SCALE = 4;

/** Пределы качества JPEG: полностью размытый и несжатый файл одинаково бесполезны. */
export const MIN_EXPORT_QUALITY = 0.1;
export const MAX_EXPORT_QUALITY = 1;

/** Что выбрал пользователь перед снимком. */
export interface ExportSettings {
    format: ExportFormat;
    /** Во сколько раз снимок крупнее холста. */
    scale: number;
    /** Качество JPEG от 0 до 1; к PNG не применяется. */
    quality: number;
}

/** Пределы масштаба снимка. Их задаёт плагин, а не ядро. */
export interface ExportScaleLimits {
    min: number;
    max: number;
}

/**
 * Зажать масштаб снимка в пределы плагина. Без верхнего предела холст
 * в 8192 пикселя с масштабом 10 не поместится в память браузера, без нижнего
 * снимок перестанет быть различимым.
 */
export function clampExportScale(scale: number, limits: ExportScaleLimits): number {
    if (!Number.isFinite(scale)) {
        return limits.min;
    }

    return Math.min(Math.max(scale, limits.min), limits.max);
}

/** Зажать качество JPEG в пределы. */
export function clampExportQuality(quality: number): number {
    if (!Number.isFinite(quality)) {
        return MAX_EXPORT_QUALITY;
    }

    return Math.min(Math.max(quality, MIN_EXPORT_QUALITY), MAX_EXPORT_QUALITY);
}

/**
 * Формат снимка из числа разрешённых. Формат, которого плагину не дали,
 * заменяется первым разрешённым.
 */
export function resolveExportFormat(
    format: string,
    formats: readonly ExportFormat[],
): ExportFormat {
    const allowed = formats.length > 0 ? formats : DEFAULT_EXPORT_FORMATS;

    return allowed.includes(format as ExportFormat)
        ? (format as ExportFormat)
        : (allowed[0] as ExportFormat);
}
