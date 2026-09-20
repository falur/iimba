import Konva from 'konva';
import type { SceneObject } from '../../core/document';
import type { SceneObjectType } from '../../core/object-types';
import { dashPattern } from './line-style';
import type { ShapeObjectData } from './shape-data';
import { SHAPE_OBJECT_TYPE, parseShapeData, serializeShapeData } from './shape-data';
import type { ShapeGeometry, ShapePart } from './shape-geometry';
import { fittingCornerRadius, shapeGeometry } from './shape-geometry';

/** Имя свойства узла, в котором лежит готовый рисунок фигуры. */
const GEOMETRY_ATTRIBUTE = 'shapeGeometry';

/**
 * Фигура на сцене. Обводка масштабирования не замечает: фигура — разметка
 * поверх картинки, и растянутая рамка обязана остаться рамкой той же толщины.
 */
export function shapeObjectType(): SceneObjectType<ShapeObjectData> {
    return {
        type: SHAPE_OBJECT_TYPE,
        parse: parseShapeData,
        serialize: serializeShapeData,
        renderer: {
            create(object: SceneObject<ShapeObjectData>): Konva.Node {
                const shape = new Konva.Shape({
                    strokeScaleEnabled: false,
                    lineCap: 'round',
                    lineJoin: 'round',
                    shadowForStrokeEnabled: false,
                    sceneFunc: (context, node) => {
                        drawGeometry(context, node);
                    },
                });

                applyShapeData(shape, object);

                return shape;
            },
            update(node: Konva.Node, object: SceneObject<ShapeObjectData>): void {
                if (node instanceof Konva.Shape) {
                    applyShapeData(node, object);
                }
            },
        },
    };
}

/** Привести узел холста к фигуре и её рамке. */
function applyShapeData(node: Konva.Shape, object: SceneObject<ShapeObjectData>): void {
    const data = object.data;

    node.setAttrs({
        width: object.width,
        height: object.height,
        [GEOMETRY_ATTRIBUTE]: shapeGeometry(data, object.width, object.height),
        stroke: data.strokeColor,
        strokeWidth: data.strokeWidth,
        dash: dashPattern(data.lineStyle, data.strokeWidth),
        fill: data.fillColor ?? undefined,
        hitStrokeWidth: Math.max(data.strokeWidth, 12),
    });
}

/** Нарисовать фигуру на холсте: одна часть — один подпуть. */
function drawGeometry(context: Konva.Context, node: Konva.Shape): void {
    const geometry = node.getAttr(GEOMETRY_ATTRIBUTE) as ShapeGeometry | undefined;

    if (geometry === undefined) {
        return;
    }

    context.beginPath();

    for (const part of geometry.parts) {
        drawPart(context, part);
    }

    // Заливка без замкнутого пути окрасила бы и сетку, и линию: рисунок
    // сам сообщает, красить ли его внутренность.
    if (geometry.isFilled) {
        context.fillStrokeShape(node);

        return;
    }

    context.strokeShape(node);
}

function drawPart(context: Konva.Context, part: ShapePart): void {
    if (part.type === 'ellipse') {
        context.moveTo(part.cx + part.rx, part.cy);
        context.ellipse(part.cx, part.cy, part.rx, part.ry, 0, 0, Math.PI * 2, false);

        return;
    }

    if (part.type === 'path') {
        drawPath(context, part);

        return;
    }

    const points = part.points;
    const radius = part.cornerRadius ?? 0;

    if (points.length < 4) {
        return;
    }

    if (radius > 0 && part.isClosed) {
        drawRoundedPolygon(context, points, radius);

        return;
    }

    context.moveTo(points[0] ?? 0, points[1] ?? 0);

    for (let index = 2; index + 1 < points.length; index += 2) {
        context.lineTo(points[index] ?? 0, points[index + 1] ?? 0);
    }

    if (part.isClosed) {
        context.closePath();
    }
}

/** Путь из отрезков, дуг и кубических кривых: им заданы сердце и кривая. */
function drawPath(context: Konva.Context, part: Extract<ShapePart, { type: 'path' }>): void {
    context.moveTo(part.start.x, part.start.y);

    for (const segment of part.segments) {
        if (segment.type === 'line') {
            context.lineTo(segment.to.x, segment.to.y);

            continue;
        }

        if (segment.type === 'cubic') {
            context.bezierCurveTo(
                segment.control1.x,
                segment.control1.y,
                segment.control2.x,
                segment.control2.y,
                segment.to.x,
                segment.to.y,
            );

            continue;
        }

        context.arc(
            segment.center.x,
            segment.center.y,
            segment.radius,
            segment.startAngle,
            segment.endAngle,
            false,
        );
    }

    if (part.isClosed) {
        context.closePath();
    }
}

/**
 * Замкнутая ломаная со скруглёнными углами: дуга вписывается в каждый угол
 * между соседними сторонами и не уходит дальше их середин — иначе соседние
 * дуги наехали бы друг на друга, а у короткой стороны контур и вовсе уполз бы
 * за рамку фигуры.
 */
function drawRoundedPolygon(
    context: Konva.Context,
    points: readonly number[],
    radius: number,
): void {
    const corners: { x: number; y: number }[] = [];

    for (let index = 0; index + 1 < points.length; index += 2) {
        corners.push({ x: points[index] ?? 0, y: points[index + 1] ?? 0 });
    }

    const count = corners.length;
    const start = corners[0];

    if (count < 3 || start === undefined) {
        return;
    }

    context.moveTo(
        (start.x + (corners[1]?.x ?? start.x)) / 2,
        (start.y + (corners[1]?.y ?? start.y)) / 2,
    );

    for (let index = 0; index < count; index += 1) {
        const previous = corners[index % count];
        const current = corners[(index + 1) % count];
        const next = corners[(index + 2) % count];

        if (previous === undefined || current === undefined || next === undefined) {
            continue;
        }

        context.arcTo(
            current.x,
            current.y,
            (current.x + next.x) / 2,
            (current.y + next.y) / 2,
            fittingCornerRadius(previous, current, next, radius),
        );
    }

    context.closePath();
}
