<script setup lang="ts">
import { ref, watch } from 'vue';
import GenerationSourcePicker from './GenerationSourcePicker.vue';
import type { GalleryAdapter } from '../image/gallery-adapter';
import type { GenerationSourceImage, GenerationStartResult } from './adapter';
import GenerationForm from './GenerationForm.vue';
import GenerationsList from './GenerationsList.vue';
import type { Generation, GenerationImage, GenerationsAdapter } from './adapter';

// Готовые генерации, создание и изменение выбранного изображения.
const props = defineProps<{
    adapter: GenerationsAdapter;
    editAdapter?: GenerationsAdapter;
    galleryAdapter?: GalleryAdapter;
    onTopUp?: () => void;
    editSource?: GenerationSourceImage | null;
    editRuns: Map<string, GenerationStartResult>;
    onEditSource: (source: GenerationSourceImage | null) => void;
    onApplyEdit: (
        generation: Generation,
        image: GenerationImage,
        source?: GenerationSourceImage,
    ) => void;
    pollIntervalMs: number;
    onInsert: (generation: Generation, image: GenerationImage) => void;
}>();

const tab = ref<'mine' | 'create' | 'edit'>(props.editSource ? 'edit' : 'mine');
watch(
    () => props.editSource,
    (source) => {
        if (source) tab.value = 'edit';
    },
);
</script>

<template>
    <div class="flex flex-col">
        <div class="flex border-b border-border" role="tablist" aria-label="Генерации">
            <button
                type="button"
                role="tab"
                :aria-selected="tab === 'mine'"
                :class="[
                    'flex-1 px-3 py-2 text-sm transition-colors',
                    tab === 'mine'
                        ? 'border-b-2 border-primary text-foreground'
                        : 'text-muted-foreground',
                ]"
                @click="tab = 'mine'"
            >
                Мои
            </button>
            <button
                type="button"
                role="tab"
                :aria-selected="tab === 'create'"
                :class="[
                    'flex-1 px-3 py-2 text-sm transition-colors',
                    tab === 'create'
                        ? 'border-b-2 border-primary text-foreground'
                        : 'text-muted-foreground',
                ]"
                @click="tab = 'create'"
            >
                Создать
            </button>
            <button
                v-if="editAdapter"
                type="button"
                role="tab"
                :aria-selected="tab === 'edit'"
                class="flex-1 px-2 py-2 text-sm transition-colors"
                :class="
                    tab === 'edit'
                        ? 'border-b-2 border-primary text-foreground'
                        : 'text-muted-foreground'
                "
                @click="tab = 'edit'"
            >
                Изменение
            </button>
        </div>

        <GenerationsList
            v-if="tab === 'mine'"
            :adapter="props.adapter"
            :on-insert="props.onInsert"
        />
        <GenerationForm
            v-else-if="tab === 'create'"
            :adapter="props.adapter"
            :poll-interval-ms="props.pollIntervalMs"
            :on-insert="props.onInsert"
            :on-top-up="onTopUp"
        />
        <template v-else-if="editAdapter">
            <GenerationSourcePicker
                v-if="!editSource && galleryAdapter"
                :adapter="adapter"
                :gallery-adapter="galleryAdapter"
                @select="onEditSource"
            />
            <GenerationForm
                v-else-if="editSource"
                :key="editSource.url + (editSource.layerId ?? '')"
                :adapter="editAdapter"
                :poll-interval-ms="pollIntervalMs"
                :on-insert="onApplyEdit"
                :on-top-up="onTopUp"
                :source="editSource"
                :previous-start="editRuns.get(editSource.url + (editSource.layerId ?? ''))"
                @started="
                    (result, source) => editRuns.set(source.url + (source.layerId ?? ''), result)
                "
                @clear-source="onEditSource(null)"
            />
        </template>
    </div>
</template>
