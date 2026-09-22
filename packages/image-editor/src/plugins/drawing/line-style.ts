/** Рисунок линии: сплошная либо своё чередование штрихов и промежутков. */
export type LineStyle = 'solid' | 'dots' | 'short-dash' | 'long-dash' | 'dash-dot';

/** Стили в порядке показа образцами. */
export const LINE_STYLES: readonly LineStyle[] = [
    'solid',
    'dots',
    'short-dash',
    'long-dash',
    'dash-dot',
];

/** Подписи стилей для экранного диктора и подсказок. */
export const LINE_STYLE_LABELS: Readonly<Record<LineStyle, string>> = {
    solid: 'Сплошная',
    dots: 'Точки',
    'short-dash': 'Короткий пунктир',
    'long-dash': 'Длинный пунктир',
    'dash-dot': 'Штрихпунктир',
};

/**
 * Чередование штрихов и промежутков в долях толщины: рисунок линии держится
 * одинаковым и у тонкой, и у толстой обводки.
 */
const DASH_PATTERNS: Readonly<Record<LineStyle, readonly number[]>> = {
    solid: [],
    dots: [0.1, 1.5],
    'short-dash': [1.5, 1.5],
    'long-dash': [4, 2],
    'dash-dot': [4, 1.5, 0.1, 1.5],
};

/** Чередование штрихов и промежутков в пикселях для этой толщины. */
export function dashPattern(style: LineStyle, width: number): number[] {
    return DASH_PATTERNS[style].map((part) => Math.max(part * width, 0.01));
}

export function isLineStyle(value: unknown): value is LineStyle {
    return typeof value === 'string' && LINE_STYLES.includes(value as LineStyle);
}

/** Стиль из сохранённых данных; неизвестный заменяется сплошной линией. */
export function parseLineStyle(value: unknown): LineStyle {
    return isLineStyle(value) ? value : 'solid';
}
