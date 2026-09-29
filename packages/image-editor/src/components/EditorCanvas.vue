<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useMediaQuery } from '@vueuse/core';
import { toScenePoint } from '../core/viewport';
import { SceneRenderer } from '../renderer/scene-renderer';
import { useEditorSession } from '../composables/use-editor-session';
import SelectionToolbar from './SelectionToolbar.vue';
import CutoutControls from './CutoutControls.vue';
import type { Bounds } from '../core/snapping';

// Холст редактора. Рендерер живёт ровно столько, сколько существует контейнер:
// он привязан к элементу DOM, а не к сеансу.
const session = useEditorSession();
const host = ref<HTMLDivElement | null>(null);
const selectionBounds = ref<Bounds | null>(null);
const isWideScreen = useMediaQuery('(min-width: 768px) and (pointer: fine)');

onMounted(() => {
    if (host.value === null) {
        return;
    }

    try {
        session.renderer.value = new SceneRenderer({
            container: host.value,
            document: session.stores.document,
            selection: session.stores.selection,
            viewport: session.stores.viewport,
            tools: session.stores.tools,
            objectTypes: session.registry.objectTypes,
            onCanvasClick: () => {
                const panel = session.registry.panelTabs.find((tab) => tab.canvasSettings);
                if (panel) session.activePanelTab.value = panel.id;
            },
            onSelectionBoundsChange: (bounds) => {
                selectionBounds.value = bounds;
            },
            onObjectClick: (object) => {
                if (!isWideScreen.value) return;
                const panel = session.registry.panelTabs.find(
                    (tab) =>
                        tab.contextualObjectType === object.type ||
                        tab.selectionObjectTypes?.includes(object.type),
                );
                if (panel !== undefined) {
                    session.activePanelTab.value = panel.id;
                } else if (
                    session.registry.panelTabs.some(
                        (tab) =>
                            tab.id === session.activePanelTab.value && tab.contextualObjectType,
                    )
                ) {
                    session.activePanelTab.value = null;
                }
            },
        });
    } catch {
        // Браузер не дал двумерный контекст рисования. Вывода в консоль
        // в рабочей сборке нет: пользователь узнаёт об этом из интерфейса.
        session.notify('Холст не запустился: браузер не даёт двумерный контекст рисования.');
    }
});

onBeforeUnmount(() => {
    session.renderer.value?.destroy();
    session.renderer.value = null;
});

function onKeydown(event: KeyboardEvent): void {
    if (session.renderer.value?.handleKey(event) === true) {
        event.preventDefault();
    }
}

/**
 * Файл, положенный на холст, попадает в точку под указателем. Сам холст
 * о типах файлов не знает: их разбирают подписавшиеся плагины.
 */
function onDrop(event: DragEvent): void {
    const files = [...(event.dataTransfer?.files ?? [])];

    if (files.length === 0 || host.value === null) {
        return;
    }

    event.preventDefault();

    const box = host.value.getBoundingClientRect();
    const viewport = session.stores.viewport;

    session.registry.events.emit('canvas:drop', {
        files,
        point: toScenePoint(
            { x: event.clientX - box.left, y: event.clientY - box.top },
            { scale: viewport.scale, x: viewport.offsetX, y: viewport.offsetY },
        ),
    });
}
</script>

<template>
    <div
        ref="host"
        class="size-full touch-none bg-canvas-backdrop outline-none"
        tabindex="0"
        role="application"
        aria-label="Холст редактора изображений"
        @keydown="onKeydown"
        @dragover.prevent
        @drop="onDrop"
    />
    <SelectionToolbar v-if="selectionBounds" :bounds="selectionBounds" />
    <CutoutControls />
</template>
