import type { LineStyle } from './line-style';
import { parseLineStyle } from './line-style';
import { boundedNumber, parseColor } from './values';

/** Имя типа объекта сцены, которым ложится штрих кисти. */
export const STROKE_OBJECT_TYPE = 'stroke';

/** Имя нового штриха в списке слоёв. */
export const STROKE_LAYER_NAME = 'Штрих';

/** Наименьшая и наибольшая толщина: тоньше линия не видна, толще не различается. */
export const MIN_STROKE_WIDTH = 1;
export const MAX_STROKE_WIDTH = 200;

/**
 * Штрих кисти. Прозрачность, положение, размер и поворот лежат в общих
 * свойствах объекта сцены и здесь не дублируются.
 */
export interface StrokeObjectData {
    /** Точки ломаной в локальных координатах объекта: пары `x`, `y` подряд. */
    points: number[];
    color: string;
    width: number;
    /** Размытие края в долях половины толщины, 0–100; ноль — чёткий край. */
    softness: number;
    lineStyle: LineStyle;
}

/** Штрих с оформлением по умолчанию: чёрная сплошная линия в восемь пикселей. */
export const DEFAULT_STROKE_DATA: Readonly<StrokeObjectData> = {
    points: [],
    color: '#000000',
    width: 8,
    softness: 0,
    lineStyle: 'solid',
};

/**
 * Разобрать сохранённый штрих. Штрих без пригодных точек рисовать нечем,
 * поэтому такой объект отбрасывается целиком; испорченное оформление
 * заменяется значениями по умолчанию.
 */
export function parseStrokeData(data: unknown): StrokeObjectData | null {
    if (typeof data !== 'object' || data === null) {
        return null;
    }

    const value = data as Partial<StrokeObjectData>;
    const points = value.points;

    if (!Array.isArray(points) || points.length < 2 || points.length % 2 !== 0) {
        return null;
    }

    if (!points.every((point) => typeof point === 'number' && Number.isFinite(point))) {
        return null;
    }

    return {
        points: [...points],
        color: parseColor(value.color, DEFAULT_STROKE_DATA.color),
        width: boundedNumber(
            value.width,
            DEFAULT_STROKE_DATA.width,
            MIN_STROKE_WIDTH,
            MAX_STROKE_WIDTH,
        ),
        softness: boundedNumber(value.softness, DEFAULT_STROKE_DATA.softness, 0, 100),
        lineStyle: parseLineStyle(value.lineStyle),
    };
}

/** Привести штрих к виду, пригодному для JSON. */
export function serializeStrokeData(data: StrokeObjectData): unknown {
    return { ...data, points: [...data.points] };
}

/**
 * Непрозрачность объекта сцены по шкале прозрачности панели: ноль на шкале —
 * непрозрачный штрих, сотня — невидимый.
 */
export function opacityFromTransparency(transparency: number): number {
    return 1 - boundedNumber(transparency, 0, 0, 100) / 100;
}

/** Обратный перевод: шкала панели по непрозрачности объекта сцены. */
export function transparencyFromOpacity(opacity: number): number {
    return Math.round((1 - boundedNumber(opacity, 1, 0, 1)) * 100);
}
