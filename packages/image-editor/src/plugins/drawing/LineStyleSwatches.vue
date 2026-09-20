<script setup lang="ts">
import type { LineStyle } from './line-style';
import { LINE_STYLES, LINE_STYLE_LABELS, dashPattern } from './line-style';

// Стиль линии показывается самой линией: по названию «штрихпунктир»
// не видно, как он ляжет на рисунок. В тулбаре образцы встают в строку —
// там у свойства ровно столько места, сколько остаётся между соседями.
const props = withDefaults(defineProps<{ modelValue: LineStyle; compact?: boolean }>(), {
    compact: false,
});
const emit = defineEmits<{ 'update:modelValue': [value: LineStyle] }>();

/** Образец рисуется линией в два пикселя: пропорции чередования те же. */
function sample(style: LineStyle): string {
    return dashPattern(style, 2).join(' ');
}
</script>

<template>
    <div :class="props.compact ? 'flex items-center gap-2 text-xs' : 'flex flex-col gap-2 text-xs'">
        <span class="shrink-0">Стиль линии</span>
        <div :class="props.compact ? 'flex items-center gap-1' : 'flex flex-col gap-1'">
            <button
                v-for="style in LINE_STYLES"
                :key="style"
                type="button"
                class="flex items-center gap-2 rounded-md border px-2 py-1.5 transition-colors focus-visible:outline-2 focus-visible:outline-ring"
                :class="[
                    style === props.modelValue
                        ? 'border-primary bg-accent text-accent-foreground'
                        : 'border-border bg-background hover:bg-accent/60',
                    props.compact ? 'w-12 shrink-0 justify-center' : '',
                ]"
                :title="LINE_STYLE_LABELS[style]"
                :aria-label="LINE_STYLE_LABELS[style]"
                :aria-pressed="style === props.modelValue"
                @click="emit('update:modelValue', style)"
            >
                <svg
                    :class="props.compact ? 'h-3 w-8' : 'h-3 flex-1'"
                    viewBox="0 0 100 6"
                    preserveAspectRatio="none"
                >
                    <line
                        x1="1"
                        y1="3"
                        x2="99"
                        y2="3"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        :stroke-dasharray="sample(style)"
                    />
                </svg>
                <span v-if="!props.compact" class="w-28 shrink-0 text-left">
                    {{ LINE_STYLE_LABELS[style] }}
                </span>
            </button>
        </div>
    </div>
</template>
