<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Circle, Lasso, RectangleHorizontal, RotateCw, Scissors, X } from '@lucide/vue';
import { useEditorSession } from '../composables/use-editor-session';
import {
    cutoutOutline,
    localCutout,
    rotateCutout,
    usableCutout,
    type CutoutShape,
} from '../core/cutout';
import { findObject, type SceneObject } from '../core/document';
import { updateObject } from '../core/commands';
import type { Point } from '../core/viewport';
import TooltipButton from './TooltipButton.vue';
import { Button } from './ui/button';

const session = useEditorSession();
const toolId = 'layer-cutout';
const active = computed(() => session.stores.tools.activeToolId === toolId);
const shape = ref<CutoutShape>('rectangle');
const points = ref<Point[]>([]);
const dragging = ref(false);
const rotating = ref(false);
const translating = ref(false);
const overlay = ref<SVGSVGElement | null>(null);
const pivot = ref<Point | null>(null);
const angle = ref(0);
const halfHeight = ref(0);
const ready = computed(
    () => !dragging.value && !rotating.value && !translating.value && usableCutout(points.value),
);
let translationDrag: {
    pointerId: number;
    element: SVGPolygonElement;
    points: Point[];
    center: Point;
    clientX: number;
    clientY: number;
    scale: number;
} | null = null;
let rotationDrag: {
    pointerId: number;
    element: HTMLElement;
    points: Point[];
    angle: number;
    pointerAngle: number;
    center: Point;
} | null = null;
let start: Point | null = null;
let target: SceneObject | null = null;
let unregister: (() => void) | undefined;

function clear(): void {
    if (translationDrag) endTranslation(translationDrag.pointerId, true);
    if (rotationDrag) endRotation(rotationDrag.pointerId, true);
    start = null;
    target = null;
    points.value = [];
    dragging.value = false;
    pivot.value = null;
    angle.value = 0;
}

function startTranslation(event: PointerEvent): void {
    if (!ready.value || !pivot.value || event.button !== 0 || !event.isPrimary) return;
    const element = event.currentTarget as SVGPolygonElement;
    translationDrag = {
        pointerId: event.pointerId,
        element,
        points: [...points.value],
        center: pivot.value,
        clientX: event.clientX,
        clientY: event.clientY,
        scale: session.stores.viewport.scale,
    };
    translating.value = true;
    element.setPointerCapture(event.pointerId);
}
function moveTranslation(event: PointerEvent): void {
    const drag = translationDrag;
    if (!drag || event.pointerId !== drag.pointerId) return;
    const dx = (event.clientX - drag.clientX) / drag.scale;
    const dy = (event.clientY - drag.clientY) / drag.scale;
    points.value = drag.points.map((point) => ({ x: point.x + dx, y: point.y + dy }));
    pivot.value = { x: drag.center.x + dx, y: drag.center.y + dy };
}
function endTranslation(pointerId: number, cancelled = false): void {
    const drag = translationDrag;
    if (!drag || pointerId !== drag.pointerId) return;
    translationDrag = null;
    if (cancelled) {
        points.value = drag.points;
        pivot.value = drag.center;
    }
    translating.value = false;
    if (drag.element.hasPointerCapture(pointerId)) drag.element.releasePointerCapture(pointerId);
}

function pointerAngle(event: PointerEvent, center: Point): number {
    const box = overlay.value!.getBoundingClientRect();
    const viewport = session.stores.viewport;
    return Math.atan2(
        event.clientY - box.top - center.y * viewport.scale - viewport.offsetY,
        event.clientX - box.left - center.x * viewport.scale - viewport.offsetX,
    );
}
function startRotation(event: PointerEvent): void {
    if (!ready.value || !pivot.value || !overlay.value || event.button !== 0 || !event.isPrimary)
        return;
    const element = event.currentTarget as HTMLElement;
    rotationDrag = {
        pointerId: event.pointerId,
        element,
        points: [...points.value],
        angle: angle.value,
        pointerAngle: pointerAngle(event, pivot.value),
        center: pivot.value,
    };
    rotating.value = true;
    element.setPointerCapture(event.pointerId);
}
function moveRotation(event: PointerEvent): void {
    const drag = rotationDrag;
    if (!drag || event.pointerId !== drag.pointerId || !overlay.value) return;
    let next = drag.angle + pointerAngle(event, drag.center) - drag.pointerAngle;
    if (event.shiftKey) next = (Math.round(next / (Math.PI / 12)) * Math.PI) / 12;
    points.value = rotateCutout(drag.points, drag.center, next - drag.angle);
    angle.value = next;
}
function endRotation(pointerId: number, cancelled = false): void {
    const drag = rotationDrag;
    if (!drag || pointerId !== drag.pointerId) return;
    rotationDrag = null;
    if (cancelled) {
        points.value = drag.points;
        angle.value = drag.angle;
    }
    rotating.value = false;
    if (drag.element.hasPointerCapture(pointerId)) drag.element.releasePointerCapture(pointerId);
}
function rotateWithKey(event: KeyboardEvent): void {
    if (!pivot.value || !ready.value || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
    event.preventDefault();
    event.stopPropagation();
    const delta =
        ((event.key === 'ArrowLeft' ? -1 : 1) * (event.shiftKey ? 15 : 5) * Math.PI) / 180;
    points.value = rotateCutout(points.value, pivot.value, delta);
    angle.value += delta;
}
const rotationHandle = computed(() => {
    if (!pivot.value) return null;
    const viewport = session.stores.viewport;
    const x = pivot.value.x * viewport.scale + viewport.offsetX;
    const y = pivot.value.y * viewport.scale + viewport.offsetY;
    const radius = halfHeight.value * viewport.scale;
    return {
        anchorX: x + Math.sin(angle.value) * radius,
        anchorY: y - Math.cos(angle.value) * radius,
        x: Math.max(
            18,
            Math.min(viewport.containerWidth - 18, x + Math.sin(angle.value) * (radius + 36)),
        ),
        y: Math.max(
            18,
            Math.min(viewport.containerHeight - 18, y - Math.cos(angle.value) * (radius + 36)),
        ),
    };
});
function finish(): void {
    session.stores.tools.activate(null);
}
function changeShape(value: CutoutShape): void {
    clear();
    shape.value = value;
}
function removeRegion(): void {
    if (!ready.value || !target) return;
    const current = findObject(session.stores.document.document, target.id);
    if (current !== target || current.isLocked || !current.isVisible) {
        clear();
        return;
    }
    const region = localCutout(current, points.value);
    session.stores.document.apply((document) =>
        updateObject(document, current.id, {
            cutouts: [...(current.cutouts ?? []), region],
        }),
    );
    clear();
}
function move(point: Point, square: boolean): void {
    if (!start) return;
    if (shape.value === 'lasso') {
        const last = points.value.at(-1);
        if (
            !last ||
            Math.hypot(point.x - last.x, point.y - last.y) >= 2 / session.stores.viewport.scale
        ) {
            if (points.value.length >= 2048)
                points.value = points.value.filter((_, index) => index % 2 === 0);
            points.value = [...points.value, point];
        }
    } else points.value = cutoutOutline(shape.value, start, point, square);
}

onMounted(() => {
    unregister = session.stores.tools.register({
        id: toolId,
        preservesSelection: true,
        cursor: 'crosshair',
        pointerDown({ point }) {
            const id = session.stores.selection.singleSelectedId;
            const object = id ? findObject(session.stores.document.document, id) : null;
            if (!object || object.isLocked || !object.isVisible) return;
            clear();
            target = object;
            start = point;
            points.value = [point];
            dragging.value = true;
        },
        pointerMove({ point, isShiftPressed }) {
            move(point, isShiftPressed);
        },
        pointerUp({ point, isShiftPressed }) {
            move(point, isShiftPressed);
            start = null;
            dragging.value = false;
            if (usableCutout(points.value)) {
                const xs = points.value.map((point) => point.x);
                const ys = points.value.map((point) => point.y);
                pivot.value = {
                    x: (Math.min(...xs) + Math.max(...xs)) / 2,
                    y: (Math.min(...ys) + Math.max(...ys)) / 2,
                };
                halfHeight.value = (Math.max(...ys) - Math.min(...ys)) / 2;
            }
        },
        cancel: clear,
        handleKey(key) {
            if (key !== 'Delete' && key !== 'Backspace' && key !== 'Enter') return false;
            removeRegion();
            return true;
        },
    });
});
onBeforeUnmount(() => {
    clear();
    unregister?.();
});
watch(
    () => session.stores.selection.singleSelectedId,
    () => {
        if (active.value) finish();
    },
);
watch(
    () => session.stores.document.document,
    () => {
        if (active.value) clear();
    },
);
const outline = computed(() => {
    const viewport = session.stores.viewport;
    return points.value
        .map(
            (point) =>
                `${point.x * viewport.scale + viewport.offsetX},${point.y * viewport.scale + viewport.offsetY}`,
        )
        .join(' ');
});
</script>

<template>
    <template v-if="active">
        <svg
            ref="overlay"
            class="pointer-events-none absolute inset-0 size-full overflow-hidden"
            aria-hidden="true"
        >
            <polygon
                v-if="points.length > 1"
                :points="outline"
                fill="rgba(239,68,68,.15)"
                fill-rule="evenodd"
                stroke="white"
                stroke-width="3"
                class="touch-none"
                :style="{
                    pointerEvents: pivot && !dragging && !rotating ? 'all' : 'none',
                    cursor: translating ? 'grabbing' : 'grab',
                }"
                @pointerdown.stop.prevent="startTranslation"
                @pointermove.stop="moveTranslation"
                @pointerup.stop="
                    moveTranslation($event);
                    endTranslation($event.pointerId);
                "
                @pointercancel.stop="endTranslation($event.pointerId, true)"
                @lostpointercapture="endTranslation($event.pointerId, true)"
                @click.stop
            />
            <polygon
                v-if="points.length > 1"
                :points="outline"
                fill="none"
                stroke="#ef4444"
                stroke-width="1.5"
                stroke-dasharray="6 4"
            />
            <line
                v-if="rotationHandle"
                :x1="rotationHandle.anchorX"
                :y1="rotationHandle.anchorY"
                :x2="rotationHandle.x"
                :y2="rotationHandle.y"
                stroke="#6366f1"
                stroke-width="1.5"
            />
        </svg>
        <button
            v-if="rotationHandle"
            type="button"
            aria-label="Повернуть выделенную область"
            title="Повернуть выделение. Shift — шаг 15°"
            class="absolute z-10 flex size-9 -translate-x-1/2 -translate-y-1/2 touch-none items-center justify-center rounded-full border-2 border-indigo-500 bg-white text-indigo-600 shadow-sm focus-visible:outline-2 focus-visible:outline-indigo-500"
            :style="{ left: `${rotationHandle.x}px`, top: `${rotationHandle.y}px` }"
            @pointerdown.stop.prevent="startRotation"
            @pointermove.stop="moveRotation"
            @pointerup.stop="
                moveRotation($event);
                endRotation($event.pointerId);
            "
            @pointercancel.stop="endRotation($event.pointerId, true)"
            @lostpointercapture="endRotation($event.pointerId, true)"
            @keydown="rotateWithKey"
            @click.stop
        >
            <RotateCw class="size-5" />
        </button>
        <div
            class="absolute inset-x-2 top-2 z-20 mx-auto flex w-fit max-w-full flex-col gap-1 rounded-xl border border-border bg-card p-2 shadow-md"
            @pointerdown.stop
        >
            <div
                class="flex items-center justify-center gap-1 [&_button]:min-h-9 [&_button]:min-w-9"
                role="toolbar"
                aria-label="Удаление области слоя"
            >
                <TooltipButton
                    title="Прямоугольное выделение"
                    :aria-pressed="shape === 'rectangle'"
                    :variant="shape === 'rectangle' ? 'secondary' : 'ghost'"
                    @click="changeShape('rectangle')"
                    ><RectangleHorizontal
                /></TooltipButton>
                <TooltipButton
                    title="Овальное выделение"
                    :aria-pressed="shape === 'ellipse'"
                    :variant="shape === 'ellipse' ? 'secondary' : 'ghost'"
                    @click="changeShape('ellipse')"
                    ><Circle
                /></TooltipButton>
                <TooltipButton
                    title="Свободное выделение"
                    :aria-pressed="shape === 'lasso'"
                    :variant="shape === 'lasso' ? 'secondary' : 'ghost'"
                    @click="changeShape('lasso')"
                    ><Lasso
                /></TooltipButton>
                <Button
                    size="sm"
                    variant="destructive"
                    aria-label="Удалить область"
                    :disabled="!ready"
                    @click="removeRegion"
                    ><Scissors />Удалить</Button
                >
                <TooltipButton title="Завершить удаление области" @click="finish"
                    ><X
                /></TooltipButton>
            </div>
            <p class="max-w-80 text-center text-xs text-muted-foreground">
                {{
                    pivot
                        ? 'Тяните внутри выделения, чтобы переместить его.'
                        : 'Обведите область на выбранном слое.'
                }}<span class="hidden md:inline"> Shift — круг или квадрат.</span>
            </p>
        </div>
    </template>
</template>
