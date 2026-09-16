import Konva from 'konva';

import { addObject, updateObject } from '../core/commands.ts';
import type { SceneObject } from '../core/document.ts';
import { createSceneObject, findObject } from '../core/document.ts';
import type { EditorPlugin, SceneObjectDefinition } from '../core/plugins.ts';
import { button, element, field, input, select, textarea } from '../shell/elements.ts';

/** Идентификатор типа объекта: он уходит в черновик, поэтому не меняется. */
export const textObjectTypeId = 'text';

/** Что редактор знает о надписи на холсте. */
export type TextPayload = {
    readonly text: string;
    readonly fontFamily: string;
    readonly fontSize: number;
    readonly fontStyle: 'normal' | 'bold' | 'italic' | 'italic bold';
    readonly fill: string;
    readonly align: 'left' | 'center' | 'right';
};

export type TextPluginOptions = {
    /** Шрифты, которые предлагает инспектор. */
    readonly fonts?: readonly string[];
    /** Каким получается новая надпись. */
    readonly defaults?: Partial<TextPayload>;
};

const defaultFonts: readonly string[] = ['Inter', 'Arial', 'Georgia', 'Times New Roman', 'Courier New'];

const basePayload: TextPayload = {
    text: 'Надпись',
    fontFamily: 'Inter',
    fontSize: 64,
    fontStyle: 'normal',
    fill: '#111827',
    align: 'left',
};

/**
 * Плагин текста: добавление надписи, правка по двойному щелчку прямо на холсте
 * и шрифт, размер, цвет, начертание и выравнивание в инспекторе.
 */
export function textPlugin(options: TextPluginOptions = {}): EditorPlugin {
    const fonts = options.fonts ?? defaultFonts;
    const defaults: TextPayload = { ...basePayload, ...options.defaults };

    return {
        id: 'текст',
        setup(context) {
            const definition: SceneObjectDefinition<TextPayload, Konva.Text> = {
                type: textObjectTypeId,
                serialize: (payload) => payload,
                deserialize: (raw) => readPayload(raw, defaults),
                createNode: () => new Konva.Text({ wrap: 'word' }),
                updateNode: (node, object) => {
                    node.text(object.payload.text);
                    node.fontFamily(object.payload.fontFamily);
                    node.fontSize(object.payload.fontSize);
                    node.fontStyle(object.payload.fontStyle);
                    node.fill(object.payload.fill);
                    node.align(object.payload.align);
                    // Высота надписи следует за текстом: её задаёт не пользователь, а строки.
                    node.height(object.height > 0 ? object.height : node.height());
                },
            };

            context.registry.registerObjectType(definition as SceneObjectDefinition);

            function change(id: string, changes: Partial<TextPayload>): void {
                context.store.transact((document) => {
                    const object = findObject(document, id);
                    const payload = object === null ? null : readPayload(object.payload, defaults);

                    return payload === null
                        ? document
                        : updateObject(document, id, { payload: { ...payload, ...changes } });
                });
            }

            function addText(): void {
                context.store.transact((document) => {
                    const width = Math.min(document.canvas.width * 0.8, 1200);
                    const object = createSceneObject({
                        type: textObjectTypeId,
                        payload: defaults,
                        name: 'Надпись',
                        x: (document.canvas.width - width) / 2,
                        y: document.canvas.height / 2 - defaults.fontSize,
                        width,
                        height: defaults.fontSize * 1.4,
                    });

                    queueMicrotask(() => context.selection.select([object.id]));

                    return addObject(document, object);
                });
            }

            context.registry.registerToolbarItem({
                id: 'текст:добавить',
                title: 'Добавить надпись',
                order: 11,
                render: () => button('Текст', addText),
            });

            context.registry.registerInspectorSection({
                id: 'текст:свойства',
                title: 'Надпись',
                order: 10,
                appliesTo: (object) => object.type === textObjectTypeId,
                render(object) {
                    const payload = readPayload(object.payload, defaults);
                    const section = element('div');

                    if (payload === null) {
                        return section;
                    }

                    section.append(
                        field('Текст', textarea(payload.text, (value) => change(object.id, { text: value }))),
                        field(
                            'Шрифт',
                            select(
                                fonts.map((font) => ({ value: font, title: font })),
                                payload.fontFamily,
                                (value) => change(object.id, { fontFamily: value }),
                            ),
                        ),
                        field(
                            'Размер, точек',
                            input('number', String(payload.fontSize), (value) => {
                                const size = Number(value);

                                change(object.id, {
                                    fontSize: Number.isFinite(size) && size > 0 ? size : payload.fontSize,
                                });
                            }),
                        ),
                        field('Цвет', input('color', payload.fill, (value) => change(object.id, { fill: value }))),
                        field(
                            'Начертание',
                            select(
                                [
                                    { value: 'normal', title: 'Обычное' },
                                    { value: 'bold', title: 'Полужирное' },
                                    { value: 'italic', title: 'Курсив' },
                                    { value: 'italic bold', title: 'Полужирный курсив' },
                                ],
                                payload.fontStyle,
                                (value) => change(object.id, { fontStyle: value as TextPayload['fontStyle'] }),
                            ),
                        ),
                        field(
                            'Выравнивание',
                            select(
                                [
                                    { value: 'left', title: 'По левому краю' },
                                    { value: 'center', title: 'По центру' },
                                    { value: 'right', title: 'По правому краю' },
                                ],
                                payload.align,
                                (value) => change(object.id, { align: value as TextPayload['align'] }),
                            ),
                        ),
                        element('p', {
                            className: 'mt-2 text-xs text-slate-400',
                            text: 'Двойной щелчок по надписи правит её прямо на холсте.',
                        }),
                    );

                    return section;
                },
            });

            /** Правка надписи на месте: поле ввода встаёт ровно поверх объекта. */
            function editOnCanvas(object: SceneObject): void {
                const payload = readPayload(object.payload, defaults);
                const rect = context.view.getScreenRect(object.id);

                if (payload === null || rect === null) {
                    return;
                }

                const overlay = context.view.getOverlayElement();
                const editor = element('textarea', {
                    className:
                        'pointer-events-auto absolute resize-none rounded-sm border border-indigo-400 bg-white/95 p-0 text-slate-900 outline-none',
                });

                editor.value = payload.text;
                editor.style.left = `${rect.x}px`;
                editor.style.top = `${rect.y}px`;
                editor.style.width = `${Math.max(rect.width, 40)}px`;
                editor.style.height = `${Math.max(rect.height, 24)}px`;
                editor.style.fontFamily = payload.fontFamily;
                editor.style.fontSize = `${payload.fontSize * context.view.getViewport().scale}px`;
                editor.style.textAlign = payload.align;

                overlay.append(editor);
                editor.focus();
                editor.select();

                const finish = (isSaved: boolean): void => {
                    if (!editor.isConnected) {
                        return;
                    }

                    const value = editor.value;

                    editor.remove();

                    if (isSaved && value !== payload.text) {
                        change(object.id, { text: value });
                    }
                };

                editor.addEventListener('blur', () => finish(true));
                editor.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape') {
                        finish(false);
                    }

                    if (event.key === 'Enter' && (event.metaKey || event.ctrlKey)) {
                        finish(true);
                    }
                });
            }

            const disposeActivation = context.events.on('object:activated', ({ id }) => {
                const object = findObject(context.store.getDocument(), id);

                if (object !== null && object.type === textObjectTypeId) {
                    editOnCanvas(object);
                }
            });

            return () => {
                disposeActivation();
            };
        },
    };
}

function readPayload(raw: unknown, defaults: TextPayload): TextPayload | null {
    if (typeof raw !== 'object' || raw === null) {
        return null;
    }

    const value = raw as Partial<TextPayload>;

    if (typeof value.text !== 'string') {
        return null;
    }

    return {
        text: value.text,
        fontFamily: typeof value.fontFamily === 'string' ? value.fontFamily : defaults.fontFamily,
        fontSize:
            typeof value.fontSize === 'number' && value.fontSize > 0
                ? value.fontSize
                : defaults.fontSize,
        fontStyle: value.fontStyle ?? defaults.fontStyle,
        fill: typeof value.fill === 'string' ? value.fill : defaults.fill,
        align: value.align ?? defaults.align,
    };
}
