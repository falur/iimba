import type { Bounds } from '../../core/snapping';
import type { Size } from '../../core/viewport';

/** Как изображение садится на холст. */
export type ImageFitMode = 'contain' | 'cover';

/**
 * Вписать изображение в холст, сохранив пропорции. `contain` умещает картинку
 * целиком и оставляет поля, `cover` заполняет холст и обрезает лишнее краями.
 * В обоих случаях результат стоит по центру холста.
 */
export function fitImageToCanvas(
    image: Size,
    canvas: Size,
    mode: ImageFitMode = 'contain',
): Bounds {
    if (image.width <= 0 || image.height <= 0) {
        return { x: 0, y: 0, width: canvas.width, height: canvas.height };
    }

    const ratioX = canvas.width / image.width;
    const ratioY = canvas.height / image.height;
    const ratio = mode === 'contain' ? Math.min(ratioX, ratioY) : Math.max(ratioX, ratioY);

    const width = Math.round(image.width * ratio);
    const height = Math.round(image.height * ratio);

    return {
        x: Math.round((canvas.width - width) / 2),
        y: Math.round((canvas.height - height) / 2),
        width,
        height,
    };
}

/**
 * Размер изображения, положенного на холст в точку под указателем: крупная
 * картинка уменьшается до холста, мелкая остаётся в натуральную величину.
 * Точка вставки становится серединой изображения.
 */
export function placeImageAt(image: Size, canvas: Size, point: { x: number; y: number }): Bounds {
    const ratio = Math.min(
        1,
        canvas.width / Math.max(image.width, 1),
        canvas.height / Math.max(image.height, 1),
    );
    const width = Math.max(1, Math.round(image.width * ratio));
    const height = Math.max(1, Math.round(image.height * ratio));

    return {
        x: Math.round(point.x - width / 2),
        y: Math.round(point.y - height / 2),
        width,
        height,
    };
}
