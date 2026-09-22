<script setup lang="ts">
import { Download } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '../../components/ui/button';
import { useEditorSession } from '../../composables/use-editor-session';
import type { ExportFormat, ExportScaleLimits, ExportSettings } from './settings';
import { clampExportQuality, clampExportScale } from './settings';

// Снимок холста: формат, масштаб и качество. Пределы задаёт плагин, а не ядро.
const props = defineProps<{
    settings: ExportSettings;
    formats: readonly ExportFormat[];
    scaleLimits: ExportScaleLimits;
    onDownload: () => void;
}>();

const session = useEditorSession();

const canvas = computed(() => session.stores.document.document.canvas);

const resultSize = computed(() => ({
    width: Math.round(canvas.value.width * props.settings.scale),
    height: Math.round(canvas.value.height * props.settings.scale),
}));

function setFormat(value: string): void {
    props.settings.format = value as ExportFormat;
}

function setScale(value: string): void {
    props.settings.scale = clampExportScale(Number(value), props.scaleLimits);
}

function setQuality(value: string): void {
    props.settings.quality = clampExportQuality(Number(value) / 100);
}
</script>

<template>
    <div class="flex flex-col gap-4 p-3">
        <label class="flex flex-col gap-1 text-xs text-muted-foreground">
            Формат
            <select
                class="rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground"
                :value="props.settings.format"
                @change="setFormat(($event.target as HTMLSelectElement).value)"
            >
                <option v-for="format in props.formats" :key="format" :value="format">
                    {{ format === 'jpeg' ? 'JPEG' : 'PNG' }}
                </option>
            </select>
        </label>

        <label class="flex flex-col gap-1 text-xs text-muted-foreground">
            Масштаб: {{ props.settings.scale }}×
            <input
                type="range"
                :min="props.scaleLimits.min"
                :max="props.scaleLimits.max"
                step="0.25"
                :value="props.settings.scale"
                @input="setScale(($event.target as HTMLInputElement).value)"
            />
        </label>

        <label
            v-if="props.settings.format === 'jpeg'"
            class="flex flex-col gap-1 text-xs text-muted-foreground"
        >
            Качество: {{ Math.round(props.settings.quality * 100) }}%
            <input
                type="range"
                min="10"
                max="100"
                step="5"
                :value="Math.round(props.settings.quality * 100)"
                @input="setQuality(($event.target as HTMLInputElement).value)"
            />
        </label>

        <p class="text-xs tabular-nums text-muted-foreground">
            Файл: {{ resultSize.width }} × {{ resultSize.height }} пикселей
        </p>

        <Button size="sm" @click="props.onDownload()">
            <Download />
            Скачать
        </Button>
    </div>
</template>
