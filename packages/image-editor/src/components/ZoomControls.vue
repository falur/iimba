<script setup lang="ts">
import { Maximize, Minimize, Minus, Plus, Scan } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '../components/ui/button';
import { useEditorSession } from '../composables/use-editor-session';

// Кнопки масштаба и полного экрана у края рабочей области.
const session = useEditorSession();

const scalePercent = computed(() => Math.round(session.stores.viewport.scale * 100));
</script>

<template>
    <div
        class="flex items-center gap-1 rounded-full border border-border bg-card/95 px-1.5 py-1 shadow-sm"
    >
        <Button
            variant="ghost"
            size="icon-sm"
            title="Уменьшить"
            @click="session.renderer.value?.zoomBy(1 / 1.25)"
        >
            <Minus />
        </Button>

        <button
            type="button"
            class="min-w-12 rounded px-1 text-xs tabular-nums text-muted-foreground hover:text-foreground"
            title="Вписать холст"
            @click="session.renderer.value?.fit()"
        >
            {{ scalePercent }}%
        </button>

        <Button
            variant="ghost"
            size="icon-sm"
            title="Увеличить"
            @click="session.renderer.value?.zoomBy(1.25)"
        >
            <Plus />
        </Button>
        <Button
            variant="ghost"
            size="icon-sm"
            title="Вписать холст"
            @click="session.renderer.value?.fit()"
        >
            <Scan />
        </Button>
        <Button
            variant="ghost"
            size="icon-sm"
            :title="session.isFullscreen.value ? 'Выйти из полного экрана' : 'Во весь экран'"
            @click="session.toggleFullscreen()"
        >
            <Minimize v-if="session.isFullscreen.value" />
            <Maximize v-else />
        </Button>
    </div>
</template>
