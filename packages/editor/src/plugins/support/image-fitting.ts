import type { Size } from '../../core/viewport.ts';

/** Как вписывать изображение в холст: целиком по стороне или заполнением. */
export type FitMode = 'contain' | 'cover';

/** Место объекта на сцене: размер и левый верхний угол. */
export type Placement = {
    readonly x: number;
    readonly y: number;
    readonly width: number;
    readonly height: number;
};

/**
 * Вписывает изображение в холст, сохраняя пропорции, и ставит по центру.
 * `contain` укладывает картинку целиком, `cover` закрывает холст без полей.
 */
export function fitIntoCanvas(image: Size, canvas: Size, mode: FitMode = 'contain'): Placement {
    if (image.width <= 0 || image.height <= 0) {
        return { x: 0, y: 0, width: canvas.width, height: canvas.height };
    }

    const byWidth = canvas.width / image.width;
    const byHeight = canvas.height / image.height;
    const scale = mode === 'cover' ? Math.max(byWidth, byHeight) : Math.min(byWidth, byHeight);

    const width = image.width * scale;
    const height = image.height * scale;

    return {
        x: (canvas.width - width) / 2,
        y: (canvas.height - height) / 2,
        width,
        height,
    };
}

/**
 * Укладывает изображение на холст, не растягивая его: картинка меньше холста
 * остаётся в своём размере, большая — вписывается целиком.
 */
export function placeOnCanvas(image: Size, canvas: Size): Placement {
    if (image.width <= canvas.width && image.height <= canvas.height) {
        return {
            x: (canvas.width - image.width) / 2,
            y: (canvas.height - image.height) / 2,
            width: image.width,
            height: image.height,
        };
    }

    return fitIntoCanvas(image, canvas, 'contain');
}
