import type { Size } from '../../core/viewport';

/** Готовый размер холста с человеческим названием. */
export interface CanvasPreset extends Size {
    readonly id: string;
    readonly title: string;
}

/**
 * Пресеты размера холста первой вехи: квадрат, книжная и альбомная
 * ориентации под самые частые генерации и истории.
 */
export const DEFAULT_CANVAS_PRESETS: readonly CanvasPreset[] = [
    { id: 'square', title: 'Квадрат 1:1', width: 1024, height: 1024 },
    { id: 'portrait', title: 'Книжная 3:4', width: 1024, height: 1365 },
    { id: 'landscape', title: 'Альбомная 4:3', width: 1365, height: 1024 },
    { id: 'wide', title: 'Широкая 16:9', width: 1920, height: 1080 },
    { id: 'story', title: 'История 9:16', width: 1080, height: 1920 },
];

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
