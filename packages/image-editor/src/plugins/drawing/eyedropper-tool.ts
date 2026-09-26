import type { CanvasTool, CanvasToolPointer } from '../../core/canvas-tools';
import type { Point } from '../../core/viewport';
import { EYEDROPPER_TOOL_ID } from './tool-ids';

/** Что пипетке нужно от редактора, чтобы взять цвет и вернуть прежний инструмент. */
export interface EyedropperDependencies {
    /** Цвет точки холста; `null` — браузер запретил читать его точки. */
    pickColor(point: Point): string | null;
    /** Лежит ли точка на холсте: за его границей брать нечего. */
    isOnCanvas(point: Point): boolean;
    /** Сделать цвет цветом обводки. */
    applyColor(color: string): void;
    /** Вернуть инструмент, который был выбран до пипетки. */
    restorePreviousTool(): void;
    notify(message: string): void;
}

/**
 * Пипетка. Щелчок берёт цвет точки со снимка холста без служебного слоя
 * и делает его цветом обводки, после чего редактор возвращается к прежнему
 * инструменту. Отказ браузера цвет не меняет и объясняется текстом в редакторе:
 * вывода в консоль у пакета нет.
 */
export function eyedropperTool(dependencies: EyedropperDependencies): CanvasTool {
    return {
        id: EYEDROPPER_TOOL_ID,
        cursor: 'crosshair',
        pointerDown(pointer: CanvasToolPointer): void {
            if (!dependencies.isOnCanvas(pointer.point)) {
                return;
            }

            const color = dependencies.pickColor(pointer.point);

            if (color === null) {
                dependencies.notify(
                    'Цвет с холста взять не удалось: браузер запретил читать его точки.',
                );
            } else {
                dependencies.applyColor(color);
            }

            dependencies.restorePreviousTool();
        },
        pointerMove(): void {
            // Пипетка берёт цвет щелчком: движение её не касается.
        },
        pointerUp(): void {
            // Цвет уже взят нажатием.
        },
        cancel(): void {
            // Незавершённого действия у пипетки не бывает: отменять нечего.
        },
    };
}
