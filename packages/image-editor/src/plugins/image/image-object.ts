import Konva from 'konva';
import type { SceneObject } from '../../core/document';
import type { SceneObjectType } from '../../core/object-types';

/** Имя типа объекта-изображения в документе. */
export const IMAGE_OBJECT_TYPE = 'image';

/** Данные изображения на сцене. */
export interface ImageObjectData {
    /** Адрес изображения: данные самого файла или ссылка на хранилище. */
    src: string;
    origin?: 'generation';
    /**
     * Просить ли у стороннего источника разрешение на снимок холста.
     * Без него браузер запретит экспорт холста с чужим изображением.
     */
    isCrossOrigin: boolean;
}

/** Атрибут узла с адресом уже загруженного изображения. */
const LOADED_SRC_ATTRIBUTE = 'loadedSrc';

/**
 * Тип объекта-изображения: как его данные читаются, сохраняются и рисуются.
 * Изображение грузится после создания узла, поэтому пустой узел появляется
 * сразу, а картинка — когда браузер её получит.
 */
export function imageObjectType(
    onLoadFailed: (message: string) => void,
): SceneObjectType<ImageObjectData> {
    return {
        type: IMAGE_OBJECT_TYPE,
        keepsAspectRatio: true,
        parse(data: unknown): ImageObjectData | null {
            if (typeof data !== 'object' || data === null) {
                return null;
            }

            const source = (data as Partial<ImageObjectData>).src;

            if (typeof source !== 'string' || source === '') {
                return null;
            }

            return {
                src: source,
                ...((data as Partial<ImageObjectData>).origin === 'generation'
                    ? { origin: 'generation' as const }
                    : {}),
                isCrossOrigin: (data as Partial<ImageObjectData>).isCrossOrigin === true,
            };
        },
        serialize(data: ImageObjectData): unknown {
            return {
                src: data.src,
                isCrossOrigin: data.isCrossOrigin,
                ...(data.origin === 'generation' ? { origin: data.origin } : {}),
            };
        },
        renderer: {
            create(object: SceneObject<ImageObjectData>): Konva.Node {
                const node = new Konva.Image({
                    image: undefined,
                    width: object.width,
                    height: object.height,
                });

                load(node, object.data, onLoadFailed);

                return node;
            },
            update(node: Konva.Node, object: SceneObject<ImageObjectData>): void {
                node.setAttrs({ width: object.width, height: object.height });

                if (
                    node.getAttr(LOADED_SRC_ATTRIBUTE) !== object.data.src &&
                    node instanceof Konva.Image
                ) {
                    load(node, object.data, onLoadFailed);
                }
            },
        },
    };
}

/**
 * Загрузить изображение в узел. Отказ загрузки виден пользователю текстом:
 * вывода в консоль в рабочей сборке нет.
 */
function load(
    node: Konva.Image,
    data: ImageObjectData,
    onLoadFailed: (message: string) => void,
): void {
    node.setAttr(LOADED_SRC_ATTRIBUTE, data.src);

    const element = new Image();

    if (data.isCrossOrigin) {
        element.crossOrigin = 'anonymous';
    }

    element.addEventListener('load', () => {
        if (node.getAttr(LOADED_SRC_ATTRIBUTE) === data.src) {
            node.image(element);
            node.getLayer()?.batchDraw();
        }
    });

    element.addEventListener('error', () => {
        onLoadFailed('Изображение не загрузилось. Проверьте ссылку или выберите другой файл.');
    });

    element.src = data.src;
}

/** Собственные стороны изображения по его адресу. */
export async function measureImage(
    src: string,
    isCrossOrigin: boolean,
): Promise<{ width: number; height: number }> {
    return new Promise((resolve, reject) => {
        const element = new Image();

        if (isCrossOrigin) {
            element.crossOrigin = 'anonymous';
        }

        element.addEventListener('load', () => {
            resolve({ width: element.naturalWidth, height: element.naturalHeight });
        });
        element.addEventListener('error', () => {
            reject(new Error('Изображение не загрузилось.'));
        });

        element.src = src;
    });
}
