export const TEXT_OBJECT_TYPE = 'text';
export type TextWeight = 'normal' | 'bold';
export type TextAlign = 'left' | 'center' | 'right';

export interface TextEffects {
    hollowEnabled: boolean;
    hollowColor: string;
    hollowWidth: number;
    glowEnabled: boolean;
    glowColor: string;
    glowBlur: number;
    glowOpacity: number;
    echoEnabled: boolean;
    echoColor: string;
    echoCount: number;
    echoDistance: number;
    echoAngle: number;
    echoOpacity: number;
    spliceEnabled: boolean;
    spliceColor: string;
    spliceWidth: number;
    spliceDistance: number;
    spliceAngle: number;
    neonEnabled: boolean;
    neonColor: string;
    neonBlur: number;
    neonIntensity: number;
    glitchEnabled: boolean;
    glitchColorA: string;
    glitchColorB: string;
    glitchDistance: number;
    glitchAngle: number;

    blurEnabled: boolean;
    blurRadius: number;
    curveEnabled: boolean;
    curveAmount: number;
    strokeEnabled: boolean;
    strokeColor: string;
    strokeWidth: number;
    strokeJoin: 'round' | 'miter' | 'bevel';
    backgroundEnabled: boolean;
    backgroundColor: string;
    backgroundPadding: number;
    backgroundRadius: number;
    backgroundOpacity: number;
    shadowEnabled: boolean;
    shadowColor: string;
    shadowBlur: number;
    shadowOffsetX: number;
    shadowOffsetY: number;
    shadowOpacity: number;
}

export interface TextObjectData {
    text: string;
    fontFamily: string;
    fontSize: number;
    fill: string;
    weight: TextWeight;
    align: TextAlign;
    italic: boolean;
    underline: boolean;
    strikethrough: boolean;
    uppercase: boolean;
    effects: TextEffects;
}

export const DEFAULT_TEXT_EFFECTS: Readonly<TextEffects> = {
    hollowEnabled: false,
    hollowColor: '#111111',
    hollowWidth: 2,
    glowEnabled: false,
    glowColor: '#a855f7',
    glowBlur: 18,
    glowOpacity: 0.8,
    echoEnabled: false,
    echoColor: '#6366f1',
    echoCount: 3,
    echoDistance: 10,
    echoAngle: 45,
    echoOpacity: 0.5,
    spliceEnabled: false,
    spliceColor: '#a855f7',
    spliceWidth: 2,
    spliceDistance: 8,
    spliceAngle: 45,
    neonEnabled: false,
    neonColor: '#ec4899',
    neonBlur: 20,
    neonIntensity: 0.8,
    glitchEnabled: false,
    glitchColorA: '#00ffff',
    glitchColorB: '#ff00aa',
    glitchDistance: 6,
    glitchAngle: 0,

    blurEnabled: false,
    blurRadius: 5,
    curveEnabled: false,
    curveAmount: 50,
    strokeEnabled: false,
    strokeColor: '#000000',
    strokeWidth: 2,
    strokeJoin: 'round',
    backgroundEnabled: false,
    backgroundColor: '#ffffff',
    backgroundPadding: 12,
    backgroundRadius: 12,
    backgroundOpacity: 1,
    shadowEnabled: false,
    shadowColor: '#000000',
    shadowBlur: 8,
    shadowOffsetX: 4,
    shadowOffsetY: 4,
    shadowOpacity: 0.5,
};

export const DEFAULT_TEXT_DATA: TextObjectData = {
    text: 'Новая надпись',
    fontFamily: 'Roboto',
    fontSize: 48,
    fill: '#111111',
    weight: 'normal',
    align: 'center',
    italic: false,
    underline: false,
    strikethrough: false,
    uppercase: false,
    effects: { ...DEFAULT_TEXT_EFFECTS },
};

export function boundedNumber(value: unknown, fallback: number, min: number, max: number): number {
    return typeof value === 'number' && Number.isFinite(value)
        ? Math.min(max, Math.max(min, value))
        : fallback;
}

function color(value: unknown, fallback: string): string {
    return typeof value === 'string' && /^#[0-9a-f]{6}$/i.test(value) ? value : fallback;
}

export function parseTextData(data: unknown): TextObjectData | null {
    if (typeof data !== 'object' || data === null) {
        return null;
    }
    const value = data as Partial<TextObjectData>;
    if (typeof value.text !== 'string') {
        return null;
    }
    const effects =
        typeof value.effects === 'object' && value.effects !== null ? value.effects : {};
    const e = effects as Partial<TextEffects>;
    const d = DEFAULT_TEXT_EFFECTS;

    return {
        text: value.text,
        fontFamily:
            typeof value.fontFamily === 'string' && value.fontFamily.trim() !== ''
                ? value.fontFamily
                : DEFAULT_TEXT_DATA.fontFamily,
        fontSize: boundedNumber(value.fontSize, 48, 1, 2048),
        fill: color(value.fill, DEFAULT_TEXT_DATA.fill),
        weight: value.weight === 'bold' ? 'bold' : 'normal',
        align: value.align === 'center' || value.align === 'right' ? value.align : 'left',
        italic: value.italic === true,
        underline: value.underline === true,
        strikethrough: value.strikethrough === true,
        uppercase: value.uppercase === true,
        effects: {
            hollowEnabled: e.hollowEnabled === true,
            hollowColor: color(e.hollowColor, d.hollowColor),
            hollowWidth: boundedNumber(e.hollowWidth, d.hollowWidth, 1, 30),
            glowEnabled: e.glowEnabled === true,
            glowColor: color(e.glowColor, d.glowColor),
            glowBlur: boundedNumber(e.glowBlur, d.glowBlur, 0, 100),
            glowOpacity: boundedNumber(e.glowOpacity, d.glowOpacity, 0, 1),
            echoEnabled: e.echoEnabled === true,
            echoColor: color(e.echoColor, d.echoColor),
            echoCount: Math.round(boundedNumber(e.echoCount, d.echoCount, 1, 8)),
            echoDistance: boundedNumber(e.echoDistance, d.echoDistance, 0, 60),
            echoAngle: boundedNumber(e.echoAngle, d.echoAngle, -180, 180),
            echoOpacity: boundedNumber(e.echoOpacity, d.echoOpacity, 0, 1),
            spliceEnabled: e.spliceEnabled === true,
            spliceColor: color(e.spliceColor, d.spliceColor),
            spliceWidth: boundedNumber(e.spliceWidth, d.spliceWidth, 1, 30),
            spliceDistance: boundedNumber(e.spliceDistance, d.spliceDistance, 0, 100),
            spliceAngle: boundedNumber(e.spliceAngle, d.spliceAngle, -180, 180),
            neonEnabled: e.neonEnabled === true,
            neonColor: color(e.neonColor, d.neonColor),
            neonBlur: boundedNumber(e.neonBlur, d.neonBlur, 0, 100),
            neonIntensity: boundedNumber(e.neonIntensity, d.neonIntensity, 0, 1),
            glitchEnabled: e.glitchEnabled === true,
            glitchColorA: color(e.glitchColorA, d.glitchColorA),
            glitchColorB: color(e.glitchColorB, d.glitchColorB),
            glitchDistance: boundedNumber(e.glitchDistance, d.glitchDistance, 0, 60),
            glitchAngle: boundedNumber(e.glitchAngle, d.glitchAngle, -180, 180),

            blurEnabled: e.blurEnabled === true,
            blurRadius: boundedNumber(e.blurRadius, d.blurRadius, 0, 40),
            curveEnabled: e.curveEnabled === true,
            curveAmount: boundedNumber(e.curveAmount, d.curveAmount, -100, 100),
            strokeEnabled: e.strokeEnabled === true,
            strokeColor: color(e.strokeColor, d.strokeColor),
            strokeWidth: boundedNumber(e.strokeWidth, d.strokeWidth, 0, 30),
            strokeJoin:
                e.strokeJoin === 'miter' || e.strokeJoin === 'bevel' ? e.strokeJoin : 'round',
            backgroundEnabled: e.backgroundEnabled === true,
            backgroundColor: color(e.backgroundColor, d.backgroundColor),
            backgroundPadding: boundedNumber(e.backgroundPadding, d.backgroundPadding, 0, 100),
            backgroundRadius: boundedNumber(e.backgroundRadius, d.backgroundRadius, 0, 100),
            backgroundOpacity: boundedNumber(e.backgroundOpacity, d.backgroundOpacity, 0, 1),
            shadowEnabled: e.shadowEnabled === true,
            shadowColor: color(e.shadowColor, d.shadowColor),
            shadowBlur: boundedNumber(e.shadowBlur, d.shadowBlur, 0, 100),
            shadowOffsetX: boundedNumber(e.shadowOffsetX, d.shadowOffsetX, -100, 100),
            shadowOffsetY: boundedNumber(e.shadowOffsetY, d.shadowOffsetY, -100, 100),
            shadowOpacity: boundedNumber(e.shadowOpacity, d.shadowOpacity, 0, 1),
        },
    };
}

export function displayText(data: TextObjectData): string {
    return data.uppercase ? data.text.toLocaleUpperCase('ru-RU') : data.text;
}

export function textFontStyle(data: TextObjectData): string {
    return (
        [data.italic ? 'italic' : '', data.weight === 'bold' ? 'bold' : '']
            .filter(Boolean)
            .join(' ') || 'normal'
    );
}

export function textDecoration(data: TextObjectData): string {
    return [data.underline ? 'underline' : '', data.strikethrough ? 'line-through' : '']
        .filter(Boolean)
        .join(' ');
}

/** Масштабирование углом меняет размер шрифта; боковая ручка — только ширину. */
export function resizeTextData(data: TextObjectData, scale: number): TextObjectData {
    return { ...data, fontSize: boundedNumber(data.fontSize * scale, data.fontSize, 1, 2048) };
}

/** Длина дуги равна длине строки: буквы распределены симметрично. */
export function textCurvePath(length: number, amount: number, fontSize: number): string {
    const angle = (Math.abs(amount) * Math.PI) / 100;
    if (angle < 0.000001 || length <= 0) {
        return `M 0 ${fontSize} L ${Math.max(0, length)} ${fontSize}`;
    }
    const radius = length / angle;
    const halfChord = radius * Math.sin(angle / 2);
    const sagitta = radius * (1 - Math.cos(angle / 2));
    const baseline = fontSize + (amount > 0 ? sagitta : 0);
    const start = length / 2 - halfChord;
    const end = length / 2 + halfChord;
    return `M ${start} ${baseline} A ${radius} ${radius} 0 0 ${amount > 0 ? 1 : 0} ${end} ${baseline}`;
}
