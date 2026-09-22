<script setup lang="ts">
import { Ban } from '@lucide/vue';
import ColorSwatches from './ColorSwatches.vue';

// Заливка отличается от обводки одним: её может не быть вовсе, и «без заливки»
// — такой же выбор, как цвет. В тулбаре свойство встаёт в строку наравне
// с соседями.
const props = withDefaults(defineProps<{ modelValue: string | null; compact?: boolean }>(), {
    compact: false,
});
const emit = defineEmits<{
    'update:modelValue': [value: string | null];
    start: [];
    end: [];
}>();

const DEFAULT_FILL = '#ffffff';
</script>

<template>
    <div :class="props.compact ? 'flex items-center gap-2' : 'flex flex-col gap-2'">
        <div
            :class="
                props.compact
                    ? 'flex shrink-0 items-center gap-2 text-xs'
                    : 'flex items-center justify-between text-xs'
            "
        >
            <span>Заливка</span>
            <button
                type="button"
                class="flex items-center gap-1 rounded-md border px-2 py-1 transition-colors focus-visible:outline-2 focus-visible:outline-ring"
                :class="
                    props.modelValue === null
                        ? 'border-primary bg-accent text-accent-foreground'
                        : 'border-border bg-background hover:bg-accent/60'
                "
                :title="props.modelValue === null ? 'Добавить заливку' : 'Убрать заливку'"
                :aria-label="'Без заливки'"
                :aria-pressed="props.modelValue === null"
                @click="emit('update:modelValue', props.modelValue === null ? DEFAULT_FILL : null)"
            >
                <Ban class="size-3.5" />
                <span v-if="!props.compact">Без заливки</span>
            </button>
        </div>

        <ColorSwatches
            v-if="props.modelValue !== null"
            :compact="props.compact"
            :label="'Цвет заливки'"
            :model-value="props.modelValue"
            @start="emit('start')"
            @update:model-value="emit('update:modelValue', $event)"
            @end="emit('end')"
        />
    </div>
</template>
