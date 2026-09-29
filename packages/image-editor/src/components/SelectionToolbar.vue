<script setup lang="ts">
import {
    ArrowUp,
    ArrowDown,
    ArrowUpToLine,
    ArrowDownToLine,
    SlidersHorizontal,
    Scissors,
} from '@lucide/vue';
import { computed } from 'vue';
import { useMediaQuery } from '@vueuse/core';
import TooltipButton from './TooltipButton.vue';
import { useEditorSession } from '../composables/use-editor-session';
import { reorderObject, type LayerMove } from '../core/commands';
import type { Bounds } from '../core/snapping';

const props = defineProps<{ bounds: Bounds }>();
const session = useEditorSession();
const isWideScreen = useMediaQuery('(min-width: 768px) and (pointer: fine)');
const objects = computed(() => session.stores.document.document.objects);
const index = computed(() =>
    objects.value.findIndex((object) => object.id === session.stores.selection.singleSelectedId),
);
const object = computed(() => objects.value[index.value]);
const panel = computed(
    () =>
        session.registry.panelTabs.find(
            (tab) =>
                object.value &&
                (tab.contextualObjectType === object.value.type ||
                    tab.selectionObjectTypes?.includes(object.value.type)),
        ) ?? session.registry.panelTabs.find((tab) => tab.id === 'layers'),
);
const showSettings = computed(() => {
    if (isWideScreen.value || !panel.value) return false;
    const openTab = session.registry.panelTabs.find(
        (tab) => tab.id === session.activePanelTab.value,
    );
    return !(
        openTab &&
        object.value &&
        (openTab.id === 'layers' ||
            openTab.contextualObjectType === object.value.type ||
            openTab.selectionObjectTypes?.includes(object.value.type))
    );
});
const objectActions = computed(() =>
    session.registry.toolbarActions.filter((action) => action.objectType === object.value?.type),
);
const position = computed(() => {
    const { containerWidth, containerHeight } = session.stores.viewport;
    const { x, y, width, height } = props.bounds;
    const top = y >= 54 ? y - 46 : y + height + 8;
    const toolbarWidth = 166 + (showSettings.value ? 32 : 0) + objectActions.value.length * 32;
    return {
        left: `${Math.max(8, Math.min(x + width / 2 - toolbarWidth / 2, containerWidth - toolbarWidth - 8))}px`,
        top: `${Math.max(8, Math.min(top, containerHeight - 96))}px`,
    };
});

function move(direction: LayerMove): void {
    const id = object.value?.id;
    if (id) session.stores.document.apply((document) => reorderObject(document, id, direction));
}
</script>

<template>
    <div
        v-if="object"
        role="toolbar"
        aria-label="Действия с выделенным слоем"
        class="absolute z-10 flex rounded-lg border border-border bg-card p-0.5 text-foreground shadow-md [&_button]:size-8 [&_button]:min-h-8 [&_button]:min-w-8 [&_button]:p-0 [&_svg]:size-3.5"
        :style="position"
        @pointerdown.stop
        @click.stop
    >
        <TooltipButton
            title="На слой выше"
            :disabled="index === objects.length - 1"
            @click="move('up')"
            ><ArrowUp
        /></TooltipButton>
        <TooltipButton title="На слой ниже" :disabled="index === 0" @click="move('down')"
            ><ArrowDown
        /></TooltipButton>
        <TooltipButton
            title="На передний план"
            :disabled="index === objects.length - 1"
            @click="move('top')"
            ><ArrowUpToLine
        /></TooltipButton>
        <TooltipButton title="На задний план" :disabled="index === 0" @click="move('bottom')"
            ><ArrowDownToLine
        /></TooltipButton>
        <TooltipButton
            v-for="action in objectActions"
            :key="action.id"
            :title="action.title"
            :disabled="action.isDisabled?.()"
            @click="
                action.run();
                action.panelId && (session.activePanelTab.value = action.panelId);
            "
            ><component :is="action.icon"
        /></TooltipButton>
        <TooltipButton
            title="Удалить часть слоя"
            @click="
                session.stores.tools.activate('layer-cutout');
                session.activePanelTab.value = null;
                session.stores.viewport.touchMode = 'select';
            "
            ><Scissors
        /></TooltipButton>
        <TooltipButton
            v-if="showSettings"
            title="Настройки слоя"
            :disabled="!panel"
            @click="panel && (session.activePanelTab.value = panel.id)"
            ><SlidersHorizontal
        /></TooltipButton>
    </div>
</template>
