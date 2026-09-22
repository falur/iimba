import type { CanvasTool, CanvasToolPointer } from '../../core/canvas-tools';
import { addObject, updateObject } from '../../core/commands';
import { createSceneObject } from '../../core/document';
import type { Point } from '../../core/viewport';
import type { DocumentStore } from '../../stores/document-store';
import type { SelectionStore } from '../../stores/selection-store';
import { createObjectId } from '../object-id';
import { closeThreshold, closesCurve, curveFromPoints } from './curve-draft';
import type { DrawingSettings } from './settings';
import type { ShapeObjectData } from './shape-data';
import { SHAPE_LAYER_NAME, SHAPE_OBJECT_TYPE } from './shape-data';
import { isDegenerateDrag, shapeFromDrag } from './shape-draft';
import { isDrawnByClicks } from './shape-geometry';
import { opacityFromTransparency } from './stroke-data';
import { SHAPE_TOOL_ID } from './tool-ids';

/** Что инструменту фигур нужно от редактора. */
export interface ShapeToolDependencies {
    readonly documentStore: DocumentStore;
    readonly selection: SelectionStore;
    readonly settings: DrawingSettings;
    /**
     * Вернуть холст в режим выделения: построенную фигуру обычно правят сразу,
     * а следующую рисуют заново.
     */
    finish(): void;
}

/**
 * Фигуры. Виды, строящиеся рамкой, ведут от опорного угла к противоположному;
 * кривая растёт щелчками, тянется за указателем и завершается двойным щелчком,
 * `Enter` или щелчком по своей первой точке. И там и там нажатие открывает
 * транзакцию, а завершение закрывает её одним шагом истории.
 */
export function shapeTool(dependencies: ShapeToolDependencies): CanvasTool {
    const { documentStore, selection, settings } = dependencies;

    let objectId: string | null = null;
    let anchor: Point | null = null;
    let curvePoints: Point[] = [];

    function shapeData(points: number[] = []): ShapeObjectData {
        return {
            kind: settings.shapeKind,
            strokeColor: settings.strokeColor,
            strokeWidth: settings.strokeWidth,
            lineStyle: settings.lineStyle,
            fillColor: settings.fillColor,
            sides: settings.sides,
            rays: settings.rays,
            cornerRadius: settings.cornerRadius,
            rows: settings.rows,
            columns: settings.columns,
            points,
        };
    }

    function reset(): void {
        objectId = null;
        anchor = null;
        curvePoints = [];
    }

    function startShape(point: Point): string {
        const id = createObjectId(SHAPE_OBJECT_TYPE);

        objectId = id;

        documentStore.begin();
        documentStore.apply((document) =>
            addObject(
                document,
                createSceneObject<ShapeObjectData>({
                    id,
                    type: SHAPE_OBJECT_TYPE,
                    name: SHAPE_LAYER_NAME,
                    x: point.x,
                    y: point.y,
                    opacity: opacityFromTransparency(settings.transparency),
                    data: shapeData(),
                }),
            ),
        );

        return id;
    }

    /** Закрыть построение: фигура выделяется, а холст ждёт правки. */
    function complete(id: string): void {
        reset();
        documentStore.commit();
        selection.select([id]);
        dependencies.finish();
    }

    function stretchTo(pointer: CanvasToolPointer): void {
        const id = objectId;
        const origin = anchor;

        if (id === null || origin === null) {
            return;
        }

        const draft = shapeFromDrag(
            origin,
            pointer.point,
            settings.shapeKind,
            pointer.isShiftPressed,
        );

        documentStore.apply((document) =>
            updateObject<ShapeObjectData>(document, id, {
                x: draft.x,
                y: draft.y,
                width: draft.width,
                height: draft.height,
                data: shapeData(draft.points),
            }),
        );
    }

    /** Показать кривую по поставленным точкам и точке под указателем. */
    function renderCurve(trailing: Point | null): void {
        const id = objectId;

        if (id === null) {
            return;
        }

        const draft = curveFromPoints(trailing === null ? curvePoints : [...curvePoints, trailing]);

        documentStore.apply((document) =>
            updateObject<ShapeObjectData>(document, id, {
                x: draft.x,
                y: draft.y,
                width: draft.width,
                height: draft.height,
                data: shapeData(draft.points),
            }),
        );
    }

    /**
     * Завершить кривую. Кривой из одной точки не бывает: такое построение
     * отменяется целиком и объекта не оставляет.
     */
    function finishCurve(): void {
        const id = objectId;

        if (id === null) {
            return;
        }

        if (curvePoints.length < 2) {
            cancelDrawing();

            return;
        }

        renderCurve(null);
        complete(id);
    }

    function cancelDrawing(): void {
        if (objectId === null) {
            return;
        }

        reset();
        documentStore.cancel();
    }

    /** Двойной щелчок приходит вторым нажатием: точку-двойник оно не оставляет. */
    function dropDuplicateTail(): void {
        const last = curvePoints[curvePoints.length - 1];
        const previous = curvePoints[curvePoints.length - 2];

        if (
            last !== undefined &&
            previous !== undefined &&
            Math.hypot(last.x - previous.x, last.y - previous.y) <=
                closeThreshold(settings.strokeWidth)
        ) {
            curvePoints = curvePoints.slice(0, -1);
        }
    }

    return {
        id: SHAPE_TOOL_ID,
        cursor: 'crosshair',
        pointerDown(pointer: CanvasToolPointer): void {
            if (isDrawnByClicks(settings.shapeKind)) {
                if (objectId === null) {
                    startShape(pointer.point);
                    curvePoints = [pointer.point];
                    renderCurve(null);

                    return;
                }

                if (closesCurve(curvePoints, pointer.point, settings.strokeWidth)) {
                    finishCurve();

                    return;
                }

                curvePoints = [...curvePoints, pointer.point];
                renderCurve(null);

                return;
            }

            anchor = pointer.point;
            startShape(pointer.point);
        },
        pointerMove(pointer: CanvasToolPointer): void {
            if (isDrawnByClicks(settings.shapeKind)) {
                if (objectId !== null) {
                    renderCurve(pointer.point);
                }

                return;
            }

            stretchTo(pointer);
        },
        pointerUp(pointer: CanvasToolPointer): void {
            if (isDrawnByClicks(settings.shapeKind)) {
                return;
            }

            const id = objectId;
            const origin = anchor;

            if (id === null) {
                return;
            }

            // Щелчок без протягивания фигурой не считается: построение
            // отменяется целиком — так же, как у кривой из одной точки.
            if (origin !== null && isDegenerateDrag(origin, pointer.point)) {
                cancelDrawing();

                return;
            }

            stretchTo(pointer);
            complete(id);
        },
        doubleClick(): void {
            if (!isDrawnByClicks(settings.shapeKind) || objectId === null) {
                return;
            }

            dropDuplicateTail();
            finishCurve();
        },
        handleKey(key: string): boolean {
            if (key !== 'Enter' || !isDrawnByClicks(settings.shapeKind) || objectId === null) {
                return false;
            }

            finishCurve();

            return true;
        },
        cancel(): void {
            cancelDrawing();
        },
    };
}
