<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import { useMediaQuery } from '@vueuse/core';
import MobileCanvasControls from './MobileCanvasControls.vue';
import { handleDeleteShortcut, handleHistoryShortcut } from '../composables/editor-shortcuts';
import { LayerClipboard } from '../composables/layer-clipboard';
import DraftPrompt from './DraftPrompt.vue';
import EditorCanvas from './EditorCanvas.vue';
import EditorMessages from './EditorMessages.vue';
import EditorSidebar from './EditorSidebar.vue';
import EditorToolbar from './EditorToolbar.vue';
import { TooltipProvider } from './ui/tooltip';
import ZoomControls from './ZoomControls.vue';
import { useEditorSession } from '../composables/use-editor-session';

// Оболочка редактора: слева лента вкладок с панелью, сверху тулбар выделения,
// по центру холст на нейтральной подложке. На узком экране лента с панелью
// уезжают в нижний лист, а тулбар остаётся прокручиваемой строкой над ним.
const session = useEditorSession();
const clipboard = new LayerClipboard();
const isWideScreen = useMediaQuery('(min-width: 768px) and (pointer: fine)');

const root = ref<HTMLElement | null>(null);
const openTabId = session.activePanelTab;

watch(
    () => ({
        selectedIds: session.stores.selection.selectedIds,
        objectIds: session.stores.document.document.objects.map((object) => object.id),
    }),
    ({ selectedIds }, previous) => {
        const added = selectedIds.some((id) => !previous.objectIds.includes(id));
        if (added && !isWideScreen.value) {
            session.activePanelTab.value = null;
            session.stores.tools.activate(null);
            session.stores.viewport.touchMode = 'select';
            return;
        }
        if (!added && (!isWideScreen.value || selectedIds === previous.selectedIds)) return;
        const id = session.stores.selection.singleSelectedId;
        const object = session.stores.document.document.objects.find((item) => item.id === id);
        const panel = session.registry.panelTabs.find(
            (tab) =>
                object &&
                (tab.selectionObjectTypes?.includes(object.type) ||
                    (added && tab.contextualObjectType === object.type)),
        );
        if (panel) session.activePanelTab.value = panel.id;
        else if (added) session.activePanelTab.value = null;
    },
);

onMounted(() => {
    session.fullscreenTarget.value = root.value;
});
function onKeydown(event: KeyboardEvent): void {
    if (
        !event.defaultPrevented &&
        event.key === 'Escape' &&
        session.stores.tools.handleKey(event.key)
    ) {
        event.preventDefault();
        event.stopPropagation();
        root.value
            ?.querySelector<HTMLElement>('[role="application"]')
            ?.focus({ preventScroll: true });
        return;
    }
    const target = event.target;
    const isEditing =
        target instanceof HTMLElement &&
        (target.isContentEditable ||
            target.closest('input, textarea, select, [role="textbox"]') !== null);

    if (
        !event.defaultPrevented &&
        !isEditing &&
        session.stores.tools.activeToolId === 'layer-cutout' &&
        session.stores.tools.handleKey(event.key)
    ) {
        event.preventDefault();
        event.stopPropagation();
        return;
    }

    const input = {
        key: event.key,
        code: event.code,
        platform: root.value?.ownerDocument.defaultView?.navigator.platform ?? '',
        isEditing,
        defaultPrevented: event.defaultPrevented,
        isComposing: event.isComposing,
        repeat: event.repeat,
        altKey: event.altKey,
        ctrlKey: event.ctrlKey,
        metaKey: event.metaKey,
        shiftKey: event.shiftKey,
    };
    if (
        clipboard.handle(input, session.stores.document, session.stores.selection) ||
        handleHistoryShortcut(input, session.stores.document) ||
        handleDeleteShortcut(input, session.stores.document, session.stores.selection)
    ) {
        event.preventDefault();
        event.stopPropagation();
    }
}
</script>

<template>
    <TooltipProvider :delay-duration="250">
        <div
            ref="root"
            @keydown="onKeydown"
            :class="[
                'relative flex size-full min-h-0 flex-col bg-background text-foreground max-md:[&_input]:text-base max-md:[&_select]:text-base max-md:[&_textarea]:text-base',
                session.isFullscreen.value ? 'fixed inset-0 z-50' : '',
            ]"
        >
            <div class="flex min-h-0 flex-1">
                <EditorSidebar v-if="isWideScreen" v-model:open-tab-id="openTabId" variant="rail" />

                <div class="flex min-h-0 min-w-0 flex-1 flex-col">
                    <EditorToolbar />
                    <div class="relative min-h-0 min-w-0 flex-1">
                        <EditorCanvas />

                        <div
                            class="pointer-events-none absolute inset-x-3 top-3 flex justify-start"
                        >
                            <EditorMessages />
                        </div>

                        <div
                            class="pointer-events-none absolute inset-0 flex items-center justify-center"
                        >
                            <DraftPrompt v-if="session.pendingDraft.value !== null" />
                        </div>

                        <div
                            class="absolute flex items-center gap-2"
                            :class="
                                isWideScreen
                                    ? 'bottom-3 right-3'
                                    : 'inset-x-2 bottom-2 justify-between'
                            "
                        >
                            <MobileCanvasControls v-if="!isWideScreen" />
                            <ZoomControls :compact="!isWideScreen" />
                        </div>
                    </div>
                </div>
            </div>

            <EditorSidebar v-if="!isWideScreen" v-model:open-tab-id="openTabId" variant="sheet" />
            <component
                v-for="(overlay, index) in session.registry.overlays"
                :is="overlay"
                :key="index"
            />
        </div>
    </TooltipProvider>
</template>
