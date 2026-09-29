import type { Point } from './viewport';

/** Указатель, каким его видит инструмент: точка сцены и зажатый Shift. */
export interface CanvasToolPointer {
    readonly point: Point;
    readonly isShiftPressed: boolean;
}

/**
 * Ввод холста, каким его видит ядро: ни Konva, ни DOM здесь нет, поэтому
 * разбор режима холста проверяется тестами без браузера.
 */
export interface CanvasInput {
    /** Кнопка мыши: 0 — левая, 1 — средняя. Касание и перо — всегда левая. */
    readonly button?: number;
    /** Сколько касаний на экране; у мыши и пера — одно. */
    readonly touches?: number;
}

/**
 * Кому достаётся ввод холста: инструменту, области просмотра, выделению —
 * или никому, когда инструмент активен, а нажата не та кнопка.
 */
export type CanvasInputTarget = 'tool' | 'viewport' | 'selection' | 'ignored';

/**
 * Инструмент холста. Пока он активен, одиночный указатель принадлежит ему
 * целиком: выделение, рамка и перетаскивание объектов в это время не работают.
 * Инструмент приносит плагин, а ввод ему отдаёт ядро — рендерер плагину
 * не виден.
 */
export interface CanvasTool {
    readonly id: string;
    /** Инструмент редактирует выделенный слой, поэтому не снимает выделение. */
    readonly preservesSelection?: boolean;
    /** Курсор над холстом, пока инструмент выбран. */
    readonly cursor?: string;
    pointerDown(pointer: CanvasToolPointer): void;
    pointerMove(pointer: CanvasToolPointer): void;
    pointerUp(pointer: CanvasToolPointer): void;
    /**
     * Отменить незавершённое действие. Вызывается по `Escape`, по началу
     * панорамы и масштаба, при смене и выключении инструмента и при уничтожении
     * редактора, поэтому обязана переживать вызов без начатого действия.
     */
    cancel(): void;
    /** Двойной щелчок: им завершается фигура, которая строится точками. */
    doubleClick?(pointer: CanvasToolPointer): void;
    /** Клавиша над холстом; `true` — инструмент её израсходовал. */
    handleKey?(key: string): boolean;
}

/** Курсор холста, когда инструмент не выбран. */
export const DEFAULT_CANVAS_CURSOR = 'default';

/**
 * Кому отдать ввод холста. Средняя кнопка и второе касание всегда ведут
 * холст, поэтому панорама и масштаб остаются доступны и при активном
 * инструменте; там же отменяется его незавершённое действие.
 */
export function canvasInputTarget(input: CanvasInput, isToolActive: boolean): CanvasInputTarget {
    if (input.button === 1 || (input.touches ?? 1) > 1) {
        return 'viewport';
    }

    if (!isToolActive) {
        return 'selection';
    }

    return input.button === undefined || input.button === 0 ? 'tool' : 'ignored';
}

/**
 * Реестр инструментов холста и выбранный из них. Регистрация возвращает способ
 * отката, поэтому снятый плагин не оставляет ни инструмента, ни себя выбранным.
 *
 * Незавершённое действие отменяется на каждом поводе смены режима: перед сменой
 * инструмента, перед его выключением, при снятии регистрации и при уничтожении
 * редактора. Отменённое действие в историю не попадает — транзакцию открывает
 * и закрывает сам инструмент.
 */
export class CanvasToolRegistry {
    private readonly tools = new Map<string, CanvasTool>();

    private active: CanvasTool | null = null;

    /**
     * Зарегистрировать инструмент. Повторная регистрация того же имени
     * запрещена: два инструмента под одним именем дали бы разное поведение
     * холста в зависимости от порядка установки плагинов.
     */
    public register(tool: CanvasTool): () => void {
        if (this.tools.has(tool.id)) {
            throw new Error(`Инструмент холста «${tool.id}» уже зарегистрирован.`);
        }

        this.tools.set(tool.id, tool);

        return () => {
            if (this.tools.get(tool.id) !== tool) {
                return;
            }

            if (this.active === tool) {
                this.activate(null);
            }

            this.tools.delete(tool.id);
        };
    }

    public get(id: string): CanvasTool | null {
        return this.tools.get(id) ?? null;
    }

    public has(id: string): boolean {
        return this.tools.has(id);
    }

    /** Имена зарегистрированных инструментов. */
    public get registered(): readonly string[] {
        return [...this.tools.keys()];
    }

    public get activeTool(): CanvasTool | null {
        return this.active;
    }

    public get activeToolId(): string | null {
        return this.active?.id ?? null;
    }

    /**
     * Выбрать инструмент или вернуть холст в режим выделения значением `null`.
     * Незавершённое действие прежнего инструмента отменяется; повторный выбор
     * того же инструмента не отменяет ничего.
     */
    public activate(id: string | null): void {
        const next = id === null ? null : this.get(id);

        if (next === this.active) {
            return;
        }

        this.cancelAction();
        this.active = next;
    }

    /** Отменить незавершённое действие выбранного инструмента. */
    public cancelAction(): void {
        this.active?.cancel();
    }

    public pointerDown(pointer: CanvasToolPointer): void {
        this.active?.pointerDown(pointer);
    }

    public pointerMove(pointer: CanvasToolPointer): void {
        this.active?.pointerMove(pointer);
    }

    public pointerUp(pointer: CanvasToolPointer): void {
        this.active?.pointerUp(pointer);
    }

    public doubleClick(pointer: CanvasToolPointer): void {
        this.active?.doubleClick?.(pointer);
    }

    /** Отдать клавишу инструменту; `true` — он её израсходовал. */
    public handleKey(key: string): boolean {
        return this.active?.handleKey?.(key) === true;
    }

    /**
     * Уничтожение редактора: незавершённое действие отменяется, выбранного
     * инструмента и самого перечня не остаётся.
     */
    public destroy(): void {
        this.cancelAction();
        this.active = null;
        this.tools.clear();
    }
}
