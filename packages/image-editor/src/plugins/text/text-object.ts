import type Konva from 'konva';
import { updateObject } from '../../core/commands';
import { findObject, type SceneObject } from '../../core/document';
import type { SceneObjectType } from '../../core/object-types';
import type { DocumentStore } from '../../stores/document-store';
import { TEXT_OBJECT_TYPE, parseTextData, textDecoration, type TextObjectData } from './text-data';
import { TextNode } from './text-node';

export { DEFAULT_TEXT_DATA, TEXT_OBJECT_TYPE } from './text-data';
export type { TextAlign, TextObjectData, TextWeight } from './text-data';

export function textObjectType(
    documentStore: DocumentStore,
    notify: (message: string) => void = () => undefined,
): SceneObjectType<TextObjectData> {
    return {
        type: TEXT_OBJECT_TYPE,
        resizeMode: 'reflow',
        parse: parseTextData,
        serialize(data: TextObjectData): unknown {
            return { ...data, effects: { ...data.effects } };
        },
        renderer: {
            create(object: SceneObject<TextObjectData>): Konva.Node {
                const node = new TextNode(object.data, notify);
                node.on('dblclick dbltap', () => editOnCanvas(node, object.id, documentStore));
                return node;
            },
            update(node: Konva.Node, object: SceneObject<TextObjectData>): void {
                if (
                    node instanceof TextNode &&
                    (node.getChildren().length === 0 ||
                        node.data !== object.data ||
                        node.width() !== Math.max(1, object.width))
                ) {
                    node.render(object.data, Math.max(1, object.width));
                }
            },
            previewTransform(
                node: Konva.Node,
                _object: SceneObject<TextObjectData>,
                mode: 'width' | 'scale',
            ): void {
                if (node instanceof TextNode) {
                    node.previewResize(mode);
                }
            },
            transformChanges(node: Konva.Node, object: SceneObject<TextObjectData>) {
                return node instanceof TextNode
                    ? {
                          width: node.width(),
                          height: node.height(),
                          data: node.data,
                      }
                    : { data: object.data };
            },
        },
    };
}

/** Редактируем исходный текст: переключатель регистра его не уничтожает. */
function editOnCanvas(node: TextNode, id: string, documentStore: DocumentStore): void {
    const stage = node.getStage();
    const container = stage?.container();
    if (stage === null || container === undefined || container.querySelector('textarea') !== null) {
        return;
    }

    const data = node.data;
    const editor = container.ownerDocument.createElement('textarea');
    editor.value = data.text;
    Object.assign(editor.style, {
        position: 'absolute',
        left: '0',
        top: '0',
        transformOrigin: '0 0',
        transform: `matrix(${node.getAbsoluteTransform().getMatrix().join(',')})`,
        width: `${node.width()}px`,
        height: `${Math.max(node.height(), data.fontSize * 1.2)}px`,
        fontSize: `${data.fontSize}px`,
        fontFamily: data.fontFamily,
        fontWeight: data.weight,
        fontStyle: data.italic ? 'italic' : 'normal',
        textDecoration: textDecoration(data),
        textAlign: data.align,
        color: data.fill,
        lineHeight: '1.2',
        border: '1px solid #6366f1',
        padding: '0',
        margin: '0',
        background: 'rgba(255,255,255,0.9)',
        outline: 'none',
        resize: 'none',
        overflow: 'hidden',
        boxSizing: 'border-box',
    });
    editor.setAttribute('aria-label', 'Текст надписи');
    container.append(editor);
    node.visible(false);
    node.getLayer()?.batchDraw();
    editor.focus();
    editor.select();
    editor.addEventListener('input', () => {
        editor.style.height = 'auto';
        editor.style.height = `${editor.scrollHeight}px`;
    });

    let finished = false;
    const finish = (isSaved: boolean): void => {
        if (finished) {
            return;
        }
        finished = true;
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
        container.focus();
    };

    editor.addEventListener('blur', () => finish(true));
    editor.addEventListener('keydown', (event) => {
        event.stopPropagation();
        if (event.key === 'Escape') {
            event.preventDefault();
            finish(false);
        }
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            finish(true);
        }
    });
}
