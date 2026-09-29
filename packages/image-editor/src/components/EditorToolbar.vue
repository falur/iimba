<script setup lang="ts">
import { Redo2, SlidersHorizontal, Trash2, Undo2 } from '@lucide/vue';
import { computed } from 'vue';
import HorizontalScroll from './HorizontalScroll.vue';
import TooltipButton from './TooltipButton.vue';
import { Button } from './ui/button';
import { removeSelectedLayers } from '../composables/editor-shortcuts';
import type { SceneObject } from '../core/document';
import { findObject } from '../core/document';
import { useEditorSession } from '../composables/use-editor-session';

// Общие действия редактора и параметры холста. Свойства слоя живут в его панели.
const session = useEditorSession();

const document = computed(() => session.stores.document.document);
const selectedIds = computed(() => session.stores.selection.selectedIds);

const selected = computed<SceneObject | null>(() => {
    const id = session.stores.selection.singleSelectedId;

    return id === null ? null : findObject(document.value, id);
});

const settingsPanel = computed(() =>
    session.registry.panelTabs.find((tab) =>
        selected.value
            ? tab.contextualObjectType === selected.value.type ||
              tab.selectionObjectTypes?.includes(selected.value.type)
            : tab.id === 'layers',
    ),
);

const canAct = computed(() => selectedIds.value.length > 0);
const canvasSizePanel = computed(() =>
    session.registry.panelTabs.find((tab) => tab.canvasSettings),
);

function remove(): void {
    removeSelectedLayers(session.stores.document, session.stores.selection);
}
</script>

<template>
    <div
        class="flex shrink-0 flex-wrap items-center gap-2 border-b border-border bg-card px-3 py-2"
        role="toolbar"
        aria-label="Общие действия редактора"
    >
        <HorizontalScroll class="flex-1" content-class="flex items-center [&>div]:flex-nowrap">
            <Button
                v-if="canAct && settingsPanel"
                variant="ghost"
                size="sm"
                @click="session.activePanelTab.value = settingsPanel.id"
            >
                <SlidersHorizontal />
                Настройки слоя
            </Button>

            <div v-else-if="!canAct" class="flex items-center gap-2 whitespace-nowrap text-sm">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="canvasSizePanel === undefined"
                    :aria-expanded="session.activePanelTab.value === canvasSizePanel?.id"
                    title="Настройки холста"
                    @click="canvasSizePanel && (session.activePanelTab.value = canvasSizePanel.id)"
                >
                    <span class="text-muted-foreground">Холст</span>
                    <span class="tabular-nums">
                        {{ document.canvas.width }} × {{ document.canvas.height }}
                    </span>
                </Button>
            </div>

            <div v-else class="whitespace-nowrap text-sm text-muted-foreground">
                {{ selected?.name ?? 'Выделенные слои' }}
            </div>
        </HorizontalScroll>
        <div
            class="ml-auto flex shrink-0 items-center gap-0 border-l border-border pl-1 md:gap-1 max-md:[&_button]:w-8 max-md:[&_button]:min-w-8"
        >
            <TooltipButton
                title="Назад в истории"
                :disabled="!session.stores.document.canUndo"
                @click="session.stores.document.undo()"
            >
                <Undo2 />
            </TooltipButton>
            <TooltipButton
                title="Вперёд в истории"
                :disabled="!session.stores.document.canRedo"
                @click="session.stores.document.redo()"
            >
                <Redo2 />
            </TooltipButton>
            <TooltipButton title="Удалить слой" :disabled="!canAct" @click="remove">
                <Trash2 />
            </TooltipButton>
        </div>
    </div>
</template>
