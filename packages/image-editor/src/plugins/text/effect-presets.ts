import {
    DEFAULT_TEXT_EFFECTS,
    DEFAULT_TEXT_DATA,
    parseTextData,
    type TextEffects,
    type TextObjectData,
} from './text-data';
import type { TextPreset } from './presets';

export interface TextEffectPreset {
    readonly id: string;
    readonly title: string;
    readonly fontFamily: string;
    readonly weight: TextObjectData['weight'];
    readonly italic?: boolean;
    readonly fill: string;
    readonly previewBackground: string;
    readonly effects: Readonly<Partial<TextEffects>>;
}

export const TEXT_EFFECT_PRESETS: readonly TextEffectPreset[] = [
    {
        id: 'neon-lights',
        title: 'Неоновые огни',
        fontFamily: 'Oswald',
        weight: 'normal',
        fill: '#ff8ce8',
        previewBackground: '#20132f',
        effects: {
            hollowEnabled: true,
            hollowColor: '#ffe5fb',
            hollowWidth: 1.3,
            neonEnabled: true,
            neonColor: '#ff29cf',
            neonBlur: 20,
            neonIntensity: 1,
        },
    },
    {
        id: 'tv-noise',
        title: 'ТВ-помехи',
        fontFamily: 'Rubik Glitch',
        weight: 'normal',
        fill: '#32145d',
        previewBackground: '#f2edf9',
        effects: {
            glitchEnabled: true,
            glitchColorA: '#00cfe8',
            glitchColorB: '#fa21ba',
            glitchDistance: 2.5,
            glitchAngle: 0,
        },
    },
    {
        id: 'seventies',
        title: '70-е',
        fontFamily: 'Lobster',
        weight: 'normal',
        fill: '#ffc34d',
        previewBackground: '#fff3d9',
        effects: {
            strokeEnabled: true,
            strokeColor: '#8c3526',
            strokeWidth: 1,
            echoEnabled: true,
            echoColor: '#b54a2c',
            echoCount: 6,
            echoDistance: 1.3,
            echoAngle: 65,
            echoOpacity: 1,
        },
    },
    {
        id: 'sci-fi',
        title: 'Научная фантастика',
        fontFamily: 'Rubik Glitch',
        weight: 'normal',
        fill: '#e8ff9e',
        previewBackground: '#142a23',
        effects: {
            glowEnabled: true,
            glowColor: '#b8ff4e',
            glowBlur: 18,
            glowOpacity: 0.9,
            glitchEnabled: true,
            glitchColorA: '#78d878',
            glitchColorB: '#ffffff',
            glitchDistance: 1,
            glitchAngle: 0,
        },
    },
    {
        id: 'blueprint',
        title: 'Чертёж',
        fontFamily: 'Rubik Mono One',
        weight: 'normal',
        fill: '#8a2857',
        previewBackground: '#fff0f6',
        effects: {
            spliceEnabled: true,
            spliceColor: '#f3abc9',
            spliceWidth: 1,
            spliceDistance: 4,
            spliceAngle: 45,
            echoEnabled: true,
            echoColor: '#f6c5dc',
            echoCount: 3,
            echoDistance: 2,
            echoAngle: 45,
            echoOpacity: 0.7,
        },
    },
    {
        id: 'western',
        title: 'Дикий Запад',
        fontFamily: 'Ruslan Display',
        weight: 'normal',
        fill: '#f8deb1',
        previewBackground: '#f6ead2',
        effects: {
            strokeEnabled: true,
            strokeColor: '#8d412f',
            strokeWidth: 1.5,
            shadowEnabled: true,
            shadowColor: '#8d412f',
            shadowBlur: 0,
            shadowOffsetX: 2,
            shadowOffsetY: 3,
            shadowOpacity: 1,
        },
    },
    {
        id: 'graffiti',
        title: 'Граффити',
        fontFamily: 'Caveat',
        weight: 'bold',
        fill: '#f0f1df',
        previewBackground: '#e9eee6',
        effects: {
            strokeEnabled: true,
            strokeColor: '#243c30',
            strokeWidth: 5,
            shadowEnabled: true,
            shadowColor: '#243c30',
            shadowBlur: 0,
            shadowOffsetX: 3,
            shadowOffsetY: 4,
            shadowOpacity: 1,
        },
    },
    {
        id: 'bubble',
        title: 'Пузырь',
        fontFamily: 'Comfortaa',
        weight: 'bold',
        fill: '#82d7e9',
        previewBackground: '#eaf7fa',
        effects: {
            strokeEnabled: true,
            strokeColor: '#26536b',
            strokeWidth: 4,
            shadowEnabled: true,
            shadowColor: '#397e99',
            shadowBlur: 0,
            shadowOffsetX: 2,
            shadowOffsetY: 4,
            shadowOpacity: 1,
        },
    },
    {
        id: 'aerobics',
        title: 'Аэробика',
        fontFamily: 'Comforter',
        weight: 'normal',
        fill: '#f5b1ff',
        previewBackground: '#261a44',
        effects: { neonEnabled: true, neonColor: '#d971ff', neonBlur: 13, neonIntensity: 0.85 },
    },
    {
        id: 'arcade',
        title: 'Аркада',
        fontFamily: 'Press Start 2P',
        weight: 'normal',
        fill: '#65f047',
        previewBackground: '#152536',
        effects: {
            glitchEnabled: true,
            glitchColorA: '#ffb7f3',
            glitchColorB: '#b7ff79',
            glitchDistance: 2,
            glitchAngle: 90,
            shadowEnabled: true,
            shadowColor: '#35742e',
            shadowBlur: 0,
            shadowOffsetX: 3,
            shadowOffsetY: 3,
            shadowOpacity: 1,
        },
    },
    {
        id: 'space',
        title: 'Космос',
        fontFamily: 'Marck Script',
        weight: 'normal',
        fill: '#edf3ff',
        previewBackground: '#202947',
        effects: {
            glowEnabled: true,
            glowColor: '#9dafff',
            glowBlur: 14,
            glowOpacity: 1,
            strokeEnabled: true,
            strokeColor: '#b6c3f4',
            strokeWidth: 0.7,
        },
    },
    {
        id: 'pixels',
        title: 'Пиксели',
        fontFamily: 'Press Start 2P',
        weight: 'normal',
        fill: '#45127b',
        previewBackground: '#f4edff',
        effects: {
            glitchEnabled: true,
            glitchColorA: '#00c9dc',
            glitchColorB: '#ef16b6',
            glitchDistance: 2,
            glitchAngle: 0,
        },
    },
];

const lengths = [
    'hollowWidth',
    'glowBlur',
    'echoDistance',
    'spliceWidth',
    'spliceDistance',
    'neonBlur',
    'glitchDistance',
    'strokeWidth',
    'shadowBlur',
    'shadowOffsetX',
    'shadowOffsetY',
] as const;

export function textEffectPresetChanges(
    preset: TextEffectPreset,
    fontSize = 72,
): Pick<TextObjectData, 'fontFamily' | 'weight' | 'italic' | 'fill' | 'effects'> {
    const effects = { ...DEFAULT_TEXT_EFFECTS, ...preset.effects };
    for (const key of lengths) {
        const value = preset.effects[key];
        if (value !== undefined) effects[key] = (value * fontSize) / 72;
    }
    return {
        fontFamily: preset.fontFamily,
        weight: preset.weight,
        italic: preset.italic ?? false,
        fill: preset.fill,
        effects: parseTextData({ ...DEFAULT_TEXT_DATA, effects })!.effects,
    };
}

export function textEffectPresetPreview(preset: TextEffectPreset): TextPreset {
    return {
        id: preset.id,
        title: preset.title,
        height: 360,
        lines: [
            {
                text: 'Аа',
                fontSize: 210,
                align: 'center',
                y: 30,
                height: 280,
                ...textEffectPresetChanges(preset, 210),
            },
        ],
    };
}
