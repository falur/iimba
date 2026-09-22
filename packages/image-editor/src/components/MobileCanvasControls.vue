<script setup lang="ts">
import { Hand, MousePointer2, SlidersHorizontal } from '@lucide/vue';
import { computed } from 'vue';
import TooltipButton from './TooltipButton.vue';
import { useEditorSession } from '../composables/use-editor-session';
const session = useEditorSession();
const selectedPanel = computed(() => {
    const object = session.stores.document.document.objects.find(
        (item) => item.id === session.stores.selection.singleSelectedId,
    );
    return object
        ? session.registry.panelTabs.find(
              (tab) =>
                  tab.contextualObjectType === object.type ||
                  tab.selectionObjectTypes?.includes(object.type),
          )
        : undefined;
});
function setMode(mode: 'pan' | 'select'): void {
    session.stores.tools.activate(null);
    session.stores.viewport.touchMode = mode;
    session.activePanelTab.value = null;
}
</script>
<template>
    <div
        class="flex shrink-0 items-center rounded-full border border-border bg-card/95 p-1 shadow-sm [&_button]:size-9 [&_button]:min-h-9 [&_button]:min-w-9 [&_button]:rounded-full"
        role="group"
        aria-label="Режим касаний"
    >
        <TooltipButton
            title="Двигать холст"
            :variant="
                session.stores.viewport.touchMode === 'pan' &&
                session.stores.tools.activeToolId === null
                    ? 'secondary'
                    : 'ghost'
            "
            :aria-pressed="
                session.stores.viewport.touchMode === 'pan' &&
                session.stores.tools.activeToolId === null
            "
            @click="setMode('pan')"
        >
            <Hand />
        </TooltipButton>
        <TooltipButton
            title="Выделять"
            :variant="
                session.stores.viewport.touchMode === 'select' &&
                session.stores.tools.activeToolId === null
                    ? 'secondary'
                    : 'ghost'
            "
            :aria-pressed="
                session.stores.viewport.touchMode === 'select' &&
                session.stores.tools.activeToolId === null
            "
            @click="setMode('select')"
        >
            <MousePointer2 />
        </TooltipButton>
        <TooltipButton
            v-if="selectedPanel"
            title="Настройки слоя"
            class="text-primary"
            @click="session.activePanelTab.value = selectedPanel.id"
        >
            <SlidersHorizontal />
        </TooltipButton>
    </div>
</template>
