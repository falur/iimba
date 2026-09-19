import Konva from 'konva';
import { watch } from 'vue';
import { updateObject } from '../core/commands';
import type { EditorDocument, SceneObject } from '../core/document';
import { findObject } from '../core/document';
import type { SceneObjectTypeRegistry } from '../core/object-types';
import type { Bounds, Guide } from '../core/snapping';
import { snapBounds } from '../core/snapping';
import type { Point, ViewportState } from '../core/viewport';
import {
    distanceBetween,
    fitToContainer,
    midpointBetween,
    toScenePoint,
    zoomAt,
} from '../core/viewport';
import type { DocumentStore } from '../stores/document-store';
import type { SelectionStore } from '../stores/selection-store';
import type { ViewportStore } from '../stores/viewport-store';

/** Из чего рендерер собирается. */
export interface SceneRendererOptions {
    /** Konva монтирует сцену именно в `div`: иного контейнера он не принимает. */
    container: HTMLDivElement;
    document: DocumentStore;
    selection: SelectionStore;
    viewport: ViewportStore;
    objectTypes: SceneObjectTypeRegistry;
    onObjectClick?(object: SceneObject): void;
}

/** Настройки снимка холста. */
export interface ExportOptions {
    format?: 'png' | 'jpeg';
    /** Во сколько раз снимок крупнее холста. */
    scale?: number;
    /** Качество JPEG от 0 до 1. */
    quality?: number;
}

/** Шаг масштабирования одним поворотом колеса. */
const WHEEL_ZOOM_STEP = 1.08;

/** Шаг панорамы одним нажатием клавиши-стрелки. */
const KEY_PAN_STEP = 40;

/** Все ручки трансформера. */
const ALL_ANCHORS = [
    'top-left',
    'top-center',
    'top-right',
    'middle-left',
    'middle-right',
    'bottom-left',
    'bottom-center',
    'bottom-right',
];

/** Только угловые ручки: ими размер меняется с сохранением пропорций. */
const CORNER_ANCHORS = ['top-left', 'top-right', 'bottom-left', 'bottom-right'];

/**
 * Рендерер сцены: отражает документ на Konva Stage и связывает их в одну
 * сторону — ввод порождает команды, команды меняют документ, документ
 * перерисовывает сцену. Сам документ рендерер не меняет.
 *
 * Слоёв два: содержимое и служебный. Служебный держит границу холста,
 * трансформер, направляющие и рамку выделения — всё, чего нет в документе
 * и чего не должно быть в снимке.
 */
export class SceneRenderer {
    private readonly stage: Konva.Stage;

    private readonly contentLayer = new Konva.Layer();

    private readonly overlayLayer = new Konva.Layer();

    private readonly background = new Konva.Rect({ listening: false });

    private readonly border = new Konva.Rect({
        listening: false,
        stroke: 'rgba(120,120,135,0.6)',
        strokeWidth: 1,
        strokeScaleEnabled: false,
    });

    private readonly transformer = new Konva.Transformer({
        rotateEnabled: true,
        rotateAnchorCursor: 'grab',
        anchorStyleFunc: (anchor) => {
            if (!anchor.hasName('rotater')) {
                return;
            }

            anchor.size({ width: 28, height: 28 });
            anchor.offset({ x: 14, y: 14 });
            anchor.cornerRadius(14);
            anchor.sceneFunc((context, shape) => {
                context.beginPath();
                context.arc(14, 14, 13, 0, Math.PI * 2);
                context.closePath();
                context.fillStrokeShape(shape);

                context.save();
                context.setAttr('strokeStyle', '#4f46e5');
                context.setAttr('lineWidth', 1.8);
                context.setAttr('lineCap', 'round');
                context.setAttr('lineJoin', 'round');
                context.beginPath();
                context.arc(14, 14, 6, 0, Math.PI * 1.65);
                context.stroke();
                context.beginPath();
                context.moveTo(17, 5);
                context.lineTo(17, 9);
                context.lineTo(21, 9);
                context.stroke();
                context.restore();
            });
            anchor.hitFunc((context, shape) => {
                context.beginPath();
                context.arc(14, 14, 14, 0, Math.PI * 2);
                context.closePath();
                context.fillStrokeShape(shape);
            });
        },
        ignoreStroke: true,
        borderStroke: '#6366f1',
        anchorStroke: '#6366f1',
        anchorFill: '#ffffff',
        anchorSize: 10,
    });

    private readonly marquee = new Konva.Rect({
        visible: false,
        listening: false,
        fill: 'rgba(99,102,241,0.12)',
        stroke: '#6366f1',
        strokeWidth: 1,
        strokeScaleEnabled: false,
    });

    private readonly guideLines = new Konva.Group({ listening: false });

    private readonly nodes = new Map<string, Konva.Node>();

    private readonly stopWatchers: (() => void)[] = [];

    private readonly resizeObserver: ResizeObserver;

    /** Начало рамки выделения в координатах сцены; `null` — рамку не тянут. */
    private marqueeStart: Point | null = null;

    /** Точка последнего касания при панораме; `null` — холст не двигают. */
    private panStart: Point | null = null;

    /** Расстояние между пальцами на прошлом шаге щипка. */
    private pinchDistance: number | null = null;

    /**
     * Трогал ли пользователь масштаб или панораму сам. Пока не трогал, холст
     * остаётся вписанным и переживает изменение рабочей области — поворот
     * телефона, раскрытие панели, смену размера окна. Свой масштаб у него
     * изменение области не отнимает.
     */
    private isViewportUserControlled = false;

    /** Размер холста на прошлой отрисовке: по нему видно, что рамка кадра сменилась. */
    private renderedCanvasSize = { width: 0, height: 0 };

    private readonly ownerDocument: Document;

    private readonly onFullscreenChange = (): void => {
        requestAnimationFrame(() => {
            this.handleResize();
        });
    };

    public constructor(private readonly options: SceneRendererOptions) {
        this.stage = new Konva.Stage({
            container: options.container,
            width: Math.max(options.container.clientWidth, 1),
            height: Math.max(options.container.clientHeight, 1),
        });

        this.contentLayer.add(this.background);
        this.overlayLayer.add(this.border, this.guideLines, this.transformer, this.marquee);
        this.stage.add(this.contentLayer, this.overlayLayer);

        this.bindStageInput();
        this.bindTransformer();

        this.stopWatchers.push(
            watch(
                () => options.document.document,
                (document) => this.syncDocument(document),
                { immediate: true },
            ),
            watch(
                () => options.selection.selectedIds,
                () => this.syncSelection(),
                { immediate: true },
            ),
            watch(
                () =>
                    [
                        options.viewport.scale,
                        options.viewport.offsetX,
                        options.viewport.offsetY,
                    ] as const,
                () => this.applyViewport(),
                { immediate: true },
            ),
        );

        this.resizeObserver = new ResizeObserver(() => this.handleResize());
        this.resizeObserver.observe(options.container);

        // Вход в полный экран и выход из него меняют рабочую область переходом,
        // и наблюдатель успевает измерить её на полпути. Пересчёт следующим
        // кадром берёт уже устоявшийся размер.
        this.ownerDocument = options.container.ownerDocument;
        this.ownerDocument.addEventListener('fullscreenchange', this.onFullscreenChange);

        this.handleResize(true);
    }

    /**
     * Вписать холст в рабочую область и поставить по центру.
     */
    public fit(): void {
        const { viewport, document } = this.options;
        const fitted = fitToContainer(document.document.canvas, {
            width: viewport.containerWidth,
            height: viewport.containerHeight,
        });

        viewport.setScale(fitted.scale);
        viewport.setOffset(fitted.x, fitted.y);
        this.isViewportUserControlled = false;
    }

    /**
     * Изменить масштаб относительно середины рабочей области.
     */
    public zoomBy(factor: number): void {
        const { viewport } = this.options;

        this.applyZoom(factor, {
            x: viewport.containerWidth / 2,
            y: viewport.containerHeight / 2,
        });
    }

    /**
     * Снять холст в файл. Служебный слой и выделение в снимок не попадают:
     * рамка холста и ручки трансформации — это интерфейс, а не изображение.
     */
    public async exportImage(options: ExportOptions = {}): Promise<Blob> {
        await this.ownerDocument.fonts.ready;
        const format = options.format ?? 'png';
        const canvas = this.options.document.document.canvas;
        const wasOverlayVisible = this.overlayLayer.visible();

        this.overlayLayer.visible(false);
        this.contentLayer.draw();

        try {
            return (await this.stage.toBlob({
                mimeType: format === 'jpeg' ? 'image/jpeg' : 'image/png',
                quality: options.quality ?? 0.92,
                pixelRatio: (options.scale ?? 1) / this.stage.scaleX(),
                x: this.stage.x(),
                y: this.stage.y(),
                width: canvas.width * this.stage.scaleX(),
                height: canvas.height * this.stage.scaleY(),
            })) as Blob;
        } finally {
            this.overlayLayer.visible(wasOverlayVisible);
            this.overlayLayer.draw();
        }
    }

    /**
     * Обработать нажатие клавиши: масштаб и панорама работают и без мыши.
     * Возвращает `true`, если клавиша обработана.
     */
    public handleKey(event: KeyboardEvent): boolean {
        switch (event.key) {
            case '+':
            case '=':
                this.zoomBy(WHEEL_ZOOM_STEP ** 3);

                return true;
            case '-':
                this.zoomBy(WHEEL_ZOOM_STEP ** -3);

                return true;
            case '0':
                this.fit();

                return true;
            case 'ArrowLeft':
                this.panBy(KEY_PAN_STEP, 0);

                return true;
            case 'ArrowRight':
                this.panBy(-KEY_PAN_STEP, 0);

                return true;
            case 'ArrowUp':
                this.panBy(0, KEY_PAN_STEP);

                return true;
            case 'ArrowDown':
                this.panBy(0, -KEY_PAN_STEP);

                return true;
            case 'Escape':
                this.options.selection.clear();

                return true;
            default:
                return false;
        }
    }

    public destroy(): void {
        this.resizeObserver.disconnect();
        this.ownerDocument.removeEventListener('fullscreenchange', this.onFullscreenChange);

        for (const stop of this.stopWatchers) {
            stop();
        }

        this.stage.destroy();
        this.nodes.clear();
    }

    /** Привести положение сцены к состоянию области просмотра. */
    private applyViewport(): void {
        const { viewport } = this.options;

        this.stage.scale({ x: viewport.scale, y: viewport.scale });
        this.stage.position({ x: viewport.offsetX, y: viewport.offsetY });
        this.stage.batchDraw();
    }

    private panBy(deltaX: number, deltaY: number): void {
        const { viewport } = this.options;

        this.isViewportUserControlled = true;
        viewport.setOffset(viewport.offsetX + deltaX, viewport.offsetY + deltaY);
    }

    private applyZoom(factor: number, screenPoint: Point): void {
        const { viewport } = this.options;
        const current: ViewportState = {
            scale: viewport.scale,
            x: viewport.offsetX,
            y: viewport.offsetY,
        };
        const next = zoomAt(current, screenPoint, factor);

        this.isViewportUserControlled = true;
        viewport.setScale(next.scale);
        viewport.setOffset(next.x, next.y);
    }

    /** Размер сцены под размер контейнера; при первом измерении холст вписывается. */
    private handleResize(isInitial = false): void {
        const { container, viewport } = this.options;
        const width = Math.max(container.clientWidth, 1);
        const height = Math.max(container.clientHeight, 1);

        this.stage.size({ width, height });
        viewport.setContainerSize(width, height);

        if (isInitial || !this.isViewportUserControlled) {
            this.fit();
        }

        this.stage.batchDraw();
    }

    /** Привести сцену к документу: узлы, их порядок и холст. */
    private syncDocument(document: EditorDocument): void {
        // Сменился размер холста — сменилась рамка кадра, и прежний масштаб
        // к ней уже не относится: другой пресет, продолженный черновик
        // и открытие с исходным изображением вписываются заново.
        const isCanvasResized =
            this.renderedCanvasSize.width !== document.canvas.width ||
            this.renderedCanvasSize.height !== document.canvas.height;

        this.renderedCanvasSize = { width: document.canvas.width, height: document.canvas.height };

        this.background.setAttrs({
            x: 0,
            y: 0,
            width: document.canvas.width,
            height: document.canvas.height,
            fill: document.canvas.background,
        });
        this.border.setAttrs({
            x: 0,
            y: 0,
            width: document.canvas.width,
            height: document.canvas.height,
        });

        const living = new Set(document.objects.map((object) => object.id));

        for (const [id, node] of this.nodes) {
            if (!living.has(id)) {
                node.destroy();
                this.nodes.delete(id);
            }
        }

        document.objects.forEach((object, index) => {
            const node = this.nodes.get(object.id) ?? this.createNode(object);

            if (node === null) {
                return;
            }

            this.options.objectTypes.get(object.type)?.renderer.update(node, object);
            this.applyCommonAttributes(node, object);
            node.zIndex(index + 1);
        });

        this.syncSelection();
        this.contentLayer.batchDraw();

        if (isCanvasResized) {
            this.fit();
        }
    }

    /** Узел объекта или `null`, если рисовать его некому. */
    private createNode(object: SceneObject): Konva.Node | null {
        const type = this.options.objectTypes.get(object.type);

        if (type === undefined || type === null) {
            return null;
        }

        const node = type.renderer.create(object);

        node.id(object.id);
        this.bindNodeInput(node);
        this.contentLayer.add(node as Konva.Shape);
        this.nodes.set(object.id, node);

        return node;
    }

    /** Общие свойства объекта на узле: их держит рендерер, а не тип. */
    private applyCommonAttributes(node: Konva.Node, object: SceneObject): void {
        node.setAttrs({
            x: object.x,
            y: object.y,
            rotation: object.rotation,
            opacity: object.opacity,
            visible: object.isVisible,
            draggable: !object.isLocked,
            listening: !object.isLocked && object.isVisible,
            scaleX: 1,
            scaleY: 1,
        });
    }

    /** Привести трансформер к выделению. */
    private syncSelection(): void {
        const selected = this.options.selection.selectedIds
            .map((id) => this.nodes.get(id))
            .filter((node): node is Konva.Node => node !== undefined);

        this.transformer.nodes(selected);
        const hasReflow = selected.some((node) => this.reflowsOnResize(node));
        this.transformer.keepRatio(hasReflow || this.keepsAspectRatio());
        this.transformer.enabledAnchors(
            hasReflow
                ? [...CORNER_ANCHORS, 'middle-left', 'middle-right']
                : this.keepsAspectRatio()
                  ? CORNER_ANCHORS
                  : ALL_ANCHORS,
        );
        this.transformer.flipEnabled(!hasReflow);
        this.overlayLayer.batchDraw();
    }

    private reflowsOnResize(node: Konva.Node): boolean {
        const object = findObject(this.options.document.document, node.id());

        return (
            object !== null && this.options.objectTypes.get(object.type)?.resizeMode === 'reflow'
        );
    }

    /** Нужно ли выделению сохранять пропорции: их держат изображения. */
    private keepsAspectRatio(): boolean {
        const document = this.options.document.document;
        const selected = this.options.selection.selectedIds
            .map((id) => findObject(document, id))
            .filter((object): object is SceneObject => object !== null);

        return (
            selected.length > 0 &&
            selected.every(
                (object) => this.options.objectTypes.get(object.type)?.keepsAspectRatio === true,
            )
        );
    }

    /** Ввод на самом узле: выделение, перетаскивание и прилипание. */
    private bindNodeInput(node: Konva.Node): void {
        node.on('click tap', () => {
            const object = findObject(this.options.document.document, node.id());
            if (object !== null) {
                this.options.onObjectClick?.(object);
            }
        });
        node.on('transform', () => {
            const object = findObject(this.options.document.document, node.id());
            const renderer =
                object === null ? null : this.options.objectTypes.get(object.type)?.renderer;
            if (object !== null && renderer?.previewTransform !== undefined) {
                const anchor = this.transformer.getActiveAnchor();
                renderer.previewTransform(
                    node,
                    object,
                    anchor === 'middle-left' || anchor === 'middle-right' ? 'width' : 'scale',
                );
            } else if (this.reflowsOnResize(node)) {
                node.width(Math.max(1, node.width() * node.scaleX()));
                node.scale({ x: 1, y: 1 });
            }
        });

        node.on('mousedown touchstart', (event) => {
            event.cancelBubble = true;

            const id = node.id();

            if (
                event.evt instanceof MouseEvent &&
                (event.evt.shiftKey || event.evt.metaKey || event.evt.ctrlKey)
            ) {
                this.options.selection.toggle(id);

                return;
            }

            if (!this.options.selection.isSelected(id)) {
                this.options.selection.select([id]);
            }
        });

        node.on('dragstart', () => {
            this.options.document.begin();
        });

        node.on('dragmove', () => {
            this.dragWithSnapping(node);
        });

        node.on('dragend', () => {
            this.clearGuides();
            this.commitNodeTransform(node);
            this.options.document.commit();
        });
    }

    /** Перетаскивание с прилипанием к холсту и соседям. */
    private dragWithSnapping(node: Konva.Node): void {
        const document = this.options.document.document;
        const object = findObject(document, node.id());

        if (object === null) {
            return;
        }

        const others: Bounds[] = document.objects
            .filter((other) => other.id !== object.id)
            .map((other) => ({ x: other.x, y: other.y, width: other.width, height: other.height }));

        const snapped = snapBounds(
            { x: node.x(), y: node.y(), width: object.width, height: object.height },
            document.canvas,
            others,
        );

        node.position({ x: snapped.x, y: snapped.y });
        this.drawGuides(snapped.guides);

        this.options.document.apply((value) =>
            updateObject(value, object.id, { x: snapped.x, y: snapped.y }),
        );
    }

    /** Ввод на сцене: выделение рамкой, панорама, масштаб. */
    private bindStageInput(): void {
        this.stage.on('mousedown touchstart', (event) => {
            if (
                event.target !== this.stage &&
                event.target !== this.background &&
                event.target !== this.border
            ) {
                return;
            }

            const pointer = this.stage.getPointerPosition();

            if (pointer === null) {
                return;
            }

            if (event.evt instanceof MouseEvent && event.evt.button === 1) {
                this.panStart = pointer;

                return;
            }

            this.options.selection.clear();
            this.marqueeStart = this.stagePointerScene();
        });

        this.stage.on('mousemove touchmove', () => {
            const pointer = this.stage.getPointerPosition();

            if (pointer === null) {
                return;
            }

            if (this.panStart !== null) {
                this.panBy(pointer.x - this.panStart.x, pointer.y - this.panStart.y);
                this.panStart = pointer;

                return;
            }

            this.updateMarquee();
        });

        this.stage.on('mouseup touchend', () => {
            this.panStart = null;
            this.pinchDistance = null;
            this.finishMarquee();
        });

        this.stage.on('wheel', (event) => {
            event.evt.preventDefault();

            const pointer = this.stage.getPointerPosition();

            if (pointer === null) {
                return;
            }

            this.applyZoom(event.evt.deltaY < 0 ? WHEEL_ZOOM_STEP : 1 / WHEEL_ZOOM_STEP, pointer);
        });

        this.stage.on('touchmove', (event) => {
            const touches = event.evt.touches;

            if (touches.length !== 2) {
                return;
            }

            event.evt.preventDefault();
            this.marqueeStart = null;
            this.marquee.visible(false);

            const first = this.touchPoint(touches[0]);
            const second = this.touchPoint(touches[1]);

            if (first === null || second === null) {
                return;
            }

            const distance = distanceBetween(first, second);

            if (this.pinchDistance !== null && this.pinchDistance > 0) {
                this.applyZoom(distance / this.pinchDistance, midpointBetween(first, second));
            }

            this.pinchDistance = distance;
        });
    }

    /** Точка касания в координатах рабочей области. */
    private touchPoint(touch: Touch | undefined): Point | null {
        if (touch === undefined) {
            return null;
        }

        const box = this.options.container.getBoundingClientRect();

        return { x: touch.clientX - box.left, y: touch.clientY - box.top };
    }

    /** Указатель в координатах сцены. */
    private stagePointerScene(): Point | null {
        const pointer = this.stage.getPointerPosition();

        if (pointer === null) {
            return null;
        }

        return toScenePoint(pointer, {
            scale: this.options.viewport.scale,
            x: this.options.viewport.offsetX,
            y: this.options.viewport.offsetY,
        });
    }

    private updateMarquee(): void {
        const start = this.marqueeStart;
        const current = this.stagePointerScene();

        if (start === null || current === null) {
            return;
        }

        this.marquee.setAttrs({
            visible: true,
            x: Math.min(start.x, current.x),
            y: Math.min(start.y, current.y),
            width: Math.abs(current.x - start.x),
            height: Math.abs(current.y - start.y),
        });
        this.overlayLayer.batchDraw();
    }

    /** Закончить рамку выделения, выбрав всё, что она задела. */
    private finishMarquee(): void {
        if (this.marqueeStart === null) {
            return;
        }

        const box = {
            x: this.marquee.x(),
            y: this.marquee.y(),
            width: this.marquee.width(),
            height: this.marquee.height(),
        };

        this.marqueeStart = null;
        this.marquee.visible(false);
        this.overlayLayer.batchDraw();

        if (box.width < 2 || box.height < 2) {
            return;
        }

        const selected = this.options.document.document.objects
            .filter((object) => !object.isLocked && object.isVisible && intersects(box, object))
            .map((object) => object.id);

        this.options.selection.select(selected);
    }

    /** Ручки трансформации: изменение сворачивается в свойства объекта. */
    private bindTransformer(): void {
        this.transformer.on('transformstart', () => {
            this.options.document.begin();
        });

        this.transformer.on('transformend', () => {
            for (const node of this.transformer.nodes()) {
                this.commitNodeTransform(node);
            }

            this.options.document.commit();
        });
    }

    /**
     * Свернуть положение и масштаб узла в собственные свойства объекта.
     * Иначе документ копил бы множитель, и экспорт с повторным открытием
     * дали бы разную картинку.
     */
    private commitNodeTransform(node: Konva.Node): void {
        const object = findObject(this.options.document.document, node.id());

        if (object === null) {
            return;
        }

        const changes = this.options.objectTypes
            .get(object.type)
            ?.renderer.transformChanges?.(node, object);
        const reflows = this.reflowsOnResize(node);
        const width = Math.max(
            1,
            Math.round((reflows ? node.width() : object.width) * node.scaleX()),
        );
        const height = Math.max(
            1,
            Math.round((reflows ? node.height() : object.height) * node.scaleY()),
        );

        node.scale({ x: 1, y: 1 });

        this.options.document.apply((value) =>
            updateObject(value, object.id, {
                x: node.x(),
                y: node.y(),
                rotation: node.rotation(),
                width,
                height,
                ...changes,
            }),
        );
    }

    private drawGuides(guides: readonly Guide[]): void {
        this.guideLines.destroyChildren();

        const canvas = this.options.document.document.canvas;

        for (const guide of guides) {
            this.guideLines.add(
                new Konva.Line({
                    points:
                        guide.orientation === 'vertical'
                            ? [guide.position, 0, guide.position, canvas.height]
                            : [0, guide.position, canvas.width, guide.position],
                    stroke: '#ec4899',
                    strokeWidth: 1,
                    strokeScaleEnabled: false,
                    listening: false,
                }),
            );
        }

        this.overlayLayer.batchDraw();
    }

    private clearGuides(): void {
        this.guideLines.destroyChildren();
        this.overlayLayer.batchDraw();
    }
}

/** Пересекается ли рамка выделения с объектом. */
function intersects(box: Bounds, object: Bounds): boolean {
    return (
        box.x < object.x + object.width &&
        box.x + box.width > object.x &&
        box.y < object.y + object.height &&
        box.y + box.height > object.y
    );
}
