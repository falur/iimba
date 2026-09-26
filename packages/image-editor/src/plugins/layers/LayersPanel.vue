<script setup lang="ts">
import {
    ChevronDown,
    ChevronUp,
    GripVertical,
    Eye,
    EyeOff,
    Lock,
    LockOpen,
    Trash2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import TooltipButton from '../../components/TooltipButton.vue';
import { useEditorSession } from '../../composables/use-editor-session';
import { removeObject, reorderObject, updateObject } from '../../core/commands';
import type { SceneObject } from '../../core/document';
import { layerTypeLabel } from './layer-type';
import { documentIndexForListDrop, documentIndexForInsertion } from './layer-order';

// Список слоёв в обратном порядке: верхний слой — сверху. Этот же список —
// доступная альтернатива холсту: выделение и порядок объектов достижимы
// с клавиатуры и экранному диктору.
const session = useEditorSession();

const objects = computed(() => session.stores.document.document.objects);
const layers = computed<readonly SceneObject[]>(() => [...objects.value].reverse());

const renamingId = ref<string | null>(null);
const renameValue = ref('');
const draggedId = ref<string | null>(null);
const dropSlot = ref<number | null>(null);
function startDrag(event: DragEvent, id: string): void {
    if (!event.dataTransfer) return;
    draggedId.value = id;
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('application/x-image-editor-layer', id);
}
function overRow(event: DragEvent, index: number): void {
    if (!draggedId.value) return;
    event.preventDefault();
    if (event.dataTransfer) event.dataTransfer.dropEffect = 'move';
    const rect = (event.currentTarget as HTMLElement).getBoundingClientRect();
    dropSlot.value = index + (event.clientY >= rect.top + rect.height / 2 ? 1 : 0);
}
function endDrag(): void {
    draggedId.value = null;
    dropSlot.value = null;
}
function drop(event: DragEvent): void {
    if (!draggedId.value || dropSlot.value === null) return;
    event.preventDefault();
    const id = draggedId.value;
    const from = layers.value.findIndex((layer) => layer.id === id);
    if (from >= 0) {
        const target = documentIndexForInsertion(from, dropSlot.value, layers.value.length);
        session.stores.document.apply((document) => reorderObject(document, id, target));
    }
    endDrag();
}

function select(id: string, event: MouseEvent): void {
    if (event.shiftKey || event.metaKey || event.ctrlKey) session.stores.selection.toggle(id);
    else session.stores.selection.select([id]);
}

function moveByList(id: string, toListIndex: number): void {
    const target = documentIndexForListDrop(toListIndex, objects.value.length);

    session.stores.document.apply((document) => reorderObject(document, id, target));
}

function toggleVisibility(object: SceneObject): void {
    session.stores.document.apply((document) =>
        updateObject(document, object.id, { isVisible: !object.isVisible }),
    );
}

function toggleLock(object: SceneObject): void {
    session.stores.document.apply((document) =>
        updateObject(document, object.id, { isLocked: !object.isLocked }),
    );
}

function remove(object: SceneObject): void {
    session.stores.document.apply((document) => removeObject(document, object.id));
    session.stores.selection.clear();
}

function startRename(object: SceneObject): void {
    renamingId.value = object.id;
    renameValue.value = object.name;
}

function commitRename(): void {
    const id = renamingId.value;
    const name = renameValue.value.trim();

    renamingId.value = null;

    if (id !== null && name !== '') {
        session.stores.document.apply((document) => updateObject(document, id, { name }));
    }
}
</script>

<template>
    <ul class="flex flex-col gap-1 p-2" aria-label="Слои сцены">
        <li
            v-for="(layer, index) in layers"
            :key="layer.id"
            class="relative"
            @dragover="overRow($event, index)"
            @drop="drop"
            @dragend="endDrag"
        >
            <span
                v-if="dropSlot === index"
                class="pointer-events-none absolute -top-0.5 inset-x-0 z-10 border-t-2 border-primary"
            />
            <span
                v-if="index === layers.length - 1 && dropSlot === layers.length"
                class="pointer-events-none absolute -bottom-0.5 inset-x-0 z-10 border-t-2 border-primary"
            />
            <div
                :class="[
                    'flex items-center gap-1 rounded-md border px-2 py-1.5',
                    draggedId === layer.id ? 'opacity-40' : '',
                    session.stores.selection.isSelected(layer.id)
                        ? 'border-primary bg-accent'
                        : 'border-transparent hover:bg-accent/60',
                ]"
            >
                <TooltipButton
                    type="button"
                    size="icon-xs"
                    draggable="true"
                    class="shrink-0 cursor-grab text-muted-foreground active:cursor-grabbing"
                    :title="`Перетащить слой ${layer.name}`"
                    @dragstart="startDrag($event, layer.id)"
                    @dragend="endDrag"
                >
                    <GripVertical class="size-3.5" />
                </TooltipButton>
                <button
                    type="button"
                    class="min-w-0 flex-1 truncate text-left text-sm"
                    :aria-pressed="session.stores.selection.isSelected(layer.id)"
                    @click="select(layer.id, $event)"
                    @dblclick="startRename(layer)"
                >
                    <input
                        v-if="renamingId === layer.id"
                        v-model="renameValue"
                        class="w-full rounded border border-border bg-background px-1 text-sm"
                        :aria-label="`Имя слоя ${layer.name}`"
                        @blur="commitRename"
                        @keyup.enter="commitRename"
                    />
                    <span v-else class="flex min-w-0 flex-col"
                        ><span class="text-[10px] font-medium text-muted-foreground">{{
                            layerTypeLabel(layer)
                        }}</span
                        ><span class="truncate">{{ layer.name }}</span></span
                    >
                </button>

                <TooltipButton
                    size="icon-xs"
                    type="button"
                    class="shrink-0 rounded p-1 text-muted-foreground hover:text-foreground disabled:opacity-40"
                    :disabled="index === 0"
                    :title="`Поднять слой ${layer.name}`"
                    @click="moveByList(layer.id, index - 1)"
                >
                    <ChevronUp class="size-3.5" />
                </TooltipButton>
                <TooltipButton
                    size="icon-xs"
                    type="button"
                    class="shrink-0 rounded p-1 text-muted-foreground hover:text-foreground disabled:opacity-40"
                    :disabled="index === layers.length - 1"
                    :title="`Опустить слой ${layer.name}`"
                    @click="moveByList(layer.id, index + 1)"
                >
                    <ChevronDown class="size-3.5" />
                </TooltipButton>
                <TooltipButton
                    size="icon-xs"
                    type="button"
                    class="shrink-0 rounded p-1 text-muted-foreground hover:text-foreground"
                    :title="
                        layer.isVisible
                            ? `Скрыть слой ${layer.name}`
                            : `Показать слой ${layer.name}`
                    "
                    @click="toggleVisibility(layer)"
                >
                    <Eye v-if="layer.isVisible" class="size-3.5" />
                    <EyeOff v-else class="size-3.5" />
                </TooltipButton>
                <TooltipButton
                    size="icon-xs"
                    type="button"
                    class="shrink-0 rounded p-1 text-muted-foreground hover:text-foreground"
                    :title="
                        layer.isLocked
                            ? `Разблокировать слой ${layer.name}`
                            : `Заблокировать слой ${layer.name}`
                    "
                    @click="toggleLock(layer)"
                >
                    <Lock v-if="layer.isLocked" class="size-3.5" />
                    <LockOpen v-else class="size-3.5" />
                </TooltipButton>
                <TooltipButton
                    size="icon-xs"
                    type="button"
                    class="shrink-0 rounded p-1 text-muted-foreground hover:text-destructive"
                    :title="`Удалить слой ${layer.name}`"
                    @click="remove(layer)"
                >
                    <Trash2 class="size-3.5" />
                </TooltipButton>
            </div>
        </li>

        <li v-if="layers.length === 0" class="px-2 py-3 text-xs text-muted-foreground">
            На холсте пока ничего нет.
        </li>
    </ul>
</template>
