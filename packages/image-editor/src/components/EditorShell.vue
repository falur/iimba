<script setup lang="ts">
import { onMounted, ref } from 'vue';
import DraftPrompt from './DraftPrompt.vue';
import EditorCanvas from './EditorCanvas.vue';
import EditorMessages from './EditorMessages.vue';
import EditorSidebar from './EditorSidebar.vue';
import EditorToolbar from './EditorToolbar.vue';
import ZoomControls from './ZoomControls.vue';
import { useEditorSession } from '../composables/use-editor-session';

// Оболочка редактора: слева лента вкладок с панелью, сверху тулбар выделения,
// по центру холст на нейтральной подложке. На узком экране лента с панелью
// уезжают в нижний лист, а тулбар остаётся прокручиваемой строкой над ним.
const session = useEditorSession();

const root = ref<HTMLElement | null>(null);
const openTabId = ref<string | null>(null);

onMounted(() => {
    session.fullscreenTarget.value = root.value;
});
</script>

<template>
    <div
        ref="root"
        :class="[
            'flex size-full min-h-0 flex-col bg-background text-foreground',
            session.isFullscreen.value ? 'fixed inset-0 z-50' : '',
        ]"
    >
        <EditorToolbar />

        <div class="flex min-h-0 flex-1">
            <EditorSidebar v-model:open-tab-id="openTabId" variant="rail" class="hidden md:flex" />

            <div class="relative min-h-0 min-w-0 flex-1">
                <EditorCanvas />

                <div class="pointer-events-none absolute inset-x-3 top-3 flex justify-start">
                    <EditorMessages />
                </div>

                <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
                    <DraftPrompt v-if="session.pendingDraft.value !== null" />
                </div>

                <div class="absolute bottom-3 right-3">
                    <ZoomControls />
                </div>
            </div>
        </div>

        <EditorSidebar v-model:open-tab-id="openTabId" variant="sheet" class="md:hidden" />
    </div>
</template>
