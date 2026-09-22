<script setup lang="ts">
import { ref } from 'vue';
import GenerationForm from './GenerationForm.vue';
import GenerationsList from './GenerationsList.vue';
import type { Generation, GenerationImage, GenerationsAdapter } from './adapter';

// Две вкладки: готовые генерации пользователя и форма новой.
const props = defineProps<{
    adapter: GenerationsAdapter;
    pollIntervalMs: number;
    onInsert: (generation: Generation, image: GenerationImage) => void;
}>();

const tab = ref<'mine' | 'create'>('mine');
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
        </div>

        <GenerationsList
            v-if="tab === 'mine'"
            :adapter="props.adapter"
            :on-insert="props.onInsert"
        />
        <GenerationForm
            v-else
            :adapter="props.adapter"
            :poll-interval-ms="props.pollIntervalMs"
            :on-insert="props.onInsert"
        />
    </div>
</template>
