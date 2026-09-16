/**
 * Проверка файла, который пользователь кладёт на холст. Пределы объявляются
 * настройкой плагина, а отказ приходит текстом с его мерой — размером или списком типов.
 */

/** Типы, которые редактор принимает по умолчанию. Совпадают с разделом изображений. */
export const defaultImageTypes: readonly string[] = ['image/jpeg', 'image/png', 'image/webp'];

/** Предельный размер файла по умолчанию — 20 МБ, как в разделе изображений. */
export const defaultImageMaxBytes = 20 * 1024 * 1024;

export type ImageFileLimits = {
    readonly types?: readonly string[];
    readonly maxBytes?: number;
};

/** То, что проверка знает о файле: остальное ей не нужно. */
export type CheckedFile = {
    readonly name: string;
    readonly type: string;
    readonly size: number;
};

/**
 * Возвращает причину отказа или `null`, если файл подходит.
 * Причина всегда называет свою меру: какие типы приняты и какой размер предельный.
 */
export function rejectImageFile(file: CheckedFile, limits: ImageFileLimits = {}): string | null {
    const types = limits.types ?? defaultImageTypes;
    const maxBytes = limits.maxBytes ?? defaultImageMaxBytes;

    if (!types.includes(file.type)) {
        return `Файл «${file.name}» не подходит: редактор принимает ${describeTypes(types)}.`;
    }

    if (file.size > maxBytes) {
        return `Файл «${file.name}» больше ${formatBytes(maxBytes)}: столько редактор не принимает.`;
    }

    return null;
}

/** Переводит тип файла в название формата для сообщения пользователю. */
function describeTypes(types: readonly string[]): string {
    const names = types.map((type) => type.replace('image/', '').toUpperCase());

    if (names.length <= 1) {
        return names[0] ?? 'изображения';
    }

    return `${names.slice(0, -1).join(', ')} и ${names[names.length - 1]}`;
}

/** Показывает размер так, как его читает человек: в килобайтах, мегабайтах. */
export function formatBytes(bytes: number): string {
    const units = ['Б', 'КБ', 'МБ', 'ГБ'];
    let value = Math.max(bytes, 0);
    let unit = 0;

    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit += 1;
    }

    const rounded = value >= 10 || Number.isInteger(value) ? Math.round(value) : Math.round(value * 10) / 10;

    return `${rounded} ${units[unit]}`;
}
