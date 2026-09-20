<script setup lang="ts">
import { computed, onBeforeUnmount, watch } from 'vue';
import { useEditorSession } from '../../composables/use-editor-session';
import { updateObject } from '../../core/commands';
import { findObject } from '../../core/document';
import ColorSwatches from './ColorSwatches.vue';
import FillSwatches from './FillSwatches.vue';
import LineStyleSwatches from './LineStyleSwatches.vue';
import type { DrawingSettingValue } from './object-settings';
import { changeObjectSetting, objectSettingKeys, readObjectSetting } from './object-settings';
import type { DrawingSettingKey } from './settings';
import type { LineStyle } from './line-style';
import { MAX_GRID_LINES, MAX_SHAPE_SIDES, MIN_GRID_LINES, MIN_SHAPE_SIDES } from './shape-data';
import { MAX_STROKE_WIDTH, MIN_STROKE_WIDTH } from './stroke-data';

// Настройки выбранного рисунка в левой панели.
const session = useEditorSession();

const selected = computed(() => {
    const id = session.stores.selection.singleSelectedId;

    return id === null ? null : findObject(session.stores.document.document, id);
});

const keys = computed(() => (selected.value === null ? [] : objectSettingKeys(selected.value)));

function isShown(key: DrawingSettingKey): boolean {
    return keys.value.includes(key);
}

function value(key: DrawingSettingKey): DrawingSettingValue {
    return selected.value === null ? null : readObjectSetting(selected.value, key);
}

function numberValue(key: DrawingSettingKey): number {
    const current = value(key);

    return typeof current === 'number' ? current : 0;
}

function colorValue(key: DrawingSettingKey): string {
    const current = value(key);

    return typeof current === 'string' ? current : '#000000';
}

function lineStyleValue(): LineStyle {
    const current = value('lineStyle');

    return typeof current === 'string' ? (current as LineStyle) : 'solid';
}

function fillValue(): string | null {
    const current = value('fillColor');

    return typeof current === 'string' ? current : null;
}

function change(key: DrawingSettingKey, next: DrawingSettingValue): void {
    const object = selected.value;

    // Правка, ничего не меняющая, шага истории не занимает: зажатое в предел
    // значение часто равно прежнему.
    if (object === null || readObjectSetting(object, key) === next) {
        return;
    }

    session.stores.document.apply((document) =>
        updateObject(document, object.id, changeObjectSetting(object, key, next)),
    );
}

/**
 * Значение из числового поля. Пределы `min` и `max` браузер применяет
 * к стрелкам и проверке формы, а набранное руками число отдаёт как есть,
 * поэтому поле зажимает его само и показывает зажатым.
 */
function changeNumber(key: DrawingSettingKey, event: Event): void {
    const input = event.target as HTMLInputElement;
    const next = Math.min(Number(input.max), Math.max(Number(input.min), Number(input.value)));

    input.value = String(next);
    change(key, next);
}

// Ползунок и поле своего цвета шлют десятки промежуточных значений за одно
// движение. Без транзакции каждое стало бы отдельным шагом истории и вытеснило
// бы из неё всё, что пользователь делал раньше, поэтому правка открывается
// нажатием и закрывается отпусканием — как у прозрачности слоя.
let isAdjusting = false;

function startAdjusting(): void {
    if (!isAdjusting) {
        session.stores.document.begin();
        isAdjusting = true;
    }
}

function endAdjusting(): void {
    if (isAdjusting) {
        session.stores.document.commit();
        isAdjusting = false;
    }
}

watch(() => session.stores.selection.singleSelectedId, endAdjusting);
onBeforeUnmount(endAdjusting);
</script>

<template>
    <div
        v-if="keys.length > 0"
        class="flex min-w-0 flex-col gap-4"
        aria-label="Настройки выбранного рисунка"
    >
        <span class="shrink-0 text-sm text-muted-foreground">Настройки рисунка</span>

        <div v-if="isShown('strokeColor')" class="shrink-0">
            <ColorSwatches
                label="Обводка"
                :model-value="colorValue('strokeColor')"
                @start="startAdjusting"
                @update:model-value="change('strokeColor', $event)"
                @end="endAdjusting"
            />
        </div>

        <label
            v-if="isShown('strokeWidth')"
            class="flex items-center justify-between gap-2 text-xs"
        >
            <span>Толщина</span>
            <input
                type="number"
                class="w-16 rounded border border-border bg-background px-2 py-1 text-sm tabular-nums"
                aria-label="Толщина"
                :min="MIN_STROKE_WIDTH"
                :max="MAX_STROKE_WIDTH"
                :value="numberValue('strokeWidth')"
                @change="changeNumber('strokeWidth', $event)"
            />
        </label>

        <label
            v-if="isShown('transparency')"
            class="flex items-center justify-between gap-2 text-xs"
        >
            <span>Прозрачность</span>
            <input
                type="range"
                class="w-24 accent-primary"
                aria-label="Прозрачность"
                min="0"
                max="100"
                :value="numberValue('transparency')"
                @pointerdown="startAdjusting"
                @input="change('transparency', Number(($event.target as HTMLInputElement).value))"
                @change="endAdjusting"
                @pointercancel="endAdjusting"
                @blur="endAdjusting"
            />
        </label>

        <label v-if="isShown('softness')" class="flex items-center justify-between gap-2 text-xs">
            <span>Мягкость</span>
            <input
                type="range"
                class="w-24 accent-primary"
                aria-label="Мягкость края"
                min="0"
                max="100"
                :value="numberValue('softness')"
                @pointerdown="startAdjusting"
                @input="change('softness', Number(($event.target as HTMLInputElement).value))"
                @change="endAdjusting"
                @pointercancel="endAdjusting"
                @blur="endAdjusting"
            />
        </label>

        <div v-if="isShown('lineStyle')" class="shrink-0">
            <LineStyleSwatches
                :model-value="lineStyleValue()"
                @update:model-value="change('lineStyle', $event)"
            />
        </div>

        <div v-if="isShown('fillColor')" class="shrink-0">
            <FillSwatches
                :model-value="fillValue()"
                @start="startAdjusting"
                @update:model-value="change('fillColor', $event)"
                @end="endAdjusting"
            />
        </div>

        <label v-if="isShown('sides')" class="flex items-center justify-between gap-2 text-xs">
            <span>Стороны</span>
            <input
                type="number"
                class="w-16 rounded border border-border bg-background px-2 py-1 text-sm tabular-nums"
                aria-label="Число сторон"
                :min="MIN_SHAPE_SIDES"
                :max="MAX_SHAPE_SIDES"
                :value="numberValue('sides')"
                @change="changeNumber('sides', $event)"
            />
        </label>

        <label v-if="isShown('rays')" class="flex items-center justify-between gap-2 text-xs">
            <span>Лучи</span>
            <input
                type="number"
                class="w-16 rounded border border-border bg-background px-2 py-1 text-sm tabular-nums"
                aria-label="Число лучей"
                :min="MIN_SHAPE_SIDES"
                :max="MAX_SHAPE_SIDES"
                :value="numberValue('rays')"
                @change="changeNumber('rays', $event)"
            />
        </label>

        <label
            v-if="isShown('cornerRadius')"
            class="flex items-center justify-between gap-2 text-xs"
        >
            <span>Скругление</span>
            <input
                type="range"
                class="w-24 accent-primary"
                aria-label="Скругление углов"
                min="0"
                max="100"
                :value="numberValue('cornerRadius')"
                @pointerdown="startAdjusting"
                @input="change('cornerRadius', Number(($event.target as HTMLInputElement).value))"
                @change="endAdjusting"
                @pointercancel="endAdjusting"
                @blur="endAdjusting"
            />
        </label>

        <label v-if="isShown('rows')" class="flex items-center justify-between gap-2 text-xs">
            <span>Строки</span>
            <input
                type="number"
                class="w-16 rounded border border-border bg-background px-2 py-1 text-sm tabular-nums"
                aria-label="Строки сетки"
                :min="MIN_GRID_LINES"
                :max="MAX_GRID_LINES"
                :value="numberValue('rows')"
                @change="changeNumber('rows', $event)"
            />
        </label>

        <label v-if="isShown('columns')" class="flex items-center justify-between gap-2 text-xs">
            <span>Столбцы</span>
            <input
                type="number"
                class="w-16 rounded border border-border bg-background px-2 py-1 text-sm tabular-nums"
                aria-label="Столбцы сетки"
                :min="MIN_GRID_LINES"
                :max="MAX_GRID_LINES"
                :value="numberValue('columns')"
                @change="changeNumber('columns', $event)"
            />
        </label>
    </div>
</template>
