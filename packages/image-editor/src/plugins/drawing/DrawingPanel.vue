<script setup lang="ts">
import { Brush, Eraser, Pipette } from '@lucide/vue';
import { useMediaQuery } from '@vueuse/core';
import { computed } from 'vue';
import EffectSlider from '../../components/EffectSlider.vue';
import { useEditorSession } from '../../composables/use-editor-session';
import { findObject } from '../../core/document';
import { objectSettingKeys } from './object-settings';
import DrawingObjectSettings from './DrawingObjectSettings.vue';
import ColorSwatches from './ColorSwatches.vue';
import FillSwatches from './FillSwatches.vue';
import LineStyleSwatches from './LineStyleSwatches.vue';
import type { DrawingSettings } from './settings';
import { visibleSettingKeys } from './settings';
import type { ShapeKind } from './shape-data';
import {
    MAX_GRID_LINES,
    MAX_SHAPE_SIDES,
    MIN_GRID_LINES,
    MIN_SHAPE_SIDES,
    SHAPE_KINDS,
    SHAPE_KIND_LABELS,
} from './shape-data';
import { SHAPE_KIND_ICONS } from './shape-icons';
import { MAX_STROKE_WIDTH, MIN_STROKE_WIDTH } from './stroke-data';
import { BRUSH_TOOL_ID, ERASER_TOOL_ID, EYEDROPPER_TOOL_ID, SHAPE_TOOL_ID } from './tool-ids';

// Вкладка рисования: ряд инструментов, а под ним — настройки выбранного.
// Выбранный инструмент подсвечен, повторный щелчок по нему возвращает холст
// в режим выделения.
const props = defineProps<{ settings: DrawingSettings }>();

const session = useEditorSession();
const tools = session.stores.tools;

// На узком экране панель живёт в нижнем листе и закрывает его при выборе
// инструмента: иначе холст остался бы наполовину закрытым.
const isWideScreen = useMediaQuery('(min-width: 768px) and (pointer: fine)');

const TOOLS = [
    { id: BRUSH_TOOL_ID, title: 'Кисть', icon: Brush },
    { id: ERASER_TOOL_ID, title: 'Ластик', icon: Eraser },
    { id: EYEDROPPER_TOOL_ID, title: 'Пипетка', icon: Pipette },
];

const editingObject = computed(() => {
    if (tools.activeToolId !== null) return false;
    const id = session.stores.selection.singleSelectedId;
    const object = id === null ? null : findObject(session.stores.document.document, id);
    return object !== null && objectSettingKeys(object).length > 0;
});

const shown = computed(() => visibleSettingKeys(tools.activeToolId, props.settings.shapeKind));

function toggle(id: string): void {
    tools.activate(tools.isActive(id) ? null : id);
    closeSheetOnPick(id);
}

/** Выбрать вид фигуры: он же включает инструмент фигур. */
function pickShape(kind: ShapeKind): void {
    const isSame = tools.isActive(SHAPE_TOOL_ID) && props.settings.shapeKind === kind;

    props.settings.shapeKind = kind;
    tools.activate(isSame ? null : SHAPE_TOOL_ID);
    closeSheetOnPick(SHAPE_TOOL_ID);
}

function closeSheetOnPick(id: string): void {
    if (tools.isActive(id) && !isWideScreen.value) {
        session.activePanelTab.value = null;
    }
}

function isShown(key: string): boolean {
    return shown.value.includes(key as never);
}
</script>

<template>
    <div class="flex flex-col gap-5 p-3">
        <DrawingObjectSettings v-if="editingObject" />
        <section class="flex flex-col gap-2" aria-label="Инструменты рисования">
            <h3 class="text-xs font-medium text-muted-foreground">Инструменты</h3>
            <div class="grid grid-cols-3 gap-2">
                <button
                    v-for="tool in TOOLS"
                    :key="tool.id"
                    type="button"
                    :aria-pressed="tools.isActive(tool.id)"
                    :class="[
                        'flex flex-col items-center gap-1 rounded-md border px-2 py-3 text-[11px] transition-colors focus-visible:outline-2 focus-visible:outline-ring',
                        tools.isActive(tool.id)
                            ? 'border-primary bg-accent text-accent-foreground'
                            : 'border-border bg-background hover:bg-accent/60',
                    ]"
                    @click="toggle(tool.id)"
                >
                    <component :is="tool.icon" class="size-5" />
                    <span>{{ tool.title }}</span>
                </button>
            </div>
        </section>

        <section class="flex flex-col gap-2" aria-label="Виды фигур">
            <h3 class="text-xs font-medium text-muted-foreground">Фигуры</h3>
            <div class="grid grid-cols-4 gap-2">
                <button
                    v-for="kind in SHAPE_KINDS"
                    :key="kind"
                    type="button"
                    :title="SHAPE_KIND_LABELS[kind]"
                    :aria-label="SHAPE_KIND_LABELS[kind]"
                    :aria-pressed="
                        tools.isActive(SHAPE_TOOL_ID) && props.settings.shapeKind === kind
                    "
                    :class="[
                        'flex items-center justify-center rounded-md border py-2.5 transition-colors focus-visible:outline-2 focus-visible:outline-ring',
                        tools.isActive(SHAPE_TOOL_ID) && props.settings.shapeKind === kind
                            ? 'border-primary bg-accent text-accent-foreground'
                            : 'border-border bg-background hover:bg-accent/60',
                    ]"
                    @click="pickShape(kind)"
                >
                    <component :is="SHAPE_KIND_ICONS[kind]" class="size-5" />
                </button>
            </div>
        </section>

        <ColorSwatches
            v-if="!editingObject && !isShown('strokeColor')"
            v-model="props.settings.strokeColor"
            label="Текущий цвет"
        />

        <section
            v-if="!editingObject && shown.length > 0"
            class="flex flex-col gap-4"
            aria-label="Настройки инструмента"
        >
            <h3 class="text-xs font-medium text-muted-foreground">Настройки</h3>

            <ColorSwatches
                v-if="isShown('strokeColor')"
                v-model="props.settings.strokeColor"
                label="Цвет обводки"
            />

            <EffectSlider
                v-if="isShown('strokeWidth')"
                v-model="props.settings.strokeWidth"
                label="Толщина"
                :min="MIN_STROKE_WIDTH"
                :max="MAX_STROKE_WIDTH"
            />

            <EffectSlider
                v-if="isShown('transparency')"
                v-model="props.settings.transparency"
                label="Прозрачность"
                :max="100"
            />

            <EffectSlider
                v-if="isShown('softness')"
                v-model="props.settings.softness"
                label="Мягкость края"
                :max="100"
            />

            <EffectSlider
                v-if="isShown('smoothing')"
                v-model="props.settings.smoothing"
                label="Сглаживание руки"
                :max="100"
            />

            <LineStyleSwatches v-if="isShown('lineStyle')" v-model="props.settings.lineStyle" />

            <FillSwatches v-if="isShown('fillColor')" v-model="props.settings.fillColor" />

            <EffectSlider
                v-if="isShown('sides')"
                v-model="props.settings.sides"
                label="Число сторон"
                :min="MIN_SHAPE_SIDES"
                :max="MAX_SHAPE_SIDES"
            />

            <EffectSlider
                v-if="isShown('rays')"
                v-model="props.settings.rays"
                label="Число лучей"
                :min="MIN_SHAPE_SIDES"
                :max="MAX_SHAPE_SIDES"
            />

            <EffectSlider
                v-if="isShown('cornerRadius')"
                v-model="props.settings.cornerRadius"
                label="Скругление углов"
                :max="100"
            />

            <EffectSlider
                v-if="isShown('rows')"
                v-model="props.settings.rows"
                label="Строки"
                :min="MIN_GRID_LINES"
                :max="MAX_GRID_LINES"
            />

            <EffectSlider
                v-if="isShown('columns')"
                v-model="props.settings.columns"
                label="Столбцы"
                :min="MIN_GRID_LINES"
                :max="MAX_GRID_LINES"
            />
        </section>

        <p class="text-xs leading-relaxed text-muted-foreground">
            Нарисованное — обычный слой: его двигают, поворачивают и прячут наравне с картинками и
            надписями. Escape отменяет начатую линию и возвращает режим выделения.
        </p>
    </div>
</template>
