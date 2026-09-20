import type { CanvasTool, CanvasToolPointer } from '../../core/canvas-tools';
import { removeObject } from '../../core/commands';
import type { Point } from '../../core/viewport';
import type { DocumentStore } from '../../stores/document-store';
import { objectsUnderEraser } from './eraser';
import type { DrawingSettings } from './settings';
import { ERASER_TOOL_ID } from './tool-ids';

/**
 * Ластик. Проведение удаляет целиком каждый штрих и каждую фигуру этой вкладки,
 * которых коснулся круг в текущую толщину. Один проход — один шаг истории,
 * сколько бы объектов он ни убрал: транзакция открывается нажатием и
 * закрывается отпусканием.
 */
export function eraserTool(documentStore: DocumentStore, settings: DrawingSettings): CanvasTool {
    let isErasing = false;

    function eraseAt(point: Point): void {
        const radius = settings.strokeWidth / 2;
        const erased = objectsUnderEraser(documentStore.document.objects, point, radius);

        for (const id of erased) {
            documentStore.apply((document) => removeObject(document, id));
        }
    }

    return {
        id: ERASER_TOOL_ID,
        pointerDown(pointer: CanvasToolPointer): void {
            isErasing = true;
            documentStore.begin();
            eraseAt(pointer.point);
        },
        pointerMove(pointer: CanvasToolPointer): void {
            if (isErasing) {
                eraseAt(pointer.point);
            }
        },
        pointerUp(pointer: CanvasToolPointer): void {
            if (!isErasing) {
                return;
            }

            isErasing = false;
            eraseAt(pointer.point);
            // Проход, никого не задевший, снимка не оставляет: закрытие
            // транзакции без изменений в историю не пишет.
            documentStore.commit();
        },
        cancel(): void {
            if (!isErasing) {
                return;
            }

            isErasing = false;
            documentStore.cancel();
        },
    };
}
