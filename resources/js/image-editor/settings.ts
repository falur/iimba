/** Изображение, с которого начинается документ. */
export interface MountSourceImage {
    readonly url: string;
    readonly width: number | null;
    readonly height: number | null;
}

/** Настройки монтирования, которые страница отдала контейнеру. */
export interface MountSettings {
    readonly plugins: readonly string[];
    readonly sourceImage: MountSourceImage | null;
    /**
     * Имя проекта, который нужно завести из смонтированного документа;
     * `null` — работу выбирают сами проекты.
     */
    readonly newProjectName: string | null;
}

/** Настройки, с которыми редактор открывается без данных страницы. */
export const EMPTY_MOUNT_SETTINGS: MountSettings = {
    plugins: [],
    sourceImage: null,
    newProjectName: null,
};

/**
 * Прочитать настройки монтирования с контейнера. Они приходят data-атрибутом,
 * а не глобальной переменной: страница может нести два редактора, и каждый
 * берёт своё. Испорченное значение не должно рушить страницу — редактор
 * откроется пустым.
 */
export function readMountSettings(container: HTMLElement): MountSettings {
    const raw = container.dataset.settings;

    if (raw === undefined || raw === '') {
        return EMPTY_MOUNT_SETTINGS;
    }

    try {
        const parsed: unknown = JSON.parse(raw);

        if (typeof parsed !== 'object' || parsed === null) {
            return EMPTY_MOUNT_SETTINGS;
        }

        const value = parsed as {
            plugins?: unknown;
            sourceImage?: unknown;
            newProjectName?: unknown;
        };

        return {
            plugins: Array.isArray(value.plugins) ? value.plugins.filter(isNonEmptyString) : [],
            sourceImage: readSourceImage(value.sourceImage),
            newProjectName: isNonEmptyString(value.newProjectName) ? value.newProjectName : null,
        };
    } catch {
        return EMPTY_MOUNT_SETTINGS;
    }
}

function readSourceImage(raw: unknown): MountSourceImage | null {
    if (typeof raw !== 'object' || raw === null) {
        return null;
    }

    const value = raw as { url?: unknown; width?: unknown; height?: unknown };

    if (!isNonEmptyString(value.url)) {
        return null;
    }

    return {
        url: value.url,
        width: typeof value.width === 'number' && value.width > 0 ? value.width : null,
        height: typeof value.height === 'number' && value.height > 0 ? value.height : null,
    };
}

function isNonEmptyString(value: unknown): value is string {
    return typeof value === 'string' && value !== '';
}
