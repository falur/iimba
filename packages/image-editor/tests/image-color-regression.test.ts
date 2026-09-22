import { expect, test } from 'vitest';
import {
    applyImageColors,
    DEFAULT_IMAGE_APPEARANCE,
    IMAGE_FILTERS,
} from '../src/plugins/image/appearance';

test('цвет фильтров и совместных коррекций остаётся прежним после оптимизации', () => {
    const result: Record<string, string[]> = {};
    for (const filter of ['none', ...IMAGE_FILTERS.map((item) => item.id)]) {
        result[filter] = [0, 45, 100].map((intensity) => {
            const pixels = new Uint8ClampedArray([
                0, 0, 0, 0, 255, 255, 255, 255, 82, 146, 204, 64, 210, 105, 37, 128,
            ]);
            applyImageColors(pixels, {
                ...DEFAULT_IMAGE_APPEARANCE,
                filter,
                intensity,
                brightness: 27,
                contrast: 24,
                temperature: -34,
                vibrance: 40,
                saturation: -21,
                shadows: 12,
                whites: -31,
                blacks: 7,
            });
            return Array.from(pixels, (value) => value.toString(16).padStart(2, '0')).join('');
        });
    }
    expect(result).toMatchSnapshot();
});
