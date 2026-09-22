import type { Size } from './viewport';

/** Расстояние в пикселях сцены, на котором объект прилипает к линии. */
export const SNAP_THRESHOLD = 6;

/** Прямоугольник объекта на сцене. */
export interface Bounds {
    x: number;
    y: number;
    width: number;
    height: number;
}

/** Направляющая, показанная в момент совпадения. */
export interface Guide {
    orientation: 'vertical' | 'horizontal';
    /** Координата линии на сцене. */
    position: number;
}

/** Итог прилипания: куда встал объект и какие линии совпали. */
export interface SnapResult {
    x: number;
    y: number;
    guides: Guide[];
}

/**
 * Прилипание рамки к краям и центру холста и к рамкам других объектов.
 * Совпадение показывается направляющей: без неё прилипание выглядит как
 * непослушный объект.
 *
 * Прилипают три линии самой рамки — её края и центр, — а порог задан
 * в координатах сцены, поэтому на приближённом холсте прилипание
 * не становится грубее.
 */
export function snapBounds(
    bounds: Bounds,
    canvas: Size,
    others: readonly Bounds[],
    threshold: number = SNAP_THRESHOLD,
): SnapResult {
    const vertical = snapAxis(
        [bounds.x, bounds.x + bounds.width / 2, bounds.x + bounds.width],
        linesOf(
            canvas.width,
            others.map((other) => [other.x, other.x + other.width / 2, other.x + other.width]),
        ),
        threshold,
    );

    const horizontal = snapAxis(
        [bounds.y, bounds.y + bounds.height / 2, bounds.y + bounds.height],
        linesOf(
            canvas.height,
            others.map((other) => [other.y, other.y + other.height / 2, other.y + other.height]),
        ),
        threshold,
    );

    const guides: Guide[] = [];

    if (vertical !== null) {
        guides.push({ orientation: 'vertical', position: vertical.line });
    }

    if (horizontal !== null) {
        guides.push({ orientation: 'horizontal', position: horizontal.line });
    }

    return {
        x: bounds.x + (vertical?.shift ?? 0),
        y: bounds.y + (horizontal?.shift ?? 0),
        guides,
    };
}

/** Совпадение по одной оси: на сколько сдвинуть и какая линия совпала. */
interface AxisSnap {
    shift: number;
    line: number;
}

/**
 * Ближайшее совпадение одной из линий рамки с одной из линий притяжения.
 * Из нескольких совпадений выбирается самое точное.
 */
function snapAxis(
    edges: readonly number[],
    lines: readonly number[],
    threshold: number,
): AxisSnap | null {
    let best: AxisSnap | null = null;

    for (const edge of edges) {
        for (const line of lines) {
            const shift = line - edge;

            if (
                Math.abs(shift) <= threshold &&
                (best === null || Math.abs(shift) < Math.abs(best.shift))
            ) {
                best = { shift, line };
            }
        }
    }

    return best;
}

/** Линии притяжения по оси: края и центр холста плюс края и центры соседей. */
function linesOf(canvasSide: number, otherLines: readonly (readonly number[])[]): number[] {
    return [0, canvasSide / 2, canvasSide, ...otherLines.flat()];
}
