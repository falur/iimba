import Konva from 'konva';

import type { EditorDocument, SceneObject, SceneObjectId } from '../core/document.ts';
import { findObject } from '../core/document.ts';
import { updateObject } from '../core/commands.ts';
import type { Disposer } from '../core/events.ts';
import type { ExtensionRegistry } from '../core/plugins.ts';
import type { SelectionModel } from '../core/selection.ts';
import type { EditorStore } from '../core/store.ts';
import type { EventBus } from '../core/events.ts';
import type {
    EditorView,
    ExportImageOptions,
    Point,
    ScaleLimits,
    ScreenRect,
    Size,
    Viewport,
} from '../core/viewport.ts';
import {
    defaultScaleLimits,
    distanceBetween,
    fitViewport,
    midpointBetween,
    panViewport,
    toScenePoint,
    zoomViewport,
} from '../core/viewport.ts';

/**
 * Предельная сторона холста в браузере. Это не политика редактора — её задаёт плагин
 * экспорта, — а граница, за которой браузер снимок просто не делает.
 */
export const maximumSnapshotSide = 16384;

/** Узел сцены: слой и трансформер принимают только фигуру или группу. */
export type SceneNode = Konva.Shape | Konva.Group;

function isSceneNode(node: unknown): node is SceneNode {
    return node instanceof Konva.Shape || node instanceof Konva.Group;
}

/**
 * Часть методов Konva объявлена на общем узле, и у объединения «фигура или группа»
 * их сигнатуры не сходятся. Поднимаем узел к общему типу там, где нужны именно они.
 */
function asNode(node: SceneNode): Konva.Node {
    return node;
}

export type Renderer = EditorView & {
    /** Приводит сцену к текущему документу. */
    sync(document: EditorDocument): void;
    destroy(): void;
};

export type RendererOptions = {
    readonly container: HTMLDivElement;
    readonly store: EditorStore;
    readonly selection: SelectionModel;
    readonly registry: ExtensionRegistry;
    readonly events: EventBus;
    readonly scaleLimits?: ScaleLimits;
};

/**
 * Рендерер отражает документ на Konva Stage и сам документ не меняет: ввод пользователя
 * он превращает в команды, а всё, что видно на экране, — следствие документа.
 */
export function createRenderer(options: RendererOptions): Renderer {
    const { container, store, selection, registry, events } = options;
    const limits = options.scaleLimits ?? defaultScaleLimits;

    // Слой поверх холста: в нём плагины правят объект на месте, например надпись.
    const overlay = document.createElement('div');

    overlay.className = 'pointer-events-none absolute inset-0 z-10';

    const stage = new Konva.Stage({
        container,
        width: Math.max(container.clientWidth, 1),
        height: Math.max(container.clientHeight, 1),
    });

    container.append(overlay);

    const sceneLayer = new Konva.Layer();
    const overlayLayer = new Konva.Layer();

    stage.add(sceneLayer);
    stage.add(overlayLayer);

    const background = new Konva.Rect({ x: 0, y: 0, listening: true });
    const frame = new Konva.Rect({
        x: 0,
        y: 0,
        stroke: '#94a3b8',
        strokeScaleEnabled: false,
        strokeWidth: 1,
        listening: false,
    });
    const band = new Konva.Rect({
        fill: 'rgba(79, 70, 229, 0.12)',
        stroke: '#4f46e5',
        strokeScaleEnabled: false,
        strokeWidth: 1,
        visible: false,
        listening: false,
    });
    const transformer = new Konva.Transformer({
        rotateEnabled: true,
        ignoreStroke: true,
        borderStroke: '#4f46e5',
        anchorStroke: '#4f46e5',
        anchorFill: '#ffffff',
        anchorSize: 10,
    });

    sceneLayer.add(background);
    overlayLayer.add(frame);
    overlayLayer.add(transformer);
    overlayLayer.add(band);

    const nodes = new Map<SceneObjectId, SceneNode>();
    const disposers: Disposer[] = [];
    let currentDocument = store.getDocument();
    let isBandActive = false;
    let bandStart: Point = { x: 0, y: 0 };
    let pinch: { readonly distance: number; readonly center: Point } | null = null;

    function currentViewport(): Viewport {
        return { scale: stage.scaleX(), x: stage.x(), y: stage.y() };
    }

    function applyViewport(viewport: Viewport): void {
        stage.scale({ x: viewport.scale, y: viewport.scale });
        stage.position({ x: viewport.x, y: viewport.y });
    }

    function containerSize(): Size {
        return {
            width: Math.max(container.clientWidth, 1),
            height: Math.max(container.clientHeight, 1),
        };
    }

    function fit(): void {
        const size = containerSize();

        stage.size(size);
        applyViewport(fitViewport(currentDocument.canvas, size, undefined, limits));
    }

    function pointerOnStage(): Point {
        return stage.getPointerPosition() ?? { x: 0, y: 0 };
    }

    /** Ставит на узел общие свойства объекта: ими владеет ядро, а не тип. */
    function applyCommonProperties(node: SceneNode, object: SceneObject): void {
        node.id(object.id);
        node.position({ x: object.x, y: object.y });
        node.size({ width: object.width, height: object.height });
        node.rotation(object.rotation);
        node.opacity(object.opacity);
        node.visible(object.isVisible);
        node.draggable(!object.isLocked && object.isVisible);
        node.listening(!object.isLocked && object.isVisible);
    }

    function createNode(object: SceneObject): SceneNode | null {
        const definition = registry.getObjectType(object.type);

        if (definition?.createNode === undefined) {
            return null;
        }

        const node = definition.createNode(object);

        return isSceneNode(node) ? node : null;
    }

    function updateNode(node: SceneNode, object: SceneObject): void {
        applyCommonProperties(node, object);
        registry.getObjectType(object.type)?.updateNode?.(node, object);
    }

    function attachNodeHandlers(node: SceneNode, id: SceneObjectId): void {
        asNode(node).on('mousedown.editor touchstart.editor', (event) => {
            event.cancelBubble = true;

            if (event.evt.shiftKey) {
                selection.toggle(id);

                return;
            }

            if (!selection.isSelected(id)) {
                selection.select([id]);
            }
        });

        asNode(node).on('dblclick.editor dbltap.editor', (event) => {
            event.cancelBubble = true;
            events.emit('object:activated', { id });
        });

        asNode(node).on('dragend.editor', () => {
            store.transact((current) =>
                updateObject(current, id, { x: node.x(), y: node.y() }),
            );
        });

        asNode(node).on('transformend.editor', () => {
            const width = Math.max(node.width() * node.scaleX(), 1);
            const height = Math.max(node.height() * node.scaleY(), 1);

            node.scale({ x: 1, y: 1 });

            store.transact((current) =>
                updateObject(current, id, {
                    x: node.x(),
                    y: node.y(),
                    width,
                    height,
                    rotation: node.rotation(),
                }),
            );
        });
    }

    function sync(next: EditorDocument): void {
        currentDocument = next;

        background.size({ width: next.canvas.width, height: next.canvas.height });
        background.fill(next.canvas.background);
        frame.size({ width: next.canvas.width, height: next.canvas.height });

        const alive = new Set(next.objects.map((object) => object.id));

        for (const [id, node] of nodes) {
            if (!alive.has(id)) {
                node.destroy();
                nodes.delete(id);
            }
        }

        next.objects.forEach((object, index) => {
            let node = nodes.get(object.id) ?? null;

            if (node !== null && asNode(node).getAttr('editorType') !== object.type) {
                node.destroy();
                nodes.delete(object.id);
                node = null;
            }

            if (node === null) {
                node = createNode(object);

                if (node === null) {
                    return;
                }

                asNode(node).setAttr('editorType', object.type);
                nodes.set(object.id, node);
                sceneLayer.add(node);
                attachNodeHandlers(node, object.id);
            }

            updateNode(node, object);
            node.zIndex(index + 1);
        });

        syncTransformer();
    }

    function syncTransformer(): void {
        const selected = selection
            .getSelected()
            .map((id) => nodes.get(id))
            .filter((node): node is SceneNode => node !== undefined && node.isVisible());

        const keepsRatio = selection.getSelected().some((id) => {
            const object = findObject(currentDocument, id);

            return (
                object !== null && registry.getObjectType(object.type)?.keepsAspectRatio === true
            );
        });

        transformer.keepRatio(keepsRatio);
        transformer.enabledAnchors(
            keepsRatio
                ? ['top-left', 'top-right', 'bottom-left', 'bottom-right']
                : [
                      'top-left',
                      'top-center',
                      'top-right',
                      'middle-left',
                      'middle-right',
                      'bottom-left',
                      'bottom-center',
                      'bottom-right',
                  ],
        );
        transformer.nodes(selected);
    }

    function beginBand(): void {
        isBandActive = true;
        bandStart = toScenePoint(pointerOnStage(), currentViewport());
        band.position(bandStart);
        band.size({ width: 0, height: 0 });
        band.visible(true);
    }

    function updateBand(): void {
        const point = toScenePoint(pointerOnStage(), currentViewport());

        band.position({ x: Math.min(bandStart.x, point.x), y: Math.min(bandStart.y, point.y) });
        band.size({
            width: Math.abs(point.x - bandStart.x),
            height: Math.abs(point.y - bandStart.y),
        });
    }

    /** Прерывает рамку выделения: щипок двумя пальцами начинается поверх неё. */
    function cancelBand(): void {
        isBandActive = false;
        band.visible(false);
    }

    function finishBand(): void {
        if (!isBandActive) {
            return;
        }

        isBandActive = false;
        band.visible(false);

        const box = band.getClientRect();

        if (box.width < 4 || box.height < 4) {
            selection.clear();

            return;
        }

        const caught = [...nodes.entries()]
            .filter(([id, node]) => {
                const object = findObject(currentDocument, id);

                return (
                    object !== null &&
                    !object.isLocked &&
                    object.isVisible &&
                    Konva.Util.haveIntersection(box, node.getClientRect())
                );
            })
            .map(([id]) => id);

        selection.select(caught);
    }

    function handleWheel(event: Konva.KonvaEventObject<WheelEvent>): void {
        event.evt.preventDefault();

        if (event.evt.shiftKey) {
            applyViewport(panViewport(currentViewport(), -event.evt.deltaX - event.evt.deltaY, 0));

            return;
        }

        const factor = event.evt.deltaY > 0 ? 1 / 1.1 : 1.1;

        applyViewport(zoomViewport(currentViewport(), pointerOnStage(), factor, limits));
    }

    function touchPoints(event: TouchEvent): readonly Point[] {
        const box = container.getBoundingClientRect();

        return [...event.touches].map((touch) => ({
            x: touch.clientX - box.left,
            y: touch.clientY - box.top,
        }));
    }

    function handleTouchMove(event: Konva.KonvaEventObject<TouchEvent>): void {
        const points = touchPoints(event.evt);

        if (points.length < 2 || points[0] === undefined || points[1] === undefined) {
            return;
        }

        event.evt.preventDefault();
        stage.stopDrag();
        cancelBand();

        const distance = distanceBetween(points[0], points[1]);
        const center = midpointBetween(points[0], points[1]);

        if (pinch === null) {
            pinch = { distance, center };

            return;
        }

        const zoomed = zoomViewport(
            currentViewport(),
            center,
            distance / (pinch.distance === 0 ? distance : pinch.distance),
            limits,
        );

        applyViewport(
            panViewport(zoomed, center.x - pinch.center.x, center.y - pinch.center.y),
        );

        pinch = { distance, center };
    }

    stage.on('wheel.editor', handleWheel);
    stage.on('touchmove.editor', handleTouchMove);
    stage.on('touchend.editor', () => {
        pinch = null;
    });

    stage.on('mousedown.editor touchstart.editor', (event) => {
        if (event.target !== stage && event.target !== background && event.target !== frame) {
            return;
        }

        if (event.evt instanceof MouseEvent && event.evt.button === 1) {
            return;
        }

        beginBand();
    });

    stage.on('mousemove.editor touchmove.editor', () => {
        if (isBandActive) {
            updateBand();
        }
    });

    stage.on('mouseup.editor touchend.editor', finishBand);

    disposers.push(
        store.subscribe((next) => {
            sync(next);
        }),
    );

    disposers.push(selection.subscribe(() => syncTransformer()));

    const observer = new ResizeObserver(() => fit());

    observer.observe(container);
    disposers.push(() => observer.disconnect());

    sync(store.getDocument());
    fit();

    return {
        sync,
        fit,
        getViewport: currentViewport,
        setViewport: applyViewport,
        getScreenRect(id: SceneObjectId): ScreenRect | null {
            const node = nodes.get(id);

            return node === undefined ? null : node.getClientRect();
        },
        getOverlayElement: () => overlay,
        zoomBy(factor: number): void {
            const size = containerSize();

            applyViewport(
                zoomViewport(
                    currentViewport(),
                    { x: size.width / 2, y: size.height / 2 },
                    factor,
                    limits,
                ),
            );
        },
        exportImage(exportOptions: ExportImageOptions = {}): string {
            const pixelRatio = Math.max(exportOptions.scale ?? 1, 0.01);
            const side = Math.max(
                currentDocument.canvas.width * pixelRatio,
                currentDocument.canvas.height * pixelRatio,
            );

            if (side > maximumSnapshotSide) {
                throw new Error(
                    `Снимок в ${Math.round(side)} точек по стороне браузер не сделает: предел — ${maximumSnapshotSide}.`,
                );
            }

            const previous = currentViewport();
            const wasOverlayVisible = overlayLayer.visible();

            overlayLayer.visible(false);
            applyViewport({ scale: 1, x: 0, y: 0 });

            try {
                return stage.toDataURL({
                    x: 0,
                    y: 0,
                    width: currentDocument.canvas.width,
                    height: currentDocument.canvas.height,
                    pixelRatio,
                    mimeType: exportOptions.format === 'jpeg' ? 'image/jpeg' : 'image/png',
                    ...(exportOptions.quality === undefined
                        ? {}
                        : { quality: exportOptions.quality }),
                });
            } finally {
                applyViewport(previous);
                overlayLayer.visible(wasOverlayVisible);
            }
        },
        destroy(): void {
            for (const dispose of disposers.reverse()) {
                dispose();
            }

            disposers.length = 0;
            nodes.clear();
            overlay.remove();
            stage.destroy();
        },
    };
}
