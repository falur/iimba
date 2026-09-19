<script setup lang="ts">
withDefaults(
    defineProps<{
        label: string;
        modelValue: number;
        min?: number;
        max: number;
        step?: number;
    }>(),
    { min: 0, step: 1 },
);

const emit = defineEmits<{
    'update:modelValue': [value: number];
    start: [];
    end: [];
}>();
</script>

<template>
    <label class="flex flex-col gap-2 text-xs">
        <span>{{ label }}</span>
        <span class="flex items-center gap-3">
            <input
                type="range"
                class="min-w-0 flex-1 accent-primary"
                :aria-label="label"
                :min="min"
                :max="max"
                :step="step"
                :value="modelValue"
                @pointerdown="emit('start')"
                @input="
                    emit('update:modelValue', Number(($event.target as HTMLInputElement).value))
                "
                @change="emit('end')"
                @pointercancel="emit('end')"
                @blur="emit('end')"
            />
            <input
                type="number"
                class="w-16 rounded border border-border bg-background px-2 py-1 text-sm tabular-nums"
                :aria-label="`${label}: значение`"
                :min="min"
                :max="max"
                :step="step"
                :value="modelValue"
                @change="
                    emit('update:modelValue', Number(($event.target as HTMLInputElement).value))
                "
            />
        </span>
    </label>
</template>
