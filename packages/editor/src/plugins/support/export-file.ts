/**
 * Настройки снимка холста и имя файла, под которым он уходит на устройство.
 * Пределы задаёт плагин экспорта, а не ядро.
 */

export type ExportFormat = 'png' | 'jpeg';

export type ExportSettings = {
    readonly format: ExportFormat;
    readonly scale: number;
    readonly quality: number;
};

export type ExportLimits = {
    /** Форматы, которые предлагает плагин. Первый становится форматом по умолчанию. */
    readonly formats?: readonly ExportFormat[];
    /** Во сколько раз снимок может быть крупнее холста. */
    readonly maxScale?: number;
    /** Основа имени файла: к ней добавляются дата и расширение. */
    readonly baseName?: string;
};

export const defaultExportFormats: readonly ExportFormat[] = ['png', 'jpeg'];
export const defaultMaxExportScale = 4;
export const defaultExportBaseName = 'редактор';

const minimumScale = 0.1;

/** Прижимает масштаб снимка к пределам плагина. */
export function clampExportScale(scale: number, limits: ExportLimits = {}): number {
    const max = limits.maxScale ?? defaultMaxExportScale;

    if (!Number.isFinite(scale) || scale <= 0) {
        return 1;
    }

    return Math.min(Math.max(scale, minimumScale), max);
}

/**
 * Приводит запрошенные настройки к допустимым: незнакомый формат заменяется
 * первым разрешённым, масштаб прижимается к пределу, качество — к диапазону от 0 до 1.
 * У PNG качество не применяется, поэтому остаётся единицей.
 */
export function normalizeExportSettings(
    requested: Partial<ExportSettings>,
    limits: ExportLimits = {},
): ExportSettings {
    const formats = limits.formats ?? defaultExportFormats;
    const fallback = formats[0] ?? 'png';
    const format =
        requested.format !== undefined && formats.includes(requested.format)
            ? requested.format
            : fallback;

    return {
        format,
        scale: clampExportScale(requested.scale ?? 1, limits),
        quality: format === 'png' ? 1 : clampQuality(requested.quality ?? 0.92),
    };
}

function clampQuality(quality: number): number {
    if (!Number.isFinite(quality)) {
        return 0.92;
    }

    return Math.min(Math.max(quality, 0.1), 1);
}

/**
 * Имя файла снимка: основа, дата с точностью до минуты и расширение формата.
 * По нему видно, из чего и когда получен файл.
 */
export function exportFileName(
    format: ExportFormat,
    moment: Date = new Date(),
    limits: ExportLimits = {},
): string {
    const base = limits.baseName ?? defaultExportBaseName;
    const stamp = [
        moment.getFullYear(),
        pad(moment.getMonth() + 1),
        pad(moment.getDate()),
        pad(moment.getHours()),
        pad(moment.getMinutes()),
    ];

    return `${base}-${stamp[0]}-${stamp[1]}-${stamp[2]}-${stamp[3]}${stamp[4]}.${format === 'jpeg' ? 'jpg' : 'png'}`;
}

function pad(value: number): string {
    return String(value).padStart(2, '0');
}
