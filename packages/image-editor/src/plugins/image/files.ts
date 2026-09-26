/** Что можно положить на холст файлом. */
export interface ImageFileRules {
    /** Разрешённые типы файла. */
    readonly acceptedTypes: readonly string[];
    /** Наибольший размер файла в байтах. */
    readonly maxBytes: number;
}

/** Файл в том виде, в каком его проверяют правила: без содержимого. */
export interface InspectedFile {
    readonly name: string;
    readonly type: string;
    readonly size: number;
}

/** Итог проверки файла: принят или отклонён с объяснением. */
export type FileCheck =
    | { readonly isAccepted: true }
    | { readonly isAccepted: false; readonly reason: string };

/** Типы изображений, которые редактор принимает по умолчанию. */
export const DEFAULT_ACCEPTED_TYPES: readonly string[] = ['image/jpeg', 'image/png', 'image/webp'];

/**
 * Предельный размер файла по умолчанию — 100 МБ. Это собственное правило
 * галереи: на холст кладут съёмочные кадры, которые в генерацию не уходят.
 */
export const DEFAULT_MAX_BYTES = 100 * 1024 * 1024;

/**
 * Принять или отклонить файл. Отказ объясняется словами: пользователю нужно
 * понимать, что именно не подошло — тип или размер.
 */
export function checkImageFile(file: InspectedFile, rules: ImageFileRules): FileCheck {
    if (!rules.acceptedTypes.includes(file.type)) {
        return {
            isAccepted: false,
            reason: `Файл «${file.name}» не подходит: редактор принимает ${describeTypes(rules.acceptedTypes)}.`,
        };
    }

    if (file.size > rules.maxBytes) {
        return {
            isAccepted: false,
            reason: `Файл «${file.name}» больше ${formatMegabytes(rules.maxBytes)}: выберите файл поменьше.`,
        };
    }

    return { isAccepted: true };
}

/** Перечень допустимых типов словами: «JPEG, PNG и WebP». */
function describeTypes(types: readonly string[]): string {
    const names = types.map((type) => type.replace('image/', '').toUpperCase());

    if (names.length <= 1) {
        return names[0] ?? 'изображения';
    }

    return `${names.slice(0, -1).join(', ')} и ${names[names.length - 1]}`;
}

/** Предел размера словами: «20 МБ». */
function formatMegabytes(bytes: number): string {
    return `${Math.round(bytes / (1024 * 1024))} МБ`;
}
