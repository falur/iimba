import {
    routesTouchToViewport,
    routesMouseToViewport,
    touchNavigationFrame,
    type TouchNavigationFrame,
} from '../core/touch-navigation';
import Konva from 'konva';
import { watch } from 'vue';
import { selectByMarquee } from '../core/marquee-selection';
import type { CanvasInput } from '../core/canvas-tools';
import { canvasInputTarget } from '../core/canvas-tools';
import { updateObject } from '../core/commands';
import type { EditorDocument, SceneObject } from '../core/document';
import { findObject } from '../core/document';
import type { SceneObjectTypeRegistry } from '../core/object-types';
import type { Bounds, Guide } from '../core/snapping';
import { snapBounds } from '../core/snapping';
import type { Point, ViewportState } from '../core/viewport';
import { fitToContainer, toScenePoint, zoomAt } from '../core/viewport';
import type { DocumentStore } from '../stores/document-store';
import type { SelectionStore } from '../stores/selection-store';
import type { ToolStore } from '../stores/tool-store';
import type { ViewportStore } from '../stores/viewport-store';

/** Из чего рендерер собирается. */
export interface SceneRendererOptions {
    /** Konva монтирует сцену именно в `div`: иного контейнера он не принимает. */
    container: HTMLDivElement;
    document: DocumentStore;
    selection: SelectionStore;
    viewport: ViewportStore;
    tools: ToolStore;
    objectTypes: SceneObjectTypeRegistry;
    onObjectClick?(object: SceneObject): void;
    onCanvasClick?(): void;
    onSelectionBoundsChange?(bounds: Bounds | null): void;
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

    private readonly selectionOutlines = new Konva.Group({ listening: false });

    private readonly guideLines = new Konva.Group({ listening: false });

    private readonly nodes = new Map<string, Konva.Node>();

    private readonly stopWatchers: (() => void)[] = [];

    private readonly resizeObserver: ResizeObserver;

    /** Начало рамки выделения в координатах сцены; `null` — рамку не тянут. */
    private marqueeStart: Point | null = null;
    private marqueeBase: string[] = [];
    private marqueeClickId: string | null = null;
    private marqueeNode: Konva.Node | null = null;
    private marqueeDragDistance = 0;
    private readonly draggingIds = new Set<string>();

    /** Точка последнего касания при панораме; `null` — холст не двигают. */
    private panStart: Point | null = null;

    /** Ведёт ли инструмент действие прямо сейчас: указатель нажат и не отпущен. */
    private isToolPointerDown = false;

    /**
     * Последняя точка указателя в координатах сцены. Отпускание за пределами
     * холста приходит от окна, где спросить положение уже не у кого.
     */
    private lastToolPoint: Point | null = null;

    private viewportTouchActive = false;
    private touchFrame: TouchNavigationFrame | null = null;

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
        this.overlayLayer.add(
            this.border,
            this.guideLines,
            this.selectionOutlines,
            this.transformer,
            this.marquee,
        );
        this.stage.add(this.contentLayer, this.overlayLayer);
        this.overlayLayer.on('draw', () => {
            const nodes = this.transformer.nodes();
            const node = nodes.length === 1 ? nodes[0] : undefined;
            options.onSelectionBoundsChange?.(
                node && !node.isDragging() && !this.transformer.isTransforming()
                    ? this.transformer.getClientRect({ skipShadow: true })
                    : null,
            );
        });

        this.bindTouchNavigation();
        this.bindMobileMouseNavigation();
        this.bindStageInput();
        this.bindTransformer();
        const ownerWindow = options.container.ownerDocument.defaultView;
        // Отпускание за пределами холста заканчивает и рамку выделения,
        // и действие инструмента: иначе штрих остался бы незакрытым.
        const finishPointer = (event: MouseEvent) => {
            this.finishToolPointer(event);
            this.finishMarquee();
        };
        ownerWindow?.addEventListener('mouseup', finishPointer);
        this.stopWatchers.push(() => ownerWindow?.removeEventListener('mouseup', finishPointer));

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
            // Выбранный инструмент забирает холст себе: выделение снимается,
            // ручки и рамка пропадают, узлы перестают ловить указатель.
            watch(
                () => options.tools.activeToolId,
                (activeToolId) => {
                    this.isToolPointerDown = false;

                    if (
                        activeToolId !== null &&
                        !options.tools.registry.activeTool?.preservesSelection
                    ) {
                        options.selection.clear();
                    }

                    this.contentLayer.listening(activeToolId === null);
                    this.syncSelection();
                },
                { immediate: true },
            ),
            watch(
                () => options.tools.cursor,
                (cursor) => {
                    options.container.style.cursor = cursor;
                },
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
     * Цвет точки холста без служебного слоя: граница холста, ручки и рамка
     * выделения живут отдельным слоем и в пипетку не попадают. Возвращает
     * `null`, когда браузер запретил читать точки холста, — так он поступает
     * с изображением из стороннего источника без разрешения на чтение.
     */
    public pickColor(point: Point): string | null {
        const scale = this.stage.scaleX();
        const canvas = this.contentLayer.getCanvas();
        const ratio = canvas.getPixelRatio();
        const x = Math.round((point.x * scale + this.stage.x()) * ratio);
        const y = Math.round((point.y * scale + this.stage.y()) * ratio);

        try {
            const pixel = this.contentLayer.getContext().getImageData(x, y, 1, 1).data;

            return `#${[pixel[0], pixel[1], pixel[2]]
                .map((channel) => (channel ?? 0).toString(16).padStart(2, '0'))
                .join('')}`;
        } catch {
            return null;
        }
    }

    /**
     * Обработать нажатие клавиши: масштаб и панорама работают и без мыши.
     * Возвращает `true`, если клавиша обработана.
     */
    public handleKey(event: KeyboardEvent): boolean {
        if (this.options.tools.activeToolId !== null) {
            if (event.key === 'Escape') {
                this.isToolPointerDown = false;
            }
            if (this.options.tools.handleKey(event.key)) {
                return true;
            }
        }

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
        this.cancelToolAction();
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
        const touchControls =
            container.ownerDocument.defaultView?.matchMedia('(pointer: coarse), (max-width: 767px)')
                .matches === true;
        this.transformer.anchorSize(touchControls ? 18 : 10);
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

        // Содержимое ограничено холстом; ручки выделения остаются в отдельном слое.
        this.contentLayer.clip({
            x: 0,
            y: 0,
            width: document.canvas.width,
            height: document.canvas.height,
        });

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
                node.getParent()?.destroy();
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
            node.getParent()?.zIndex(index + 1);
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
        const wrapper = new Konva.Group();
        wrapper.add(node as Konva.Shape);
        this.contentLayer.add(wrapper);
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
        const wrapper = node.getParent() as Konva.Group;
        wrapper.clipFunc(
            object.cutouts?.length
                ? (context: Konva.Context) => {
                      const bounds = node.getClientRect({ relativeTo: wrapper });
                      const outer = () =>
                          context.rect(
                              bounds.x - 1,
                              bounds.y - 1,
                              bounds.width + 2,
                              bounds.height + 2,
                          );
                      const transform = node.getTransform();
                      for (const region of object.cutouts ?? []) {
                          context.beginPath();
                          outer();
                          region.forEach((point, index) => {
                              const mapped = transform.point({
                                  x: point.x * Math.max(1, object.width),
                                  y: point.y * Math.max(1, object.height),
                              });
                              if (index === 0) context.moveTo(mapped.x, mapped.y);
                              else context.lineTo(mapped.x, mapped.y);
                          });
                          context.closePath();
                          context.clip('evenodd');
                      }
                      context.beginPath();
                      outer();
                  }
                : undefined,
        );
    }

    /** Привести трансформер к выделению. */
    private syncSelection(): void {
        // Ручки трансформации и рамка выделения при активном инструменте
        // не показываются: холст принадлежит ему целиком.
        if (this.options.tools.activeToolId !== null) {
            this.transformer.nodes([]);
            this.selectionOutlines.destroyChildren();
            this.overlayLayer.batchDraw();

            return;
        }

        const selected = this.options.selection.selectedIds
            .filter((id) => {
                const object = findObject(this.options.document.document, id);
                return object && !object.isLocked && object.isVisible;
            })
            .map((id) => this.nodes.get(id))
            .filter((node): node is Konva.Node => node !== undefined);

        this.transformer.nodes(selected);
        const multiple = selected.length > 1;
        this.transformer.borderEnabled(true);
        this.transformer.resizeEnabled(true);
        this.transformer.rotateEnabled(!multiple);
        this.selectionOutlines.destroyChildren();
        if (multiple) {
            for (const node of selected) {
                const box = node.getClientRect({
                    skipTransform: true,
                    skipShadow: true,
                    skipStroke: true,
                });
                const transform = node.getTransform();
                const corners = [
                    { x: box.x, y: box.y },
                    { x: box.x + box.width, y: box.y },
                    { x: box.x + box.width, y: box.y + box.height },
                    { x: box.x, y: box.y + box.height },
                ].flatMap((point) => {
                    const mapped = transform.point(point);
                    return [mapped.x, mapped.y];
                });
                this.selectionOutlines.add(
                    new Konva.Line({
                        points: corners,
                        closed: true,
                        stroke: '#6366f1',
                        strokeWidth: 1.5,
                        strokeScaleEnabled: false,
                        listening: false,
                    }),
                );
            }
        }
        const hasReflow = selected.some((node) => this.reflowsOnResize(node));
        this.transformer.keepRatio(multiple || hasReflow || this.keepsAspectRatio());
        this.transformer.enabledAnchors(
            multiple
                ? CORNER_ANCHORS
                : hasReflow
                  ? [...CORNER_ANCHORS, 'middle-left', 'middle-right']
                  : this.keepsAspectRatio()
                    ? CORNER_ANCHORS
                    : ALL_ANCHORS,
        );
        this.transformer.flipEnabled(!multiple && !hasReflow);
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
        node.on('click tap', (event) => {
            if (
                this.options.selection.selectedIds.length !== 1 ||
                (event.evt instanceof MouseEvent &&
                    (event.evt.shiftKey || event.evt.metaKey || event.evt.ctrlKey))
            )
                return;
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
                this.marqueeBase = [...this.options.selection.selectedIds];
                this.marqueeClickId = id;
                this.marqueeNode = node;
                this.marqueeDragDistance = node.dragDistance();
                node.dragDistance(Infinity);
                this.marqueeStart = this.stagePointerScene();
                this.marquee.size({ width: 0, height: 0 });
                return;
            }

            if (!this.options.selection.isSelected(id)) {
                this.options.selection.select([id]);
            }
        });

        node.on('dragstart', () => {
            this.draggingIds.add(node.id());
            this.options.document.begin();
        });

        node.on('dragmove', () => {
            this.dragWithSnapping(node);
        });

        node.on('dragend', () => {
            if (this.viewportTouchActive) return;
            this.clearGuides();
            this.commitNodeTransform(node);
            this.draggingIds.delete(node.id());
            if (this.draggingIds.size === 0) this.options.document.commit();
        });
    }

    /** Перетаскивание с прилипанием к холсту и соседям. */
    private dragWithSnapping(node: Konva.Node): void {
        const document = this.options.document.document;
        const object = findObject(document, node.id());

        if (object === null) {
            return;
        }

        if (this.options.selection.selectedIds.length > 1) {
            this.options.document.apply((value) =>
                updateObject(value, object.id, { x: node.x(), y: node.y() }),
            );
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

    /** Захват до Konva не даёт панораме и pinch начинать перемещение слоя. */
    private bindTouchNavigation(): void {
        const container = this.options.container;
        let tapStart: Point | null = null;
        const frameOf = (event: TouchEvent) =>
            touchNavigationFrame(
                Array.from(event.touches)
                    .map((touch) => this.touchPoint(touch))
                    .filter((point): point is Point => point !== null),
            );
        const stop = (event: TouchEvent) => {
            event.preventDefault();
            event.stopImmediatePropagation();
        };
        const cancelObjectGesture = () => {
            this.viewportTouchActive = true;
            this.cancelToolAction();
            for (const node of this.nodes.values()) node.stopDrag();
            this.transformer.stopTransform();
            this.draggingIds.clear();
            this.options.document.cancel();
            this.syncDocument(this.options.document.document);
            this.marqueeStart = null;
            this.marquee.visible(false);
            if (this.marqueeNode) this.marqueeNode.dragDistance(this.marqueeDragDistance);
            this.marqueeNode = null;
            this.panStart = null;
        };
        const start = (event: TouchEvent) => {
            if (
                !this.viewportTouchActive &&
                !routesTouchToViewport(
                    event.touches.length,
                    this.options.viewport.touchMode,
                    this.options.tools.activeToolId !== null,
                )
            )
                return;
            stop(event);
            tapStart = event.touches.length === 1 ? this.touchPoint(event.touches[0]) : null;
            if (!this.viewportTouchActive) cancelObjectGesture();
            this.touchFrame = frameOf(event);
        };
        const move = (event: TouchEvent) => {
            if (!this.viewportTouchActive) return;
            stop(event);
            const next = frameOf(event);
            if (
                tapStart &&
                (!next ||
                    next.count !== 1 ||
                    Math.hypot(next.center.x - tapStart.x, next.center.y - tapStart.y) > 5)
            )
                tapStart = null;
            const previous = this.touchFrame;
            if (next && previous && next.count === previous.count) {
                if (next.count === 2 && previous.distance > 0 && next.distance > 0) {
                    this.applyZoom(next.distance / previous.distance, previous.center);
                }
                this.panBy(next.center.x - previous.center.x, next.center.y - previous.center.y);
            }
            this.touchFrame = next;
        };
        const end = (event: TouchEvent) => {
            if (!this.viewportTouchActive && event.type === 'touchcancel') cancelObjectGesture();
            if (!this.viewportTouchActive) return;
            stop(event);
            this.touchFrame = frameOf(event);
            if (event.touches.length === 0) {
                this.viewportTouchActive = false;
                this.touchFrame = null;
                if (event.type === 'touchend' && tapStart) this.openCanvasSettingsAt(tapStart);
                tapStart = null;
            }
        };
        container.addEventListener('touchstart', start, { capture: true, passive: false });
        container.addEventListener('touchmove', move, { capture: true, passive: false });
        container.addEventListener('touchend', end, { capture: true, passive: false });
        container.addEventListener('touchcancel', end, { capture: true, passive: false });
        this.stopWatchers.push(() => {
            container.removeEventListener('touchstart', start, true);
            container.removeEventListener('touchmove', move, true);
            container.removeEventListener('touchend', end, true);
            container.removeEventListener('touchcancel', end, true);
        });
    }

    /** Мобильный переключатель действует и для мыши в узком окне или на планшете. */
    private bindMobileMouseNavigation(): void {
        const container = this.options.container;
        const ownerWindow = container.ownerDocument.defaultView;
        if (!ownerWindow) return;
        const desktop = ownerWindow.matchMedia('(min-width: 768px) and (pointer: fine)');
        let previous: Point | null = null;
        let tapStart: Point | null = null;
        const shouldPan = (event: MouseEvent) =>
            routesMouseToViewport(
                !desktop.matches,
                event.button,
                this.options.viewport.touchMode,
                this.options.tools.activeToolId !== null,
            );
        const stop = (event: MouseEvent) => {
            event.preventDefault();
            event.stopImmediatePropagation();
        };
        const start = (event: MouseEvent) => {
            if (!shouldPan(event)) return;
            stop(event);
            previous = { x: event.clientX, y: event.clientY };
            tapStart = previous;
        };
        const move = (event: MouseEvent) => {
            if (!previous) return;
            stop(event);
            if (tapStart && Math.hypot(event.clientX - tapStart.x, event.clientY - tapStart.y) > 5)
                tapStart = null;
            this.panBy(event.clientX - previous.x, event.clientY - previous.y);
            previous = { x: event.clientX, y: event.clientY };
        };
        const end = (event: MouseEvent) => {
            if (!previous) return;
            stop(event);
            previous = null;
            if (tapStart) {
                const box = container.getBoundingClientRect();
                this.openCanvasSettingsAt({
                    x: event.clientX - box.left,
                    y: event.clientY - box.top,
                });
                tapStart = null;
            }
        };
        const click = (event: MouseEvent) => {
            if (shouldPan(event)) stop(event);
        };
        const cancel = () => {
            previous = null;
            tapStart = null;
        };
        container.addEventListener('mousedown', start, true);
        container.addEventListener('click', click, true);
        container.addEventListener('dblclick', click, true);
        ownerWindow.addEventListener('mousemove', move, true);
        ownerWindow.addEventListener('mouseup', end, true);
        ownerWindow.addEventListener('blur', cancel);
        this.stopWatchers.push(() => {
            container.removeEventListener('mousedown', start, true);
            container.removeEventListener('click', click, true);
            container.removeEventListener('dblclick', click, true);
            ownerWindow.removeEventListener('mousemove', move, true);
            ownerWindow.removeEventListener('mouseup', end, true);
            ownerWindow.removeEventListener('blur', cancel);
        });
    }

    /** Ввод на сцене: выделение рамкой, панорама, масштаб. */
    private bindStageInput(): void {
        this.stage.on('mousedown touchstart', (event) => {
            if (this.routeToolPointerDown(event.evt)) {
                return;
            }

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

            const additive =
                event.evt instanceof MouseEvent &&
                (event.evt.shiftKey || event.evt.metaKey || event.evt.ctrlKey);
            this.marqueeBase = additive ? [...this.options.selection.selectedIds] : [];
            this.marqueeClickId = null;
            if (!additive) this.options.selection.clear();
            this.marquee.size({ width: 0, height: 0 });
            this.marqueeStart = this.stagePointerScene();
        });

        this.stage.on('mousemove touchmove', (event) => {
            const pointer = this.stage.getPointerPosition();

            if (pointer === null) {
                return;
            }

            if (this.panStart !== null) {
                this.panBy(pointer.x - this.panStart.x, pointer.y - this.panStart.y);
                this.panStart = pointer;

                return;
            }

            if (this.moveToolPointer(event.evt)) {
                return;
            }

            this.updateMarquee();
        });

        this.stage.on('mouseup touchend', (event) => {
            this.panStart = null;
            this.finishToolPointer(event.evt);
            this.finishMarquee();
        });

        this.stage.on('dblclick dbltap', (event) => {
            const point = this.stagePointerScene();

            if (this.options.tools.activeToolId === null || point === null) {
                return;
            }

            this.options.tools.doubleClick({
                point,
                isShiftPressed: isShiftPressed(event.evt),
            });
        });

        this.stage.on('wheel', (event) => {
            event.evt.preventDefault();

            const pointer = this.stage.getPointerPosition();

            if (pointer === null) {
                return;
            }

            this.cancelToolAction();
            this.applyZoom(event.evt.deltaY < 0 ? WHEEL_ZOOM_STEP : 1 / WHEEL_ZOOM_STEP, pointer);
        });
    }

    /**
     * Отдать нажатие выбранному инструменту. Возвращает `true`, когда ввод
     * разобран режимом инструмента и обычному выделению он уже не достанется.
     */
    private routeToolPointerDown(event: MouseEvent | TouchEvent): boolean {
        const tools = this.options.tools;

        if (tools.activeToolId === null) {
            return false;
        }

        const target = canvasInputTarget(describeCanvasInput(event), true);

        if (target === 'viewport') {
            this.cancelToolAction();

            if (event instanceof MouseEvent && event.button === 1) {
                this.panStart = this.stage.getPointerPosition();
            }

            return true;
        }

        if (target !== 'tool') {
            return true;
        }

        const point = this.stagePointerScene();

        if (point === null) {
            return true;
        }

        this.isToolPointerDown = true;
        this.lastToolPoint = point;
        tools.pointerDown({ point, isShiftPressed: isShiftPressed(event) });

        return true;
    }

    /**
     * Отдать движение выбранному инструменту. Движение идёт ему и без нажатия:
     * фигура, которая строится точками, тянется за указателем между щелчками.
     */
    private moveToolPointer(event: MouseEvent | TouchEvent): boolean {
        const tools = this.options.tools;

        if (tools.activeToolId === null) {
            return false;
        }

        if (canvasInputTarget(describeCanvasInput(event), true) === 'viewport') {
            this.cancelToolAction();

            return true;
        }

        const point = this.stagePointerScene();

        if (point === null) {
            return true;
        }

        this.lastToolPoint = point;
        tools.pointerMove({ point, isShiftPressed: isShiftPressed(event) });

        return true;
    }

    /**
     * Закончить действие инструмента отпусканием указателя. Состояние `Shift`
     * берётся из самого отпускания: без него фигура теряла бы равные стороны
     * и кратный угол ровно в тот момент, когда её отпускают.
     */
    private finishToolPointer(event: MouseEvent | TouchEvent): void {
        if (!this.isToolPointerDown) {
            return;
        }

        this.isToolPointerDown = false;

        const point = this.stagePointerScene() ?? this.lastToolPoint;

        if (point === null) {
            this.cancelToolAction();

            return;
        }

        this.options.tools.pointerUp({ point, isShiftPressed: isShiftPressed(event) });
    }

    /** Отменить незавершённое действие инструмента: оно в историю не попадает. */
    private cancelToolAction(): void {
        this.isToolPointerDown = false;
        this.options.tools.cancelAction();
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

    private openCanvasSettingsAt(pointer: Point): void {
        const hit = this.stage.getIntersection(pointer);
        if (hit && hit !== this.background && hit !== this.border) return;
        const viewport = this.options.viewport;
        const point = toScenePoint(pointer, {
            scale: viewport.scale,
            x: viewport.offsetX,
            y: viewport.offsetY,
        });
        const canvas = this.options.document.document.canvas;
        if (point.x < 0 || point.y < 0 || point.x > canvas.width || point.y > canvas.height) return;
        this.options.selection.clear();
        this.options.onCanvasClick?.();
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

        const start = this.marqueeStart;
        this.marqueeStart = null;
        this.marquee.visible(false);
        this.overlayLayer.batchDraw();

        if (this.marqueeNode) {
            this.marqueeNode.dragDistance(this.marqueeDragDistance);
            this.marqueeNode = null;
        }
        const clickId = this.marqueeClickId;
        this.marqueeClickId = null;
        if (box.width < 2 && box.height < 2) {
            if (clickId) this.options.selection.toggle(clickId);
            else if (this.marqueeBase.length === 0) {
                const pointer = this.stage.getPointerPosition();
                if (pointer) this.openCanvasSettingsAt(pointer);
            }
            return;
        }

        const selected = selectByMarquee(this.options.document.document.objects, box, start);

        this.options.selection.select([...new Set([...this.marqueeBase, ...selected])]);
    }

    /** Ручки трансформации: изменение сворачивается в свойства объекта. */
    private bindTransformer(): void {
        this.transformer.on('transformstart', () => {
            this.selectionOutlines.destroyChildren();
            this.options.document.begin();
        });

        this.transformer.on('transformend', () => {
            if (this.viewportTouchActive) return;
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

/**
 * Ввод браузера в том виде, в каком его понимает ядро: кнопка мыши либо число
 * касаний. Перо и одиночное касание приходят сюда левой кнопкой.
 */
function describeCanvasInput(event: MouseEvent | TouchEvent): CanvasInput {
    if ('touches' in event) {
        return { touches: event.touches.length };
    }

    return { button: event.button };
}

function isShiftPressed(event: MouseEvent | TouchEvent): boolean {
    return event.shiftKey === true;
}
