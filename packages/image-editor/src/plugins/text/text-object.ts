import Konva from 'konva';
import { updateObject } from '../../core/commands';
import type { SceneObject } from '../../core/document';
import { findObject } from '../../core/document';
import type { SceneObjectType } from '../../core/object-types';
import type { DocumentStore } from '../../stores/document-store';

/** Имя типа объекта-надписи в документе. */
export const TEXT_OBJECT_TYPE = 'text';

/** Начертание надписи. */
export type TextWeight = 'normal' | 'bold';

/** Выравнивание надписи внутри её рамки. */
export type TextAlign = 'left' | 'center' | 'right';

/** Данные надписи на сцене. */
export interface TextObjectData {
    text: string;
    fontFamily: string;
    fontSize: number;
    fill: string;
    weight: TextWeight;
    align: TextAlign;
}

/** Значения надписи по умолчанию. */
export const DEFAULT_TEXT_DATA: TextObjectData = {
    text: 'Новая надпись',
    fontFamily: 'Inter, system-ui, sans-serif',
    fontSize: 48,
    fill: '#111111',
    weight: 'normal',
    align: 'left',
};

/**
 * Тип объекта-надписи. Правка идёт по двойному щелчку прямо на холсте: поверх
 * надписи открывается поле ввода, и по завершении текст уходит командой
 * в документ — рисовать документ рендерер не вправе.
 */
export function textObjectType(documentStore: DocumentStore): SceneObjectType<TextObjectData> {
    return {
        type: TEXT_OBJECT_TYPE,
        parse(data: unknown): TextObjectData | null {
            if (typeof data !== 'object' || data === null) {
                return null;
            }

            const value = data as Partial<TextObjectData>;

            if (typeof value.text !== 'string') {
                return null;
            }

            return {
                text: value.text,
                fontFamily:
                    typeof value.fontFamily === 'string'
                        ? value.fontFamily
                        : DEFAULT_TEXT_DATA.fontFamily,
                fontSize:
                    typeof value.fontSize === 'number' && value.fontSize > 0
                        ? value.fontSize
                        : DEFAULT_TEXT_DATA.fontSize,
                fill: typeof value.fill === 'string' ? value.fill : DEFAULT_TEXT_DATA.fill,
                weight: value.weight === 'bold' ? 'bold' : 'normal',
                align: value.align === 'center' || value.align === 'right' ? value.align : 'left',
            };
        },
        serialize(data: TextObjectData): unknown {
            return { ...data };
        },
        renderer: {
            create(object: SceneObject<TextObjectData>): Konva.Node {
                const node = new Konva.Text({ text: object.data.text });

                node.on('dblclick dbltap', () => {
                    editOnCanvas(node, object.id, documentStore);
                });

                return node;
            },
            update(node: Konva.Node, object: SceneObject<TextObjectData>): void {
                node.setAttrs({
                    text: object.data.text,
                    fontFamily: object.data.fontFamily,
                    fontSize: object.data.fontSize,
                    fill: object.data.fill,
                    fontStyle: object.data.weight,
                    align: object.data.align,
                    width: object.width > 0 ? object.width : undefined,
                });
            },
        },
    };
}

/**
 * Правка надписи прямо на холсте. Поле ввода ставится поверх узла и повторяет
 * его шрифт, поэтому текст не «прыгает» в момент перехода к правке.
 */
function editOnCanvas(node: Konva.Text, id: string, documentStore: DocumentStore): void {
    const stage = node.getStage();
    const container = stage?.container();

    if (stage === null || container === undefined) {
        return;
    }

    const box = node.getClientRect({ relativeTo: stage });
    const editor = document.createElement('textarea');

    editor.value = node.text();
    editor.style.position = 'absolute';
    editor.style.left = `${stage.x() + box.x * stage.scaleX()}px`;
    editor.style.top = `${stage.y() + box.y * stage.scaleY()}px`;
    editor.style.width = `${Math.max(box.width * stage.scaleX(), 40)}px`;
    editor.style.height = `${Math.max(box.height * stage.scaleY(), 24)}px`;
    editor.style.fontSize = `${node.fontSize() * stage.scaleY()}px`;
    editor.style.fontFamily = node.fontFamily();
    editor.style.color = String(node.fill());
    editor.style.lineHeight = String(node.lineHeight());
    editor.style.border = '1px solid #6366f1';
    editor.style.padding = '0';
    editor.style.margin = '0';
    editor.style.background = 'transparent';
    editor.style.outline = 'none';
    editor.style.resize = 'none';
    editor.style.overflow = 'hidden';
    editor.setAttribute('aria-label', 'Текст надписи');

    container.append(editor);
    node.visible(false);
    node.getLayer()?.batchDraw();
    editor.focus();
    editor.select();

    const finish = (isSaved: boolean): void => {
        const text = editor.value;

        editor.remove();
        node.visible(true);
        node.getLayer()?.batchDraw();

        const current = findObject(documentStore.document, id);

        if (isSaved && current !== null) {
            documentStore.apply((value) =>
                updateObject<TextObjectData>(value, id, {
                    data: { ...(current.data as TextObjectData), text },
                }),
            );
        }
    };

    editor.addEventListener('blur', () => {
        finish(true);
    });

    editor.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            finish(false);
        }

        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            finish(true);
        }
    });
}
