<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { useResizeObserver, useScroll } from '@vueuse/core';
import { ref } from 'vue';
defineProps<{ contentClass?: string }>();
const viewport = ref<HTMLElement | null>(null);
const content = ref<HTMLElement | null>(null);
const { arrivedState, measure } = useScroll(viewport);
useResizeObserver([viewport, content], measure);
function move(direction: number): void {
    const element = viewport.value;
    if (element)
        element.scrollBy({ left: direction * element.clientWidth * 0.7, behavior: 'smooth' });
}
</script>
<template>
    <div class="relative min-w-0">
        <div
            ref="viewport"
            class="overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
        >
            <div ref="content" class="w-max min-w-full" :class="contentClass"><slot /></div>
        </div>
        <button
            v-if="!arrivedState.left"
            type="button"
            aria-label="Прокрутить влево"
            class="absolute inset-y-0 left-0 flex w-6 items-center justify-start bg-linear-to-r from-card via-card/95 to-transparent text-foreground"
            @click="move(-1)"
        >
            <ChevronLeft class="size-4" />
        </button>
        <button
            v-if="!arrivedState.right"
            type="button"
            aria-label="Прокрутить вправо"
            class="absolute inset-y-0 right-0 flex w-6 items-center justify-end bg-linear-to-l from-card via-card/95 to-transparent text-foreground"
            @click="move(1)"
        >
            <ChevronRight class="size-4" />
        </button>
    </div>
</template>
