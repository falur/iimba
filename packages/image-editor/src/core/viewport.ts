/** Наименьший масштаб холста: дальше он перестаёт быть различимым. */
export const MIN_SCALE = 0.05;

/** Наибольший масштаб холста: дальше видны только пиксели. */
export const MAX_SCALE = 8;

/** Отступ от края рабочей области при вписывании холста. */
export const FIT_PADDING = 32;

/** Точка в пикселях. */
export interface Point {
    x: number;
    y: number;
}

/** Размер в пикселях. */
export interface Size {
    width: number;
    height: number;
}

/** Положение холста в рабочей области: масштаб и смещение левого верхнего угла. */
export interface ViewportState extends Point {
    scale: number;
}

/**
 * Зажать масштаб в пределы. Пределы нужны с обеих сторон: без нижнего холст
 * пропадает из виду, без верхнего перестаёт помещаться в память браузера.
 */
export function clampScale(scale: number): number {
    if (!Number.isFinite(scale)) {
        return MIN_SCALE;
    }

    return Math.min(Math.max(scale, MIN_SCALE), MAX_SCALE);
}

/**
 * Вписать холст в рабочую область целиком и поставить его по центру.
 * Область без размеров вписывать не во что: холст остаётся в натуральную
 * величину у левого верхнего угла.
 */
export function fitToContainer(
    canvas: Size,
    container: Size,
    padding: number = FIT_PADDING,
): ViewportState {
    if (container.width <= 0 || container.height <= 0 || canvas.width <= 0 || canvas.height <= 0) {
        return { scale: 1, x: 0, y: 0 };
    }

    const available: Size = {
        width: Math.max(container.width - padding * 2, 1),
        height: Math.max(container.height - padding * 2, 1),
    };

    const scale = clampScale(
        Math.min(available.width / canvas.width, available.height / canvas.height),
    );

    return {
        scale,
        x: (container.width - canvas.width * scale) / 2,
        y: (container.height - canvas.height * scale) / 2,
    };
}

/**
 * Экранная точка в координатах сцены. Ввод приходит в пикселях рабочей
 * области, а команды документа работают в координатах холста.
 */
export function toScenePoint(point: Point, viewport: ViewportState): Point {
    return {
        x: (point.x - viewport.x) / viewport.scale,
        y: (point.y - viewport.y) / viewport.scale,
    };
}

/**
 * Точка сцены в координатах рабочей области.
 */
export function toScreenPoint(point: Point, viewport: ViewportState): Point {
    return {
        x: point.x * viewport.scale + viewport.x,
        y: point.y * viewport.scale + viewport.y,
    };
}

/**
 * Изменить масштаб, оставив на месте точку под указателем: иначе холст
 * уезжает из-под пальца при каждом повороте колеса.
 */
export function zoomAt(viewport: ViewportState, screenPoint: Point, factor: number): ViewportState {
    const scale = clampScale(viewport.scale * factor);

    if (scale === viewport.scale) {
        return viewport;
    }

    const scene = toScenePoint(screenPoint, viewport);

    return {
        scale,
        x: screenPoint.x - scene.x * scale,
        y: screenPoint.y - scene.y * scale,
    };
}

/**
 * Сдвинуть холст на заданное число экранных пикселей.
 */
export function panBy(viewport: ViewportState, deltaX: number, deltaY: number): ViewportState {
    return { scale: viewport.scale, x: viewport.x + deltaX, y: viewport.y + deltaY };
}

/**
 * Расстояние между двумя касаниями: им меряется масштабирование двумя пальцами.
 */
export function distanceBetween(first: Point, second: Point): number {
    return Math.hypot(second.x - first.x, second.y - first.y);
}

/**
 * Середина между двумя касаниями: вокруг неё идёт масштабирование двумя пальцами.
 */
export function midpointBetween(first: Point, second: Point): Point {
    return { x: (first.x + second.x) / 2, y: (first.y + second.y) / 2 };
}
