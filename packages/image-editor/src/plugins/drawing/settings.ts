import type { LineStyle } from './line-style';
import type { ShapeKind } from './shape-data';
import { hasFill } from './shape-data';
import { BRUSH_TOOL_ID, ERASER_TOOL_ID, SHAPE_TOOL_ID } from './tool-ids';

/**
 * Оформление, которым рисует выбранный инструмент. Панель вкладки и тулбар
 * выделенного объекта меняют одни и те же свойства, а выбранные значения живут
 * до конца работы в редакторе.
 */
export interface DrawingSettings {
    /** Цвет обводки у кисти и у всех фигур. */
    strokeColor: string;
    /** Толщина обводки и диаметр ластика, 1–200 px. */
    strokeWidth: number;
    /**
     * Прозрачность нарисованного, 0–100: ноль — непрозрачно. На объекте сцены
     * она хранится его собственной непрозрачностью, второго такого свойства
     * внутри данных не заводится.
     */
    transparency: number;
    /** Мягкость края кисти, 0–100. */
    softness: number;
    /** Сглаживание руки, 0–100. */
    smoothing: number;
    lineStyle: LineStyle;
    /** Вид фигуры, выбранный в сетке видов. */
    shapeKind: ShapeKind;
    /** Цвет заливки фигуры; `null` — без заливки. */
    fillColor: string | null;
    /** Число сторон многоугольника, 3–12. */
    sides: number;
    /** Число лучей звезды, 3–12. */
    rays: number;
    /** Скругление углов в долях половины меньшей стороны, 0–100. */
    cornerRadius: number;
    /** Строки сетки, 1–20. */
    rows: number;
    /** Столбцы сетки, 1–20. */
    columns: number;
}

/** Значения панели при открытии редактора. */
export const DEFAULT_DRAWING_SETTINGS: Readonly<DrawingSettings> = {
    strokeColor: '#000000',
    strokeWidth: 8,
    transparency: 0,
    softness: 0,
    smoothing: 40,
    lineStyle: 'solid',
    shapeKind: 'rectangle',
    fillColor: null,
    sides: 5,
    rays: 5,
    cornerRadius: 0,
    rows: 3,
    columns: 3,
};

/** Настройка оформления, которую панель показывает отдельным контролом. */
export type DrawingSettingKey = keyof DrawingSettings;

/** Настройки кисти: у неё действует всё оформление линии разом. */
const BRUSH_SETTINGS: readonly DrawingSettingKey[] = [
    'strokeColor',
    'strokeWidth',
    'transparency',
    'softness',
    'smoothing',
    'lineStyle',
];

/** Оформление обводки, общее для всех видов фигур. */
const SHAPE_SETTINGS: readonly DrawingSettingKey[] = [
    'strokeColor',
    'strokeWidth',
    'transparency',
    'lineStyle',
];

/**
 * Настройки, действующие для выбранного инструмента и вида фигуры: панель
 * показывает только их. Ластику важна одна толщина — она же диаметр его
 * круга, — а пипетка оформления не имеет вовсе.
 */
export function visibleSettingKeys(
    toolId: string | null,
    shapeKind: ShapeKind | null = null,
): readonly DrawingSettingKey[] {
    if (toolId === BRUSH_TOOL_ID) {
        return BRUSH_SETTINGS;
    }

    if (toolId === ERASER_TOOL_ID) {
        return ['strokeWidth'];
    }

    if (toolId === SHAPE_TOOL_ID && shapeKind !== null) {
        return [...SHAPE_SETTINGS, ...shapeKindSettings(shapeKind)];
    }

    return [];
}

/** Настройки, которые есть только у своего вида фигуры. */
function shapeKindSettings(kind: ShapeKind): readonly DrawingSettingKey[] {
    const own: DrawingSettingKey[] = hasFill(kind) ? ['fillColor'] : [];

    if (kind === 'polygon') {
        own.push('sides');
    }

    if (kind === 'star') {
        own.push('rays');
    }

    if (kind === 'rectangle' || kind === 'callout') {
        own.push('cornerRadius');
    }

    if (kind === 'grid') {
        own.push('rows', 'columns');
    }

    return own;
}
