import type { Size } from '../../core/viewport';

/** Готовый размер холста с человеческим названием. */
export interface CanvasPreset extends Size {
    readonly id: string;
    readonly title: string;
    readonly group?: string;
}

/** Готовые форматы, сгруппированные по площадке и назначению. */
export const DEFAULT_CANVAS_PRESETS: readonly CanvasPreset[] = [
    {
        id: 'passport-photo',
        group: 'Документы',
        title: 'Фото на паспорт · 35 × 45 мм (300 dpi)',
        width: 413,
        height: 531,
    },
    { id: 'instagram-post', group: 'Instagram', title: 'Публикация', width: 1080, height: 1080 },
    {
        id: 'instagram-story',
        group: 'Instagram',
        title: 'История / Reels',
        width: 1080,
        height: 1920,
    },
    { id: 'instagram-ad', group: 'Instagram', title: 'Реклама', width: 1080, height: 1080 },
    {
        id: 'facebook-post',
        group: 'Facebook',
        title: 'Горизонтальный пост',
        width: 1200,
        height: 630,
    },
    {
        id: 'facebook-square',
        group: 'Facebook',
        title: 'Квадратный пост',
        width: 1080,
        height: 1080,
    },
    { id: 'facebook-cover', group: 'Facebook', title: 'Обложка', width: 851, height: 315 },
    { id: 'youtube-thumbnail', group: 'YouTube', title: 'Обложка видео', width: 1280, height: 720 },
    { id: 'youtube-channel', group: 'YouTube', title: 'Баннер канала', width: 2560, height: 1440 },
    { id: 'youtube-shorts', group: 'YouTube', title: 'Shorts', width: 1080, height: 1920 },
    { id: 'linkedin-post', group: 'LinkedIn', title: 'Публикация', width: 1200, height: 627 },
    { id: 'linkedin-banner', group: 'LinkedIn', title: 'Баннер профиля', width: 1584, height: 396 },
    {
        id: 'linkedin-square',
        group: 'LinkedIn',
        title: 'Квадратный пост',
        width: 1080,
        height: 1080,
    },
    { id: 'x-post', group: 'X / Twitter', title: 'Публикация', width: 1600, height: 900 },
    { id: 'x-header', group: 'X / Twitter', title: 'Обложка профиля', width: 1500, height: 500 },
    { id: 'x-square', group: 'X / Twitter', title: 'Квадратный пост', width: 1080, height: 1080 },
    { id: 'video-fullhd', group: 'Видео', title: 'Full HD', width: 1920, height: 1080 },
    { id: 'video-4k', group: 'Видео', title: '4K UHD', width: 3840, height: 2160 },
    {
        id: 'video-vertical',
        group: 'Видео',
        title: 'Вертикальное видео',
        width: 1080,
        height: 1920,
    },
    { id: 'video-square', group: 'Видео', title: 'Квадратное видео', width: 1080, height: 1080 },
    { id: 'square', group: 'Стандартные', title: 'Квадрат 1:1', width: 1024, height: 1024 },
    { id: 'portrait', group: 'Стандартные', title: 'Книжная 3:4', width: 1024, height: 1365 },
    { id: 'landscape', group: 'Стандартные', title: 'Альбомная 4:3', width: 1365, height: 1024 },
    { id: 'wide', group: 'Стандартные', title: 'Широкая 16:9', width: 1920, height: 1080 },
    { id: 'story', group: 'Стандартные', title: 'История 9:16', width: 1080, height: 1920 },
];

export function groupCanvasPresets(
    presets: readonly CanvasPreset[],
): { title: string; presets: CanvasPreset[] }[] {
    const groups = new Map<string, CanvasPreset[]>();
    for (const preset of presets) {
        const title = preset.group?.trim() || 'Другие размеры';
        const items = groups.get(title) ?? [];
        items.push(preset);
        groups.set(title, items);
    }
    return Array.from(groups, ([title, items]) => ({ title, presets: items }));
}

/** Наименьшая и наибольшая сторона холста. */
export const MIN_CANVAS_SIDE = 16;
export const MAX_CANVAS_SIDE = 8192;

/**
 * Привести введённую сторону к допустимой: нечисловое значение и значение
 * за пределами холста не должны превращать сцену в невидимую или неподъёмную.
 */
export function normalizeCanvasSide(value: unknown, fallback: number): number {
    const parsed = typeof value === 'number' ? value : Number.parseInt(String(value), 10);

    if (!Number.isFinite(parsed)) {
        return fallback;
    }

    return Math.min(Math.max(Math.round(parsed), MIN_CANVAS_SIDE), MAX_CANVAS_SIDE);
}
