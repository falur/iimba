import { clamp } from './values';

/** Крупнее браузеры курсор не принимают и молча возвращают обычный. */
const MAX_CURSOR_SIZE = 120;

/**
 * Курсор-кружок по толщине инструмента: до нажатия видно, какой след оставит
 * кисть и что заденет ластик. Кружок обведён дважды — чёрным и белым, — иначе
 * он терялся бы на изображении своего цвета.
 */
export function circleCursor(diameter: number): string {
    const size = Math.ceil(clamp(diameter, 4, MAX_CURSOR_SIZE)) + 2;
    const center = size / 2;
    const radius = (size - 2) / 2;
    const svg =
        `<svg xmlns="http://www.w3.org/2000/svg" width="${size}" height="${size}">` +
        `<circle cx="${center}" cy="${center}" r="${radius}" fill="none" stroke="black" stroke-width="1"/>` +
        `<circle cx="${center}" cy="${center}" r="${Math.max(radius - 1, 0.5)}" fill="none" stroke="white" stroke-width="1"/>` +
        `</svg>`;

    return `url("data:image/svg+xml;utf8,${encodeURIComponent(svg)}") ${center} ${center}, crosshair`;
}
