import type { CanvasTool, CanvasToolPointer } from '../../core/canvas-tools';
import { addObject, updateObject } from '../../core/commands';
import { createSceneObject } from '../../core/document';
import type { Point } from '../../core/viewport';
import type { DocumentStore } from '../../stores/document-store';
import { createObjectId } from '../object-id';
import { flattenPoints, normalizeStrokePoints, simplifyPoints, smoothPoint } from './geometry';
import type { DrawingSettings } from './settings';
import type { StrokeObjectData } from './stroke-data';
import { STROKE_LAYER_NAME, STROKE_OBJECT_TYPE, opacityFromTransparency } from './stroke-data';
import { BRUSH_TOOL_ID } from './tool-ids';

/** Допуск упрощения ломаной — четверть толщины штриха. */
const SIMPLIFY_TOLERANCE_RATIO = 0.25;

/**
 * Кисть. Нажатие открывает транзакцию и кладёт штрих новым слоем поверх
 * остальных, движение ведёт его сглаженными точками, отпускание упрощает
 * ломаную и закрывает транзакцию одним шагом истории. Кисть остаётся выбранной:
 * штрихи рисуются подряд.
 */
export function brushTool(documentStore: DocumentStore, settings: DrawingSettings): CanvasTool {
    let objectId: string | null = null;
    let points: Point[] = [];
    let data: StrokeObjectData | null = null;

    function reset(): void {
        objectId = null;
        points = [];
        data = null;
    }

    return {
        id: BRUSH_TOOL_ID,
        pointerDown(pointer: CanvasToolPointer): void {
            const id = createObjectId(STROKE_OBJECT_TYPE);

            objectId = id;
            points = [pointer.point];
            // Оформление снимается в начале штриха: правка панели посреди
            // ведения не должна менять уже начатую линию. Мягкость края
            // применяется в конце — размытый узел не перерисовать на каждое
            // движение указателя.
            data = {
                points: flattenPoints(points),
                color: settings.strokeColor,
                width: settings.strokeWidth,
                softness: 0,
                lineStyle: settings.lineStyle,
            };

            const stroke = data;

            documentStore.begin();
            documentStore.apply((document) =>
                addObject(
                    document,
                    createSceneObject<StrokeObjectData>({
                        id,
                        type: STROKE_OBJECT_TYPE,
                        name: STROKE_LAYER_NAME,
                        opacity: opacityFromTransparency(settings.transparency),
                        data: stroke,
                    }),
                ),
            );
        },
        pointerMove(pointer: CanvasToolPointer): void {
            const id = objectId;
            const stroke = data;
            const previous = points[points.length - 1];

            if (id === null || stroke === null || previous === undefined) {
                return;
            }

            points = [...points, smoothPoint(previous, pointer.point, settings.smoothing)];
            data = { ...stroke, points: flattenPoints(points) };

            const next = data;

            documentStore.apply((document) =>
                updateObject<StrokeObjectData>(document, id, { data: next }),
            );
        },
        pointerUp(pointer: CanvasToolPointer): void {
            const id = objectId;
            const stroke = data;

            if (id === null || stroke === null) {
                return;
            }

            const previous = points[points.length - 1];
            const last =
                previous === undefined
                    ? pointer.point
                    : smoothPoint(previous, pointer.point, settings.smoothing);
            const simplified = simplifyPoints(
                [...points, last],
                stroke.width * SIMPLIFY_TOLERANCE_RATIO,
            );
            const normalized = normalizeStrokePoints(simplified);
            const finished: StrokeObjectData = {
                ...stroke,
                points: normalized.points,
                softness: settings.softness,
            };

            reset();

            documentStore.apply((document) =>
                updateObject<StrokeObjectData>(document, id, {
                    x: normalized.x,
                    y: normalized.y,
                    width: normalized.width,
                    height: normalized.height,
                    data: finished,
                }),
            );
            documentStore.commit();
        },
        cancel(): void {
            if (objectId === null) {
                return;
            }

            reset();
            // Отменённый штрих в историю не попадает и объекта не оставляет:
            // транзакцию открыло само нажатие.
            documentStore.cancel();
        },
    };
}
