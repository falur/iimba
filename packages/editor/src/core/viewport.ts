/**
 * Вид сцены: во сколько раз холст уменьшен и куда сдвинут относительно контейнера.
 * Чистая арифметика без DOM — рендерер только переносит её на Konva Stage.
 */
export type Viewport = {
    readonly scale: number;
    readonly x: number;
    readonly y: number;
};

export type Size = {
    readonly width: number;
    readonly height: number;
};

export type Point = {
    readonly x: number;
    readonly y: number;
};

/** Пределы масштаба: дальше редактор не приближает и не отдаляет. */
export type ScaleLimits = {
    readonly min: number;
    readonly max: number;
};

export const defaultScaleLimits: ScaleLimits = { min: 0.05, max: 16 };

/** Отступ холста от края контейнера при вписывании, в точках экрана. */
export const defaultFitPadding = 24;

/** Прижимает масштаб к объявленным пределам. */
export function clampScale(scale: number, limits: ScaleLimits = defaultScaleLimits): number {
    if (!Number.isFinite(scale) || scale <= 0) {
        return limits.min;
    }

    return Math.min(Math.max(scale, limits.min), limits.max);
}

/**
 * Вписывает холст в контейнер целиком и ставит его по центру.
 * Контейнер без размера оставляет холст в масштабе нижнего предела.
 */
export function fitViewport(
    canvas: Size,
    container: Size,
    padding: number = defaultFitPadding,
    limits: ScaleLimits = defaultScaleLimits,
): Viewport {
    const available: Size = {
        width: Math.max(container.width - padding * 2, 0),
        height: Math.max(container.height - padding * 2, 0),
    };

    const byWidth = canvas.width > 0 ? available.width / canvas.width : 0;
    const byHeight = canvas.height > 0 ? available.height / canvas.height : 0;
    const scale = clampScale(Math.min(byWidth, byHeight), limits);

    return {
        scale,
        x: (container.width - canvas.width * scale) / 2,
        y: (container.height - canvas.height * scale) / 2,
    };
}

/** Переводит точку экрана в координаты сцены. */
export function toScenePoint(screen: Point, viewport: Viewport): Point {
    return {
        x: (screen.x - viewport.x) / viewport.scale,
        y: (screen.y - viewport.y) / viewport.scale,
    };
}

/** Переводит точку сцены в координаты экрана. */
export function toScreenPoint(scene: Point, viewport: Viewport): Point {
    return {
        x: scene.x * viewport.scale + viewport.x,
        y: scene.y * viewport.scale + viewport.y,
    };
}

/**
 * Меняет масштаб так, чтобы точка сцены под указателем осталась под ним же.
 * Упёршийся в предел масштаб вид не сдвигает.
 */
export function zoomViewport(
    viewport: Viewport,
    screen: Point,
    factor: number,
    limits: ScaleLimits = defaultScaleLimits,
): Viewport {
    const scale = clampScale(viewport.scale * factor, limits);

    if (scale === viewport.scale) {
        return viewport;
    }

    const scene = toScenePoint(screen, viewport);

    return {
        scale,
        x: screen.x - scene.x * scale,
        y: screen.y - scene.y * scale,
    };
}

/** Сдвигает вид на заданное число точек экрана. */
export function panViewport(viewport: Viewport, deltaX: number, deltaY: number): Viewport {
    return { ...viewport, x: viewport.x + deltaX, y: viewport.y + deltaY };
}

/** Расстояние между двумя касаниями: им меряется щипок двумя пальцами. */
export function distanceBetween(first: Point, second: Point): number {
    return Math.hypot(second.x - first.x, second.y - first.y);
}

/** Середина между двумя касаниями: вокруг неё идёт щипок. */
export function midpointBetween(first: Point, second: Point): Point {
    return { x: (first.x + second.x) / 2, y: (first.y + second.y) / 2 };
}

/** Настройки снимка холста, которыми пользуется плагин экспорта. */
export type ExportImageOptions = {
    readonly format?: 'png' | 'jpeg';
    /** Во сколько раз снимок крупнее холста. */
    readonly scale?: number;
    /** Качество JPEG от 0 до 1; для PNG не применяется. */
    readonly quality?: number;
};

/**
 * Управление видом сцены. Описано рядом с арифметикой вида, а не в рендерере:
 * плагинам нужен именно этот контракт, а не Konva за ним.
 */
export type EditorView = {
    /** Вписывает холст в контейнер целиком. */
    fit(): void;
    getViewport(): Viewport;
    setViewport(viewport: Viewport): void;
    /** Приближает или отдаляет вид вокруг центра контейнера. */
    zoomBy(factor: number): void;
    /** Снимает холст без служебного слоя и отдаёт data-адрес изображения. */
    exportImage(options?: ExportImageOptions): string;
    /**
     * Прямоугольник объекта в точках экрана относительно контейнера холста.
     * Им плагины ставят свою разметку ровно поверх объекта.
     */
    getScreenRect(id: string): ScreenRect | null;
    /**
     * Слой поверх холста, в который плагины кладут собственную разметку —
     * например правку надписи прямо на месте.
     */
    getOverlayElement(): HTMLElement;
};

/** Прямоугольник в точках экрана относительно контейнера холста. */
export type ScreenRect = {
    readonly x: number;
    readonly y: number;
    readonly width: number;
    readonly height: number;
};
