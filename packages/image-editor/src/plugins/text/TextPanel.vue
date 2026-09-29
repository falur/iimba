<script setup lang="ts">
import TextPresetPreview from './TextPresetPreview.vue';
import { BASIC_TEXT_PRESETS, TEXT_COMBINATIONS, type TextPreset } from './presets';

const props = defineProps<{ onAdd: (preset: TextPreset) => void }>();
</script>

<template>
    <div class="flex flex-col gap-5 p-3">
        <section class="flex flex-col gap-2" aria-label="Базовые стили текста">
            <h3 class="text-xs font-medium text-muted-foreground">Базовые стили</h3>
            <button
                v-for="preset in BASIC_TEXT_PRESETS"
                :key="preset.id"
                type="button"
                class="rounded-md border border-border bg-background px-3 py-3 text-left transition-colors hover:bg-accent focus-visible:outline-2 focus-visible:outline-ring"
                :class="
                    preset.id === 'heading'
                        ? 'text-2xl font-bold'
                        : preset.id === 'subheading'
                          ? 'text-lg font-semibold'
                          : 'text-sm'
                "
                :aria-label="`Добавить: ${preset.title}`"
                @click="props.onAdd(preset)"
            >
                {{ preset.title }}
            </button>
        </section>

        <section class="flex flex-col gap-2" aria-label="Сочетания текста">
            <h3 class="text-xs font-medium text-muted-foreground">Сочетания текста</h3>
            <p class="text-xs text-muted-foreground">
                Готовое оформление: добавьте и замените слова своими.
            </p>
            <div class="grid grid-cols-2 gap-2">
                <button
                    v-for="preset in TEXT_COMBINATIONS"
                    :key="preset.id"
                    type="button"
                    class="flex min-w-0 flex-col overflow-hidden rounded-md border border-border text-left transition-colors hover:border-primary focus-visible:outline-2 focus-visible:outline-ring"
                    :aria-label="`Добавить сочетание: ${preset.title}`"
                    @click="props.onAdd(preset)"
                >
                    <TextPresetPreview :preset="preset" />
                    <span class="w-full bg-card px-2 py-2 text-xs">{{ preset.title }}</span>
                </button>
            </div>
        </section>

        <p class="text-xs leading-relaxed text-muted-foreground">
            Двойной щелчок — изменить текст. Боковые ручки меняют ширину и переносы строк, угловые —
            размер шрифта. Размер шрифта — в панели свойств слоя. В сочетаниях каждая надпись
            редактируется отдельно.
        </p>
    </div>
</template>
