export interface ImageAppearance {
    filter: string;
    intensity: number;
    brightness: number;
    contrast: number;
    temperature: number;
    saturation: number;
    vibrance: number;
    shadows: number;
    whites: number;
    blacks: number;
    blur: number;
    borderWidth: number;
    borderColor: string;
    radius: number;
    shadowEnabled: boolean;
    shadowColor: string;
    shadowBlur: number;
    shadowX: number;
    shadowY: number;
    shadowOpacity: number;
    mask: string;
}
export interface ImageFilter {
    id: string;
    title: string;
    group: string;
    brightness?: number;
    contrast?: number;
    temperature?: number;
    saturation?: number;
    fade?: number;
    mono?: boolean;
    sepia?: boolean;
    duo?: readonly [string, string];
}
export const IMAGE_FILTERS: readonly ImageFilter[] = [
    { id: 'clear', title: 'Чистый', group: 'Естественные', contrast: 8, saturation: 8 },
    { id: 'day', title: 'Дневной', group: 'Естественные', brightness: 8, temperature: 5 },
    {
        id: 'fresh',
        title: 'Свежесть',
        group: 'Естественные',
        brightness: 4,
        saturation: 18,
        contrast: 4,
    },
    { id: 'sun', title: 'Солнце', group: 'Тёплые', temperature: 30, brightness: 5, saturation: 12 },
    { id: 'honey', title: 'Мёд', group: 'Тёплые', temperature: 42, contrast: 12 },
    { id: 'latte', title: 'Латте', group: 'Тёплые', temperature: 18, saturation: -25, fade: 10 },
    { id: 'arctic', title: 'Арктика', group: 'Холодные', temperature: -35, brightness: 8 },
    {
        id: 'nord',
        title: 'Север',
        group: 'Холодные',
        temperature: -22,
        saturation: -20,
        contrast: 16,
    },
    {
        id: 'moon',
        title: 'Лунный',
        group: 'Холодные',
        temperature: -40,
        brightness: -10,
        contrast: 8,
    },
    { id: 'vivid', title: 'Сочный', group: 'Яркие', saturation: 45, contrast: 18 },
    { id: 'cinema', title: 'Кино', group: 'Яркие', contrast: 30, saturation: -10, temperature: -8 },
    { id: 'pop', title: 'Поп-арт', group: 'Яркие', saturation: 65, contrast: 35 },
    { id: 'haze', title: 'Дымка', group: 'Мягкие', contrast: -18, brightness: 7, fade: 14 },
    { id: 'pastel', title: 'Пастель', group: 'Мягкие', saturation: -25, brightness: 12, fade: 12 },
    { id: 'dream', title: 'Сон', group: 'Мягкие', temperature: 8, contrast: -12, fade: 20 },
    { id: 'sepia', title: 'Сепия', group: 'Винтажные', sepia: true },
    { id: 'retro', title: 'Ретро', group: 'Винтажные', temperature: 22, saturation: -35, fade: 20 },
    { id: 'film', title: 'Плёнка', group: 'Винтажные', contrast: 20, temperature: 12, fade: 12 },
    { id: 'mono', title: 'Классика', group: 'Монохромные', mono: true },
    { id: 'noir', title: 'Нуар', group: 'Монохромные', mono: true, contrast: 45, brightness: -8 },
    {
        id: 'silver',
        title: 'Серебро',
        group: 'Монохромные',
        mono: true,
        brightness: 12,
        contrast: -12,
    },
    { id: 'berry', title: 'Ягодный', group: 'Двухцветные', duo: ['#271044', '#ff92ae'] },
    { id: 'ocean', title: 'Океан', group: 'Двухцветные', duo: ['#082f49', '#67e8f9'] },
    { id: 'amber', title: 'Янтарь', group: 'Двухцветные', duo: ['#422006', '#fde68a'] },
];
export const IMAGE_MASKS = [
    { id: 'none', title: 'Без маски' },
    { id: 'ellipse', title: 'Круг / овал' },
    { id: 'rounded', title: 'Скруглённая' },
    { id: 'arch', title: 'Арка' },
    { id: 'triangle', title: 'Треугольник' },
    { id: 'diamond', title: 'Ромб' },
    { id: 'pentagon', title: 'Пятиугольник' },
    { id: 'hexagon', title: 'Шестиугольник' },
    { id: 'star', title: 'Звезда' },
    { id: 'heart', title: 'Сердце' },
    { id: 'blob', title: 'Капля' },
    { id: 'wave', title: 'Волна' },
] as const;
export const DEFAULT_IMAGE_APPEARANCE: Readonly<ImageAppearance> = {
    filter: 'none',
    intensity: 100,
    brightness: 0,
    contrast: 0,
    temperature: 0,
    saturation: 0,
    vibrance: 0,
    shadows: 0,
    whites: 0,
    blacks: 0,
    blur: 0,
    borderWidth: 0,
    borderColor: '#ffffff',
    radius: 0,
    shadowEnabled: false,
    shadowColor: '#000000',
    shadowBlur: 15,
    shadowX: 0,
    shadowY: 8,
    shadowOpacity: 0.4,
    mask: 'none',
};
function number(value: unknown, fallback: number, min: number, max: number): number {
    return typeof value === 'number' && Number.isFinite(value)
        ? Math.max(min, Math.min(max, value))
        : fallback;
}
export function parseImageAppearance(value: unknown): ImageAppearance {
    const raw =
        typeof value === 'object' && value !== null ? (value as Partial<ImageAppearance>) : {};
    const result = { ...DEFAULT_IMAGE_APPEARANCE };
    for (const key of [
        'brightness',
        'contrast',
        'temperature',
        'saturation',
        'vibrance',
        'shadows',
        'whites',
        'blacks',
    ] as const)
        result[key] = number(raw[key], 0, -100, 100);
    for (const key of ['intensity', 'blur', 'borderWidth', 'radius', 'shadowBlur'] as const)
        result[key] = number(raw[key], result[key], 0, key === 'blur' ? 40 : 100);
    for (const key of ['shadowX', 'shadowY'] as const)
        result[key] = number(raw[key], result[key], -200, 200);
    result.shadowOpacity = number(raw.shadowOpacity, result.shadowOpacity, 0, 1);
    result.shadowEnabled = raw.shadowEnabled === true;
    for (const key of ['borderColor', 'shadowColor'] as const)
        if (typeof raw[key] === 'string' && /^#[0-9a-f]{6}$/i.test(raw[key]))
            result[key] = raw[key];
    result.filter = IMAGE_FILTERS.some((filter) => filter.id === raw.filter) ? raw.filter! : 'none';
    result.mask = IMAGE_MASKS.some((mask) => mask.id === raw.mask) ? raw.mask! : 'none';
    return result;
}
function hex(value: string): number[] {
    return [1, 3, 5].map((start) => Number.parseInt(value.slice(start, start + 2), 16));
}
/** Цветовые операции сохраняют альфа-канал; цикл не выделяет память на каждый пиксель. */
export function applyImageColors(pixels: Uint8ClampedArray, appearance: ImageAppearance): void {
    const filter =
        appearance.intensity === 0
            ? undefined
            : IMAGE_FILTERS.find((item) => item.id === appearance.filter);
    const strength = appearance.intensity / 100;
    const dark = filter?.duo ? hex(filter.duo[0]) : null;
    const light = filter?.duo ? hex(filter.duo[1]) : null;
    const filterContrast =
        (100 + (filter?.contrast ?? 0)) / Math.max(1, 100 - (filter?.contrast ?? 0));
    const filterSaturation = 1 + (filter?.saturation ?? 0) / 100;
    const filterBrightness = (filter?.brightness ?? 0) * 1.5;
    const filterTemperature = (filter?.temperature ?? 0) * 0.7;
    const fade = 1 - (filter?.fade ?? 0) / 100;
    const fadeLift = (filter?.fade ?? 0) * 1.6;
    const contrast = (100 + appearance.contrast) / Math.max(1, 100 - appearance.contrast);
    const brightness = appearance.brightness * 1.5;
    const temperature = appearance.temperature * 0.7;
    const hasAdjustments =
        appearance.brightness !== 0 ||
        appearance.contrast !== 0 ||
        appearance.temperature !== 0 ||
        appearance.saturation !== 0 ||
        appearance.vibrance !== 0 ||
        appearance.shadows !== 0 ||
        appearance.whites !== 0 ||
        appearance.blacks !== 0;
    if (!filter && !hasAdjustments) return;
    for (let i = 0; i < pixels.length; i += 4) {
        const originalR = pixels[i]!,
            originalG = pixels[i + 1]!,
            originalB = pixels[i + 2]!;
        let r = originalR,
            g = originalG,
            b = originalB;
        if (filter) {
            if (filter.mono) r = g = b = r * 0.2126 + g * 0.7152 + b * 0.0722;
            if (filter.sepia) {
                r = originalR * 0.393 + originalG * 0.769 + originalB * 0.189;
                g = originalR * 0.349 + originalG * 0.686 + originalB * 0.168;
                b = originalR * 0.272 + originalG * 0.534 + originalB * 0.131;
            }
            if (dark && light) {
                const l = (r * 0.2126 + g * 0.7152 + b * 0.0722) / 255;
                r = dark[0]! + (light[0]! - dark[0]!) * l;
                g = dark[1]! + (light[1]! - dark[1]!) * l;
                b = dark[2]! + (light[2]! - dark[2]!) * l;
            }
            const l = r * 0.2126 + g * 0.7152 + b * 0.0722;
            r =
                ((l + (r - l) * filterSaturation - 127.5) * filterContrast +
                    127.5 +
                    filterBrightness +
                    filterTemperature) *
                    fade +
                fadeLift;
            g =
                ((l + (g - l) * filterSaturation - 127.5) * filterContrast +
                    127.5 +
                    filterBrightness) *
                    fade +
                fadeLift;
            b =
                ((l + (b - l) * filterSaturation - 127.5) * filterContrast +
                    127.5 +
                    filterBrightness -
                    filterTemperature) *
                    fade +
                fadeLift;
            r = originalR + (r - originalR) * strength;
            g = originalG + (g - originalG) * strength;
            b = originalB + (b - originalB) * strength;
        }
        if (hasAdjustments) {
            const luminance = r * 0.2126 + g * 0.7152 + b * 0.0722;
            const l = Math.max(0, Math.min(1, luminance / 255));
            const range = Math.max(r, g, b) - Math.min(r, g, b);
            const lift =
                appearance.shadows * (1 - l) ** 2 +
                appearance.whites * l ** 3 +
                appearance.blacks * (1 - l) ** 4;
            const saturation =
                1 +
                (appearance.saturation + appearance.vibrance * (1 - Math.min(1, range / 255))) /
                    100;
            r =
                (luminance + (r - luminance) * saturation - 127.5) * contrast +
                127.5 +
                brightness +
                temperature +
                lift;
            g =
                (luminance + (g - luminance) * saturation - 127.5) * contrast +
                127.5 +
                brightness +
                lift;
            b =
                (luminance + (b - luminance) * saturation - 127.5) * contrast +
                127.5 +
                brightness -
                temperature +
                lift;
        }
        pixels[i] = r;
        pixels[i + 1] = g;
        pixels[i + 2] = b;
    }
}
