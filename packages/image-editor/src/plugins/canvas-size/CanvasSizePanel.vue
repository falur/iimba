<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Button } from '../../components/ui/button';
import { useEditorSession } from '../../composables/use-editor-session';
import { updateCanvas } from '../../core/commands';
import type { CanvasPreset } from './presets';
import { normalizeCanvasSide } from './presets';

// Размер холста. Объекты остаются на прежних местах сцены: холст меняет рамку
// кадра, а не содержимое.
const props = defineProps<{ presets: readonly CanvasPreset[] }>();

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
</script>

<template>
    <div class="flex flex-col gap-4 p-3">
        <div class="flex flex-col gap-1.5">
            <p class="text-xs font-medium text-muted-foreground">Готовые размеры</p>
            <button
                v-for="preset in props.presets"
                :key="preset.id"
                type="button"
                :aria-pressed="isPresetActive(preset)"
                :class="[
                    'flex items-center justify-between rounded-md border px-3 py-2 text-left text-sm transition-colors',
                    isPresetActive(preset)
                        ? 'border-primary bg-accent'
                        : 'border-border hover:bg-accent/60',
                ]"
                @click="applyPreset(preset)"
            >
                <span>{{ preset.title }}</span>
                <span class="text-xs tabular-nums text-muted-foreground">
                    {{ preset.width }} × {{ preset.height }}
                </span>
            </button>
        </div>

        <div class="flex flex-col gap-2">
            <p class="text-xs font-medium text-muted-foreground">Свой размер</p>
            <div class="flex items-center gap-2">
                <label class="flex flex-1 flex-col gap-1 text-xs text-muted-foreground">
                    Ширина
                    <input
                        v-model="width"
                        type="number"
                        inputmode="numeric"
                        class="w-full rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground"
                        @keyup.enter="applyCustom"
                    />
                </label>
                <label class="flex flex-1 flex-col gap-1 text-xs text-muted-foreground">
                    Высота
                    <input
                        v-model="height"
                        type="number"
                        inputmode="numeric"
                        class="w-full rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground"
                        @keyup.enter="applyCustom"
                    />
                </label>
            </div>
            <Button size="sm" @click="applyCustom">Применить</Button>
        </div>
    </div>
</template>
