import { addObject } from '../../core/commands';
import { createSceneObject, type CanvasSettings, type SceneObject } from '../../core/document';
import type { DocumentStore } from '../../stores/document-store';
import type { SelectionStore } from '../../stores/selection-store';
import { createObjectId } from '../object-id';
import {
    DEFAULT_TEXT_EFFECTS,
    TEXT_OBJECT_TYPE,
    type TextObjectData,
    type TextEffects,
} from './text-data';

export interface TextPresetLine {
    readonly text: string;
    readonly fontSize: number;
    readonly weight?: TextObjectData['weight'];
    readonly align?: TextObjectData['align'];
    readonly fontFamily?: string;
    readonly fill?: string;
    readonly italic?: boolean;
    readonly effects?: Partial<TextEffects>;
    readonly y: number;
    readonly height: number;
}

export interface TextPreset {
    readonly id: string;
    readonly title: string;
    readonly height: number;
    readonly lines: readonly TextPresetLine[];
}

export const BASIC_TEXT_PRESETS: readonly TextPreset[] = [
    {
        id: 'heading',
        title: 'Заголовок',
        height: 90,
        lines: [{ text: 'Заголовок', fontSize: 72, weight: 'bold', y: 0, height: 90 }],
    },
    {
        id: 'subheading',
        title: 'Подзаголовок',
        height: 54,
        lines: [{ text: 'Подзаголовок', fontSize: 42, weight: 'bold', y: 0, height: 54 }],
    },
    {
        id: 'body',
        title: 'Обычный текст',
        height: 72,
        lines: [
            { text: 'Добавьте свой текст. Расскажите о главном.', fontSize: 26, y: 0, height: 72 },
        ],
    },
];

export const TEXT_COMBINATIONS: readonly TextPreset[] = [
    {
        id: 'spring',
        title: 'Весеннее настроение',
        height: 310,
        lines: [
            {
                text: 'Поймай',
                fontFamily: 'Marck Script',
                fontSize: 94,
                y: 5,
                height: 141.0,
                fill: '#3e6537',
                align: 'center',
            },
            {
                text: 'настроение',
                fontFamily: 'Lobster',
                fontSize: 94,
                y: 100,
                height: 141.0,
                fill: '#df509a',
                align: 'center',
            },
            {
                text: 'НОВАЯ КОЛЛЕКЦИЯ · ВАШ БРЕНД',
                fontFamily: 'Montserrat',
                fontSize: 20,
                y: 266,
                height: 30.0,
                fill: '#3e6537',
                align: 'center',
            },
        ],
    },
    {
        id: 'coffee',
        title: 'Кофейная пауза',
        height: 320,
        lines: [
            {
                text: 'Кофейная пауза',
                fontFamily: 'Lobster',
                fontSize: 66,
                y: 10,
                height: 99.0,
                fill: '#6b3926',
                align: 'center',
                effects: {
                    curveEnabled: true,
                    curveAmount: 25,
                },
            },
            {
                text: 'маленькое счастье в каждой чашке',
                fontFamily: 'Neucha',
                fontSize: 29,
                y: 152,
                height: 43.5,
                fill: '#6b3926',
                align: 'center',
            },
            {
                text: 'ВАША КОФЕЙНЯ · С 08:00 ДО 22:00',
                fontFamily: 'Montserrat',
                fontSize: 18,
                y: 255,
                height: 27.0,
                fill: '#6b3926',
                align: 'center',
            },
        ],
    },
    {
        id: 'invitation',
        title: 'История любви',
        height: 330,
        lines: [
            {
                text: 'МЫ ЖЕНИМСЯ',
                fontFamily: 'Montserrat',
                fontSize: 18,
                y: 8,
                height: 27.0,
                fill: '#835163',
                align: 'center',
            },
            {
                text: 'Анна и Михаил',
                fontFamily: 'Comforter',
                fontSize: 96,
                y: 66,
                height: 144.0,
                fill: '#835163',
                align: 'center',
            },
            {
                text: '12 ИЮНЯ · 16:00',
                fontFamily: 'Playfair Display',
                fontSize: 26,
                y: 214,
                height: 39.0,
                fill: '#835163',
                align: 'center',
            },
            {
                text: 'Будем счастливы видеть вас',
                fontFamily: 'Marck Script',
                fontSize: 30,
                y: 272,
                height: 45.0,
                fill: '#835163',
                align: 'center',
            },
        ],
    },
    {
        id: 'offer',
        title: 'Большая распродажа',
        height: 330,
        lines: [
            {
                text: 'SALE',
                fontFamily: 'Oswald',
                fontSize: 92,
                y: 0,
                height: 138.0,
                fill: '#663ae8',
                align: 'center',
                weight: 'bold',
            },
            {
                text: 'SALE',
                fontFamily: 'Oswald',
                fontSize: 92,
                y: 99,
                height: 138.0,
                fill: '#663ae8',
                align: 'center',
                weight: 'bold',
                effects: {
                    hollowEnabled: true,
                    hollowColor: '#663ae8',
                    hollowWidth: 3,
                },
            },
            {
                text: 'ДО −50% · ТОЛЬКО ДО ВОСКРЕСЕНЬЯ',
                fontFamily: 'Montserrat',
                fontSize: 22,
                y: 282,
                height: 33.0,
                fill: '#663ae8',
                align: 'center',
                weight: 'bold',
            },
        ],
    },
    {
        id: 'thanks',
        title: 'Спасибо от души',
        height: 300,
        lines: [
            {
                text: 'Спасибо!',
                fontFamily: 'Caveat',
                fontSize: 128,
                y: 10,
                height: 192.0,
                fill: '#2766bb',
                align: 'center',
                weight: 'bold',
            },
            {
                text: 'за то, что выбираете нас',
                fontFamily: 'Bad Script',
                fontSize: 33,
                y: 169,
                height: 49.5,
                fill: '#2766bb',
                align: 'center',
            },
            {
                text: 'С ЛЮБОВЬЮ, ВАША КОМАНДА',
                fontFamily: 'Montserrat',
                fontSize: 18,
                y: 258,
                height: 27.0,
                fill: '#2766bb',
                align: 'center',
            },
        ],
    },
    {
        id: 'menu',
        title: 'Новое меню',
        height: 300,
        lines: [
            {
                text: 'попробуйте что-то новое',
                fontFamily: 'Lora',
                fontSize: 28,
                y: 0,
                height: 42.0,
                fill: '#24436a',
                align: 'center',
                italic: true,
            },
            {
                text: 'МЕНЮ',
                fontFamily: 'Oswald',
                fontSize: 116,
                y: 57,
                height: 174.0,
                fill: '#387fc4',
                align: 'center',
                weight: 'bold',
            },
            {
                text: 'ЗАВТРАКИ · КОФЕ · ДЕСЕРТЫ',
                fontFamily: 'Montserrat',
                fontSize: 22,
                y: 247,
                height: 33.0,
                fill: '#24436a',
                align: 'center',
            },
        ],
    },
    {
        id: 'retro',
        title: 'Добрые времена',
        height: 310,
        lines: [
            {
                text: 'добрые',
                fontFamily: 'Kelly Slab',
                fontSize: 90,
                y: 8,
                height: 135.0,
                fill: '#e2a42e',
                align: 'center',
                effects: {
                    echoEnabled: true,
                    echoColor: '#954c35',
                    echoCount: 3,
                    echoDistance: 3,
                    echoOpacity: 1,
                },
            },
            {
                text: 'времена',
                fontFamily: 'Kelly Slab',
                fontSize: 90,
                y: 117,
                height: 135.0,
                fill: '#e2a42e',
                align: 'center',
                effects: {
                    echoEnabled: true,
                    echoColor: '#954c35',
                    echoCount: 3,
                    echoDistance: 3,
                    echoOpacity: 1,
                },
            },
            {
                text: 'ВАША ИСТОРИЯ НАЧИНАЕТСЯ ЗДЕСЬ',
                fontFamily: 'PT Sans',
                fontSize: 19,
                y: 277,
                height: 28.5,
                fill: '#954c35',
                align: 'center',
            },
        ],
    },
    {
        id: 'night',
        title: 'Неоновый вечер',
        height: 320,
        lines: [
            {
                text: 'После заката',
                fontFamily: 'Pacifico',
                fontSize: 72,
                y: 20,
                height: 108.0,
                fill: '#bc2589',
                align: 'center',
                effects: {
                    neonEnabled: true,
                    neonColor: '#e943b1',
                    neonBlur: 16,
                },
            },
            {
                text: 'МУЗЫКА. ДРУЗЬЯ. ТВОЙ ВЕЧЕР.',
                fontFamily: 'Montserrat',
                fontSize: 23,
                y: 161,
                height: 34.5,
                fill: '#62226b',
                align: 'center',
            },
            {
                text: 'ПЯТНИЦА · 20:00 · ВАШЕ МЕСТО',
                fontFamily: 'Montserrat',
                fontSize: 19,
                y: 267,
                height: 28.5,
                fill: '#62226b',
                align: 'center',
            },
        ],
    },
    {
        id: 'travel',
        title: 'Навстречу приключениям',
        height: 340,
        lines: [
            {
                text: 'Навстречу',
                fontFamily: 'Amatic SC',
                fontSize: 104,
                y: 0,
                height: 156.0,
                fill: '#167a77',
                align: 'center',
                weight: 'bold',
            },
            {
                text: 'приключениям',
                fontFamily: 'Caveat',
                fontSize: 88,
                y: 127,
                height: 132.0,
                fill: '#e19432',
                align: 'center',
                weight: 'bold',
            },
            {
                text: 'НОВЫЙ МАРШРУТ · НОВЫЕ ВПЕЧАТЛЕНИЯ',
                fontFamily: 'Montserrat',
                fontSize: 19,
                y: 302,
                height: 28.5,
                fill: '#167a77',
                align: 'center',
            },
        ],
    },
    {
        id: 'boutique',
        title: 'Тихая роскошь',
        height: 300,
        lines: [
            {
                text: 'АТЕЛЬЕ',
                fontFamily: 'Poiret One',
                fontSize: 105,
                y: 8,
                height: 157.5,
                fill: '#333b35',
                align: 'center',
            },
            {
                text: 'красота в деталях',
                fontFamily: 'Marck Script',
                fontSize: 50,
                y: 135,
                height: 75.0,
                fill: '#8a7150',
                align: 'center',
            },
            {
                text: 'ВАШ БРЕНД · СОЗДАНО С ЛЮБОВЬЮ',
                fontFamily: 'Montserrat',
                fontSize: 17,
                y: 259,
                height: 25.5,
                fill: '#333b35',
                align: 'center',
            },
        ],
    },
    {
        id: 'birthday',
        title: 'С днём рождения',
        height: 350,
        lines: [
            {
                text: 'С днём',
                fontFamily: 'Pacifico',
                fontSize: 83,
                y: 0,
                height: 124.5,
                fill: '#c34e37',
                align: 'center',
            },
            {
                text: 'рождения!',
                fontFamily: 'Pacifico',
                fontSize: 83,
                y: 107,
                height: 124.5,
                fill: '#c34e37',
                align: 'center',
            },
            {
                text: 'Пусть всё самое хорошее сбывается',
                fontFamily: 'Neucha',
                fontSize: 28,
                y: 267,
                height: 42.0,
                fill: '#815938',
                align: 'center',
            },
            {
                text: 'ИМЯ · ВАША ДАТА',
                fontFamily: 'Montserrat',
                fontSize: 17,
                y: 320,
                height: 25.5,
                fill: '#815938',
                align: 'center',
            },
        ],
    },
    {
        id: 'quote',
        title: 'Лови момент',
        height: 310,
        lines: [
            {
                text: 'Лови момент',
                fontFamily: 'Bad Script',
                fontSize: 75,
                y: 10,
                height: 112.5,
                fill: '#475d46',
                align: 'center',
            },
            {
                text: 'счастье — в простых вещах',
                fontFamily: 'Marck Script',
                fontSize: 38,
                y: 137,
                height: 57.0,
                fill: '#475d46',
                align: 'center',
            },
            {
                text: 'ЗАПИСКА СЕБЕ НА КАЖДЫЙ ДЕНЬ',
                fontFamily: 'Montserrat',
                fontSize: 18,
                y: 267,
                height: 27.0,
                fill: '#8b986f',
                align: 'center',
            },
        ],
    },
];

export function createTextPresetObjects(
    preset: TextPreset,
    canvas: CanvasSettings,
    defaults: TextObjectData,
): SceneObject<TextObjectData>[] {
    const scale = Math.min((canvas.width * 0.6) / 600, (canvas.height * 0.8) / preset.height, 1);
    const width = 600 * scale;
    const x = (canvas.width - width) / 2;
    const y = (canvas.height - preset.height * scale) / 2;

    return preset.lines.map((line) =>
        createSceneObject<TextObjectData>({
            id: createObjectId(TEXT_OBJECT_TYPE),
            type: TEXT_OBJECT_TYPE,
            name: line.text,
            x,
            y: y + line.y * scale,
            width,
            height: line.height * scale,
            data: {
                ...defaults,
                fill: line.fill ?? defaults.fill,
                italic: line.italic ?? false,
                effects: { ...DEFAULT_TEXT_EFFECTS, ...line.effects },
                text: line.text,
                fontSize: line.fontSize * scale,
                weight: line.weight ?? 'normal',
                align: line.align ?? defaults.align,
                fontFamily: line.fontFamily ?? defaults.fontFamily,
            },
        }),
    );
}

export function insertTextPreset(
    preset: TextPreset,
    defaults: TextObjectData,
    document: DocumentStore,
    selection: SelectionStore,
): void {
    const objects = createTextPresetObjects(preset, document.document.canvas, defaults);

    document.transaction(() => {
        for (const object of objects) {
            document.apply((value) => addObject(value, object));
        }
    });
    selection.select(objects.map((object) => object.id));
}
