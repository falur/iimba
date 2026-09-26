<script setup lang="ts">
import { Image, Maximize2, Minimize2, Minus, Plus } from '@lucide/vue';
import { computed } from 'vue';
import TooltipButton from './TooltipButton.vue';
import { useEditorSession } from '../composables/use-editor-session';

// Кнопки масштаба и полного экрана у края рабочей области.
defineProps<{ compact?: boolean }>();
const session = useEditorSession();

const scalePercent = computed(() => Math.round(session.stores.viewport.scale * 100));
</script>

<template>
    <div
        class="flex shrink-0 items-center rounded-full border border-border bg-card/95 shadow-sm"
        :class="
            compact
                ? 'gap-0 p-1 [&_button]:h-9 [&_button]:min-h-9 [&_button]:min-w-8 [&_button]:rounded-full'
                : 'gap-1 px-1.5 py-1'
        "
    >
        <TooltipButton
            variant="ghost"
            size="icon-sm"
            title="Уменьшить"
            @click="session.renderer.value?.zoomBy(1 / 1.25)"
        >
            <Minus />
        </TooltipButton>

        <button
            type="button"
            class="rounded px-1 text-xs tabular-nums text-muted-foreground hover:text-foreground"
            :class="compact ? 'w-9' : 'min-w-12'"
            title="Вписать холст"
            @click="session.renderer.value?.fit()"
        >
            {{ scalePercent }}%
        </button>

        <TooltipButton
            variant="ghost"
            size="icon-sm"
            title="Увеличить"
            @click="session.renderer.value?.zoomBy(1.25)"
        >
            <Plus />
        </TooltipButton>
        <TooltipButton
            variant="ghost"
            size="icon-sm"
            title="Вписать холст"
            @click="session.renderer.value?.fit()"
        >
            <Image />
        </TooltipButton>
        <TooltipButton
            variant="ghost"
            size="icon-sm"
            :title="session.isFullscreen.value ? 'Выйти из полного экрана' : 'Во весь экран'"
            @click="session.toggleFullscreen()"
        >
            <Minimize2 v-if="session.isFullscreen.value" />
            <Maximize2 v-else />
        </TooltipButton>
    </div>
</template>
