import Konva from 'konva';
import type { SceneObject } from '../../core/document';
import type { SceneObjectChanges } from '../../core/commands';
import type { SceneObjectType } from '../../core/object-types';
import { normalizeStrokePoints, unflattenPoints } from './geometry';
import { dashPattern } from './line-style';
import type { StrokeObjectData } from './stroke-data';
import {
    MAX_STROKE_WIDTH,
    MIN_STROKE_WIDTH,
    STROKE_OBJECT_TYPE,
    parseStrokeData,
    serializeStrokeData,
} from './stroke-data';
import { clamp } from './values';

/** Имя свойства узла, в котором лежат уже наложенные на него данные штриха. */
const APPLIED_DATA_ATTRIBUTE = 'appliedStrokeData';

/**
 * Штрих кисти на сцене. Обводка масштабируется вместе с объектом: штрих —
 * часть рисунка, и растянутый мазок обязан остаться тем же мазком.
 */
export function strokeObjectType(): SceneObjectType<StrokeObjectData> {
    return {
        type: STROKE_OBJECT_TYPE,
        parse: parseStrokeData,
        serialize: serializeStrokeData,
        renderer: {
            create(object: SceneObject<StrokeObjectData>): Konva.Node {
                const line = new Konva.Line({
                    lineCap: 'round',
                    lineJoin: 'round',
                    shadowForStrokeEnabled: false,
                });

                applyStrokeData(line, object.data);

                return line;
            },
            update(node: Konva.Node, object: SceneObject<StrokeObjectData>): void {
                // Рендерер обновляет каждый объект сцены на любое изменение
                // документа, а мягкий край стоит кэша узла и прогона размытия:
                // штрих, чьи данные те же, перестраивать незачем.
                if (
                    node instanceof Konva.Line &&
                    node.getAttr(APPLIED_DATA_ATTRIBUTE) !== object.data
                ) {
                    applyStrokeData(node, object.data);
                }
            },
            transformChanges(
                node: Konva.Node,
                object: SceneObject<StrokeObjectData>,
            ): SceneObjectChanges<StrokeObjectData> {
                const scaleX = node.scaleX();
                const scaleY = node.scaleY();
                const scaled = unflattenPoints(object.data.points).map((point) => ({
                    x: point.x * scaleX,
                    y: point.y * scaleY,
                }));
                const normalized = normalizeStrokePoints(scaled);

                return {
                    // Отражение уводит точки за начало объекта, поэтому
                    // положение берётся уже из приведённых координат.
                    x: node.x() + normalized.x,
                    y: node.y() + normalized.y,
                    width: normalized.width,
                    height: normalized.height,
                    data: {
                        ...object.data,
                        points: normalized.points,
                        width: clamp(
                            (object.data.width * (Math.abs(scaleX) + Math.abs(scaleY))) / 2,
                            MIN_STROKE_WIDTH,
                            MAX_STROKE_WIDTH,
                        ),
                    },
                };
            },
        },
    };
}

/** Привести узел холста к данным штриха. */
function applyStrokeData(line: Konva.Line, data: StrokeObjectData): void {
    line.setAttrs({
        [APPLIED_DATA_ATTRIBUTE]: data,
        points: data.points,
        stroke: data.color,
        strokeWidth: data.width,
        dash: dashPattern(data.lineStyle, data.width),
        hitStrokeWidth: Math.max(data.width, 12),
    });

    applySoftness(line, data);
}

/**
 * Мягкий край — размытие самого узла: растушевать обводку холст иначе не умеет.
 * Размытие требует кэша узла, поэтому чёткий штрих его не заводит вовсе.
 */
function applySoftness(line: Konva.Line, data: StrokeObjectData): void {
    const blur = (data.softness / 100) * (data.width / 2);

    if (blur <= 0) {
        line.filters([]);
        line.clearCache();

        return;
    }

    line.filters([Konva.Filters.Blur]);
    line.blurRadius(blur);
    line.cache({ offset: Math.ceil(blur * 2 + data.width) });
}
