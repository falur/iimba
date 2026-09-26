<script setup lang="ts">
import { Redo2, Trash2, Undo2 } from '@lucide/vue';
import { computed } from 'vue';
import LayerOpacity from './LayerOpacity.vue';
import HorizontalScroll from './HorizontalScroll.vue';
import TooltipButton from './TooltipButton.vue';
import { Button } from './ui/button';
import { removeSelectedLayers } from '../composables/editor-shortcuts';
import type { SceneObject } from '../core/document';
import { findObject } from '../core/document';
import { useEditorSession } from '../composables/use-editor-session';

// Тулбар выделенного объекта. Слева — контролы его типа, их приносит плагин;
// справа — действия, не зависящие от типа. Когда ничего не выделено,
// показываются свойства самого холста. Отдельного правого инспектора нет:
// иначе одни и те же контролы разошлись бы по двум местам.
const session = useEditorSession();

const document = computed(() => session.stores.document.document);
const selectedIds = computed(() => session.stores.selection.selectedIds);

const selected = computed<SceneObject | null>(() => {
    const id = session.stores.selection.singleSelectedId;

    return id === null ? null : findObject(document.value, id);
});

const typeControls = computed(() =>
    selected.value === null ? null : session.registry.objectToolbar(selected.value.type),
);

const canAct = computed(() => selectedIds.value.length > 0);
const canvasSizePanel = computed(() =>
    session.registry.panelTabs.find((tab) => tab.id === 'canvas-size'),
);

function remove(): void {
    removeSelectedLayers(session.stores.document, session.stores.selection);
}

function setCanvasBackground(event: Event): void {
    const value = (event.target as HTMLInputElement).value;

    session.stores.document.apply((document_) => ({
        ...document_,
        canvas: { ...document_.canvas, background: value },
    }));
}
</script>

<template>
    <div
        class="flex shrink-0 flex-wrap items-center gap-2 border-b border-border bg-card px-3 py-2"
        role="toolbar"
        aria-label="Свойства выделения и общие действия"
    >
        <HorizontalScroll class="flex-1" content-class="flex items-center [&>div]:flex-nowrap">
            <component :is="typeControls" v-if="typeControls !== null" />

            <div
                v-else-if="selected === null"
                class="flex items-center gap-2 whitespace-nowrap text-sm"
            >
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="canvasSizePanel === undefined"
                    :aria-expanded="session.activePanelTab.value === canvasSizePanel?.id"
                    title="Изменить размер холста"
                    @click="canvasSizePanel && (session.activePanelTab.value = canvasSizePanel.id)"
                >
                    <span class="text-muted-foreground">Холст</span>
                    <span class="tabular-nums">
                        {{ document.canvas.width }} × {{ document.canvas.height }}
                    </span>
                </Button>
                <label class="flex items-center gap-1.5">
                    <span class="text-muted-foreground">Фон</span>
                    <input
                        type="color"
                        class="size-6 cursor-pointer rounded border border-border bg-transparent"
                        :value="document.canvas.background"
                        aria-label="Цвет фона холста"
                        @input="setCanvasBackground"
                    />
                </label>
            </div>

            <div v-else class="whitespace-nowrap text-sm text-muted-foreground">
                {{ selected.name }}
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
            <LayerOpacity />
            <TooltipButton title="Удалить слой" :disabled="!canAct" @click="remove">
                <Trash2 />
            </TooltipButton>
        </div>
    </div>
</template>
