<script setup lang="ts">
import { ref, watch } from 'vue';

const props = withDefaults(
    defineProps<{
        label: string;
        modelValue: number;
        min?: number;
        max: number;
        step?: number;
        commitOnChange?: boolean;
    }>(),
    { min: 0, step: 1, commitOnChange: false },
);

const emit = defineEmits<{
    'update:modelValue': [value: number];
    start: [];
    end: [];
}>();
const value = ref(props.modelValue);
watch(
    () => props.modelValue,
    (next) => {
        value.value = next;
    },
);
function input(event: Event): void {
    value.value = Number((event.target as HTMLInputElement).value);
    if (!props.commitOnChange) emit('update:modelValue', value.value);
}
function commit(): void {
    if (props.commitOnChange && value.value !== props.modelValue)
        emit('update:modelValue', value.value);
    emit('end');
}
/**
 * Значение из числового поля. Пределы `min` и `max` браузер применяет
 * к стрелкам и проверке формы, а набранное руками число отдаёт как есть,
 * поэтому поле зажимает его само и показывает зажатым.
 */
function changeNumber(event: Event): void {
    const input = event.target as HTMLInputElement;
    const next = Math.min(props.max, Math.max(props.min, Number(input.value)));

    input.value = String(next);
    value.value = next;
    if (next !== props.modelValue) emit('update:modelValue', next);
}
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
                :value="value"
                @pointerdown="emit('start')"
                @input="input"
                @change="commit"
                @pointercancel="commit"
                @blur="commit"
            />
            <input
                type="number"
                class="w-16 rounded border border-border bg-background px-2 py-1 text-sm tabular-nums"
                :aria-label="`${label}: значение`"
                :min="min"
                :max="max"
                :step="step"
                :value="value"
                @change="changeNumber"
            />
        </span>
    </label>
</template>
