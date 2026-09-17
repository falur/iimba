<script setup lang="ts">
import { ImagePlus } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '../../components/ui/button';
import type { ImageFileRules } from './files';

// Изображение с устройства. Тот же файл кладётся на холст и перетаскиванием:
// это делает сам холст, а панель остаётся вторым, не единственным путём.
const props = defineProps<{ rules: ImageFileRules; onFiles: (files: readonly File[]) => void }>();

const input = ref<HTMLInputElement | null>(null);

function pick(): void {
    input.value?.click();
}

function onChange(event: Event): void {
    const target = event.target as HTMLInputElement;

    props.onFiles([...(target.files ?? [])]);
    target.value = '';
}
</script>

<template>
    <div class="flex flex-col gap-3 p-3">
        <Button size="sm" @click="pick">
            <ImagePlus />
            Выбрать файл
        </Button>

        <p class="text-xs leading-relaxed text-muted-foreground">
            Файл можно и перетащить прямо на холст — он встанет в точку под указателем.
        </p>

        <input
            ref="input"
            type="file"
            class="sr-only"
            :accept="props.rules.acceptedTypes.join(',')"
            multiple
            aria-label="Изображение с устройства"
            @change="onChange"
        />
    </div>
</template>
