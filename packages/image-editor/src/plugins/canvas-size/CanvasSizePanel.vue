<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Button } from '../../components/ui/button';
import { useEditorSession } from '../../composables/use-editor-session';
import { updateCanvas } from '../../core/commands';
import type { CanvasPreset } from './presets';
import {
    groupCanvasPresets,
    MIN_CANVAS_SIDE,
    MAX_CANVAS_SIDE,
    normalizeCanvasSide,
} from './presets';

// Размер холста. Объекты остаются на прежних местах сцены: холст меняет рамку
// кадра, а не содержимое.
const props = defineProps<{ presets: readonly CanvasPreset[] }>();

const groups = computed(() => groupCanvasPresets(props.presets));
const session = useEditorSession();
const canvas = computed(() => session.stores.document.document.canvas);

const width = ref(String(canvas.value.width));
const height = ref(String(canvas.value.height));

watch(canvas, (value) => {
    width.value = String(value.width);
    height.value = String(value.height);
});

function applyPreset(preset: CanvasPreset): void {
    session.stores.document.apply((document) =>
        updateCanvas(document, { width: preset.width, height: preset.height }),
    );
}

function applyCustom(): void {
    const next = {
        width: normalizeCanvasSide(width.value, canvas.value.width),
        height: normalizeCanvasSide(height.value, canvas.value.height),
    };

    width.value = String(next.width);
    height.value = String(next.height);

    session.stores.document.apply((document) => updateCanvas(document, next));
}

const isPresetActive = (preset: CanvasPreset): boolean =>
    canvas.value.width === preset.width && canvas.value.height === preset.height;

function setBackground(event: Event): void {
    const background = (event.target as HTMLInputElement).value;
    session.stores.document.apply((document) => updateCanvas(document, { background }));
}
</script>

<template>
    <div class="flex flex-col gap-4 p-3">
        <label class="flex items-center gap-3 text-sm">
            <input
                type="color"
                class="size-9 cursor-pointer rounded border border-border bg-transparent"
                :value="canvas.background"
                aria-label="Цвет фона холста"
                @change="setBackground"
            />
            Цвет холста
            <span class="ml-auto text-xs uppercase text-muted-foreground">{{
                canvas.background
            }}</span>
        </label>
        <div class="flex flex-col gap-2">
            <p class="text-xs font-medium text-muted-foreground">Свой размер</p>
            <div class="flex items-center gap-2">
                <label class="flex flex-1 flex-col gap-1 text-xs text-muted-foreground">
                    Ширина, px
                    <input
                        v-model="width"
                        type="number"
                        inputmode="numeric"
                        :min="MIN_CANVAS_SIDE"
                        :max="MAX_CANVAS_SIDE"
                        class="w-full rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground"
                        @keyup.enter="applyCustom"
                    />
                </label>
                <label class="flex flex-1 flex-col gap-1 text-xs text-muted-foreground">
                    Высота, px
                    <input
                        v-model="height"
                        type="number"
                        inputmode="numeric"
                        :min="MIN_CANVAS_SIDE"
                        :max="MAX_CANVAS_SIDE"
                        class="w-full rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground"
                        @keyup.enter="applyCustom"
                    />
                </label>
            </div>
            <Button size="sm" @click="applyCustom">Применить</Button>
        </div>
        <div class="border-t border-border pt-4">
            <h3 class="mb-3 text-xs font-medium text-muted-foreground">Готовые размеры</h3>
            <div class="flex flex-col gap-5">
                <section
                    v-for="group in groups"
                    :key="group.title"
                    :aria-label="group.title"
                    class="flex flex-col gap-2"
                >
                    <h4 class="text-sm font-semibold">{{ group.title }}</h4>
                    <button
                        v-for="preset in group.presets"
                        :key="preset.id"
                        type="button"
                        :aria-label="`${group.title}: ${preset.title}, ${preset.width} × ${preset.height} px`"
                        :aria-pressed="isPresetActive(preset)"
                        class="flex items-center gap-3 rounded-md border px-3 py-2 text-left transition-colors focus-visible:outline-2 focus-visible:outline-ring"
                        :class="
                            isPresetActive(preset)
                                ? 'border-primary bg-accent'
                                : 'border-border hover:bg-accent/60'
                        "
                        @click="applyPreset(preset)"
                    >
                        <span
                            class="flex size-9 shrink-0 items-center justify-center"
                            aria-hidden="true"
                            ><span
                                class="rounded-sm border border-current bg-muted/60 text-muted-foreground"
                                :style="{
                                    width: `${30 * Math.min(1, preset.width / preset.height)}px`,
                                    height: `${30 * Math.min(1, preset.height / preset.width)}px`,
                                }"
                        /></span>
                        <span class="flex min-w-0 flex-col gap-0.5"
                            ><span class="text-sm">{{ preset.title }}</span
                            ><span class="text-xs tabular-nums text-muted-foreground"
                                >{{ preset.width }} × {{ preset.height }} px</span
                            ></span
                        >
                    </button>
                </section>
            </div>
        </div>
    </div>
</template>
