import Konva from 'konva';

import { addObject, updateObject } from '../core/commands.ts';
import type { SceneObject } from '../core/document.ts';
import { createSceneObject } from '../core/document.ts';
import type { EditorPlugin, SceneObjectDefinition } from '../core/plugins.ts';
import type { Size } from '../core/viewport.ts';
import { button, element } from '../shell/elements.ts';
import type { ImageFileLimits } from './support/image-file.ts';
import { defaultImageMaxBytes, defaultImageTypes, rejectImageFile } from './support/image-file.ts';
import { fitIntoCanvas, placeOnCanvas } from './support/image-fitting.ts';

/** Идентификатор типа объекта: он уходит в черновик, поэтому не меняется. */
export const imageObjectTypeId = 'image';

/** Что редактор знает об изображении на холсте. */
export type ImagePayload = {
    readonly src: string;
    readonly naturalWidth: number;
    readonly naturalHeight: number;
};

export type ImagePluginOptions = ImageFileLimits;

/** Собирает объект изображения, уложенный на холст по центру. */
export function createImageObject(
    payload: ImagePayload,
    canvas: Size,
    name: string,
): SceneObject<ImagePayload> {
    const placement = placeOnCanvas(
        { width: payload.naturalWidth, height: payload.naturalHeight },
        canvas,
    );

    return createSceneObject({ type: imageObjectTypeId, payload, name, ...placement });
}

/**
 * Плагин изображения: файл с устройства в объявленных пределах, замена изображения
 * выделенного объекта и вписывание его в холст по стороне или заполнением.
 */
export function imagePlugin(options: ImagePluginOptions = {}): EditorPlugin {
    const limits: ImageFileLimits = {
        types: options.types ?? defaultImageTypes,
        maxBytes: options.maxBytes ?? defaultImageMaxBytes,
    };

    return {
        id: 'изображение',
        setup(context) {
            const loaded = new Map<string, HTMLImageElement>();

            const fileInput = element('input', { className: 'hidden' });

            fileInput.type = 'file';
            fileInput.accept = (limits.types ?? defaultImageTypes).join(',');
            context.view.getOverlayElement().append(fileInput);

            /** Куда попадёт выбранный файл: новым объектом или заменой выделенного. */
            let replacedId: string | null = null;

            fileInput.addEventListener('change', () => {
                const file = fileInput.files?.[0];

                fileInput.value = '';

                if (file === undefined) {
                    return;
                }

                void acceptFile(file);
            });

            async function acceptFile(file: File): Promise<void> {
                const rejection = rejectImageFile(
                    { name: file.name, type: file.type, size: file.size },
                    limits,
                );

                if (rejection !== null) {
                    context.events.emit('editor:notice', { message: rejection });

                    return;
                }

                const payload = await readImage(file);
                const target = replacedId;

                replacedId = null;

                if (target === null) {
                    context.store.transact((document) =>
                        addObject(document, createImageObject(payload, document.canvas, file.name)),
                    );

                    return;
                }

                context.store.transact((document) => updateObject(document, target, { payload }));
            }

            function readImage(file: File): Promise<ImagePayload> {
                return new Promise((resolve, reject) => {
                    const reader = new FileReader();

                    reader.addEventListener('error', () => reject(new Error('Файл не прочитан')));
                    reader.addEventListener('load', () => {
                        const src = String(reader.result);
                        const image = new Image();

                        image.addEventListener('load', () => {
                            loaded.set(src, image);
                            resolve({
                                src,
                                naturalWidth: image.naturalWidth,
                                naturalHeight: image.naturalHeight,
                            });
                        });
                        image.addEventListener('error', () =>
                            reject(new Error('Изображение не открылось')),
                        );
                        image.src = src;
                    });
                    reader.readAsDataURL(file);
                });
            }

            function chooseFile(replaced: string | null): void {
                replacedId = replaced;
                fileInput.click();
            }

            const definition: SceneObjectDefinition<ImagePayload, Konva.Image> = {
                type: imageObjectTypeId,
                keepsAspectRatio: true,
                serialize: (payload) => payload,
                deserialize: (raw) => readPayload(raw),
                createNode: () => new Konva.Image({ image: undefined }),
                updateNode: (node, object) => applyImage(node, object),
            };

            context.registry.registerObjectType(definition as SceneObjectDefinition);

            function applyImage(node: Konva.Image, object: SceneObject<ImagePayload>): void {
                const { src } = object.payload;
                const ready = loaded.get(src);

                if (ready !== undefined) {
                    node.image(ready);

                    return;
                }

                const image = new Image();

                // Снимок холста с чужим изображением браузер запрещает без этого разрешения.
                if (!src.startsWith('data:')) {
                    image.crossOrigin = 'anonymous';
                }

                image.addEventListener('load', () => {
                    loaded.set(src, image);
                    node.image(image);
                    node.getLayer()?.batchDraw();
                });
                image.addEventListener('error', () => {
                    context.events.emit('editor:notice', {
                        message: `Изображение «${object.name}» не загрузилось.`,
                    });
                });
                image.src = src;
            }

            context.registry.registerToolbarItem({
                id: 'изображение:добавить',
                title: 'Добавить изображение с устройства',
                order: 10,
                render: () => button('Изображение', () => chooseFile(null)),
            });

            context.registry.registerInspectorSection({
                id: 'изображение:свойства',
                title: 'Изображение',
                order: 10,
                appliesTo: (object) => object.type === imageObjectTypeId,
                render(object) {
                    const section = element('div', { className: 'flex flex-col gap-1' });

                    section.append(
                        button('Заменить файл', () => chooseFile(object.id)),
                        button('Вписать в холст', () => fit(object, 'contain')),
                        button('Заполнить холст', () => fit(object, 'cover')),
                    );

                    return section;
                },
            });

            function fit(object: SceneObject, mode: 'contain' | 'cover'): void {
                const payload = readPayload(object.payload);

                if (payload === null) {
                    return;
                }

                context.store.transact((document) =>
                    updateObject(document, object.id, {
                        ...fitIntoCanvas(
                            { width: payload.naturalWidth, height: payload.naturalHeight },
                            document.canvas,
                            mode,
                        ),
                        rotation: 0,
                    }),
                );
            }

            return () => {
                fileInput.remove();
                loaded.clear();
            };
        },
    };
}

function readPayload(raw: unknown): ImagePayload | null {
    if (typeof raw !== 'object' || raw === null) {
        return null;
    }

    const value = raw as Partial<ImagePayload>;

    if (typeof value.src !== 'string' || value.src === '') {
        return null;
    }

    return {
        src: value.src,
        naturalWidth: typeof value.naturalWidth === 'number' ? value.naturalWidth : 0,
        naturalHeight: typeof value.naturalHeight === 'number' ? value.naturalHeight : 0,
    };
}
