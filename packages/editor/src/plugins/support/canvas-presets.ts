import type { Size } from '../../core/viewport.ts';

/** Готовый размер холста, который предлагает плагин. */
export type CanvasPreset = {
    readonly id: string;
    readonly title: string;
    readonly width: number;
    readonly height: number;
};

export const defaultCanvasPresets: readonly CanvasPreset[] = [
    { id: 'square', title: 'Квадрат 1024×1024', width: 1024, height: 1024 },
    { id: 'post', title: 'Пост 1080×1350', width: 1080, height: 1350 },
    { id: 'story', title: 'История 1080×1920', width: 1080, height: 1920 },
    { id: 'wide', title: 'Обложка 1920×1080', width: 1920, height: 1080 },
    { id: 'avatar', title: 'Аватар 512×512', width: 512, height: 512 },
];

/** Пределы сторон холста: меньше не имеет смысла, больше не выдерживает браузер. */
export const canvasSideLimits = { min: 16, max: 8192 };

/**
 * Приводит введённые стороны к допустимым: нечисловое и слишком малое значение
 * прижимается к нижнему пределу, слишком большое — к верхнему.
 */
export function normalizeCanvasSize(width: number, height: number): Size {
    return { width: normalizeSide(width), height: normalizeSide(height) };
}

function normalizeSide(value: number): number {
    if (!Number.isFinite(value)) {
        return canvasSideLimits.min;
    }

    return Math.min(Math.max(Math.round(value), canvasSideLimits.min), canvasSideLimits.max);
}
