<script setup lang="ts">
import { computed } from 'vue';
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

// Тулбар выделенного штриха или фигуры: те же свойства обводки, заливки
// и стиля линии, что и в панели вкладки, — оба места меняют одно и то же.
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

    if (object === null) {
        return;
    }

    session.stores.document.apply((document) =>
        updateObject(document, object.id, changeObjectSetting(object, key, next)),
    );
}
</script>

<template>
    <div v-if="keys.length > 0" class="flex min-w-0 items-center gap-3 overflow-x-auto">
        <span class="shrink-0 text-sm text-muted-foreground">Рисунок</span>

        <div v-if="isShown('strokeColor')" class="shrink-0">
            <ColorSwatches
                compact
                label="Обводка"
                :model-value="colorValue('strokeColor')"
                @update:model-value="change('strokeColor', $event)"
            />
        </div>

        <label v-if="isShown('strokeWidth')" class="flex shrink-0 items-center gap-2 text-xs">
            <span>Толщина</span>
            <input
                type="number"
                class="w-16 rounded border border-border bg-background px-2 py-1 text-sm tabular-nums"
                aria-label="Толщина"
                :min="MIN_STROKE_WIDTH"
                :max="MAX_STROKE_WIDTH"
                :value="numberValue('strokeWidth')"
                @change="change('strokeWidth', Number(($event.target as HTMLInputElement).value))"
            />
        </label>

        <label v-if="isShown('transparency')" class="flex shrink-0 items-center gap-2 text-xs">
            <span>Прозрачность</span>
            <input
                type="range"
                class="w-24 accent-primary"
                aria-label="Прозрачность"
                min="0"
                max="100"
                :value="numberValue('transparency')"
                @input="change('transparency', Number(($event.target as HTMLInputElement).value))"
            />
        </label>

        <label v-if="isShown('softness')" class="flex shrink-0 items-center gap-2 text-xs">
            <span>Мягкость</span>
            <input
                type="range"
                class="w-24 accent-primary"
                aria-label="Мягкость края"
                min="0"
                max="100"
                :value="numberValue('softness')"
                @input="change('softness', Number(($event.target as HTMLInputElement).value))"
            />
        </label>

        <div v-if="isShown('lineStyle')" class="shrink-0">
            <LineStyleSwatches
                compact
                :model-value="lineStyleValue()"
                @update:model-value="change('lineStyle', $event)"
            />
        </div>

        <div v-if="isShown('fillColor')" class="shrink-0">
            <FillSwatches
                compact
                :model-value="fillValue()"
                @update:model-value="change('fillColor', $event)"
            />
        </div>

        <label v-if="isShown('sides')" class="flex shrink-0 items-center gap-2 text-xs">
            <span>Стороны</span>
            <input
                type="number"
                class="w-16 rounded border border-border bg-background px-2 py-1 text-sm tabular-nums"
                aria-label="Число сторон"
                :min="MIN_SHAPE_SIDES"
                :max="MAX_SHAPE_SIDES"
                :value="numberValue('sides')"
                @change="change('sides', Number(($event.target as HTMLInputElement).value))"
            />
        </label>

        <label v-if="isShown('rays')" class="flex shrink-0 items-center gap-2 text-xs">
            <span>Лучи</span>
            <input
                type="number"
                class="w-16 rounded border border-border bg-background px-2 py-1 text-sm tabular-nums"
                aria-label="Число лучей"
                :min="MIN_SHAPE_SIDES"
                :max="MAX_SHAPE_SIDES"
                :value="numberValue('rays')"
                @change="change('rays', Number(($event.target as HTMLInputElement).value))"
            />
        </label>

        <label v-if="isShown('cornerRadius')" class="flex shrink-0 items-center gap-2 text-xs">
            <span>Скругление</span>
            <input
                type="range"
                class="w-24 accent-primary"
                aria-label="Скругление углов"
                min="0"
                max="100"
                :value="numberValue('cornerRadius')"
                @input="change('cornerRadius', Number(($event.target as HTMLInputElement).value))"
            />
        </label>

        <label v-if="isShown('rows')" class="flex shrink-0 items-center gap-2 text-xs">
            <span>Строки</span>
            <input
                type="number"
                class="w-16 rounded border border-border bg-background px-2 py-1 text-sm tabular-nums"
                aria-label="Строки сетки"
                :min="MIN_GRID_LINES"
                :max="MAX_GRID_LINES"
                :value="numberValue('rows')"
                @change="change('rows', Number(($event.target as HTMLInputElement).value))"
            />
        </label>

        <label v-if="isShown('columns')" class="flex shrink-0 items-center gap-2 text-xs">
            <span>Столбцы</span>
            <input
                type="number"
                class="w-16 rounded border border-border bg-background px-2 py-1 text-sm tabular-nums"
                aria-label="Столбцы сетки"
                :min="MIN_GRID_LINES"
                :max="MAX_GRID_LINES"
                :value="numberValue('columns')"
                @change="change('columns', Number(($event.target as HTMLInputElement).value))"
            />
        </label>
    </div>
</template>
