<script setup lang="ts">
// Цвет выбирается образцами: попадать в оттенок пипеткой браузера долго,
// а рядом всё равно остаётся поле произвольного цвета.
const props = withDefaults(
    defineProps<{ label: string; modelValue: string; compact?: boolean }>(),
    { compact: false },
);
// Поле своего цвета меняет значение непрерывно, пока его тянут: кто выбирает
// цвет, тот и решает, считать ли это движение одной правкой.
const emit = defineEmits<{
    'update:modelValue': [value: string];
    start: [];
    end: [];
}>();

const SWATCHES = [
    '#000000',
    '#ffffff',
    '#64748b',
    '#ef4444',
    '#f97316',
    '#eab308',
    '#22c55e',
    '#14b8a6',
    '#3b82f6',
    '#6366f1',
    '#a855f7',
    '#ec4899',
];

function pick(color: string): void {
    emit('update:modelValue', color);
}
</script>

<template>
    <div :class="props.compact ? 'flex items-center gap-2 text-xs' : 'flex flex-col gap-2 text-xs'">
        <span class="flex items-center gap-2">
            {{ props.label }}
            <span
                class="size-5 rounded border border-border"
                :style="{ backgroundColor: props.modelValue }"
                aria-hidden="true"
            />
            <span class="font-mono text-muted-foreground">{{ props.modelValue }}</span>
        </span>
        <div
            :class="
                props.compact
                    ? 'flex shrink-0 items-center gap-1'
                    : 'flex flex-wrap items-center gap-1.5'
            "
        >
            <button
                v-for="color in SWATCHES"
                :key="color"
                type="button"
                class="size-6 rounded-full border transition-transform hover:scale-110 focus-visible:outline-2 focus-visible:outline-ring"
                :class="
                    color === props.modelValue
                        ? 'border-primary ring-2 ring-primary'
                        : 'border-border'
                "
                :style="{ backgroundColor: color }"
                :aria-label="`Цвет ${color}`"
                :aria-pressed="color === props.modelValue"
                @click="pick(color)"
            />
            <input
                type="color"
                class="size-6 cursor-pointer rounded border border-border bg-background p-0"
                :aria-label="`${props.label}: свой цвет`"
                :value="props.modelValue"
                @pointerdown="emit('start')"
                @input="pick(($event.target as HTMLInputElement).value)"
                @change="emit('end')"
                @blur="emit('end')"
            />
        </div>
    </div>
</template>
