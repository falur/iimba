<script setup lang="ts">
import {
    ChevronDown,
    ChevronsDown,
    ChevronsUp,
    ChevronUp,
    Copy,
    Lock,
    LockOpen,
    Redo2,
    Trash2,
    Undo2,
} from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '../components/ui/button';
import { addObject, removeObject, reorderObject, updateObject } from '../core/commands';
import type { SceneObject } from '../core/document';
import { createSceneObject, findObject } from '../core/document';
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

/** Применить изменение к каждому выделенному объекту одной транзакцией. */
function forEachSelected(change: (id: string) => void): void {
    session.stores.document.transaction(() => {
        for (const id of [...selectedIds.value]) {
            change(id);
        }
    });
}

function move(direction: 'up' | 'down' | 'top' | 'bottom'): void {
    forEachSelected((id) => {
        session.stores.document.apply((value) => reorderObject(value, id, direction));
    });
}

function duplicate(): void {
    const copies: SceneObject[] = [];

    for (const id of selectedIds.value) {
        const object = findObject(document.value, id);

        if (object !== null) {
            copies.push(
                createSceneObject({
                    ...object,
                    id: `${object.type}-${Math.random().toString(36).slice(2, 10)}`,
                    name: `${object.name} — копия`,
                    x: object.x + 16,
                    y: object.y + 16,
                }),
            );
        }
    }

    session.stores.document.transaction(() => {
        for (const copy of copies) {
            session.stores.document.apply((value) => addObject(value, copy));
        }
    });

    session.stores.selection.select(copies.map((copy) => copy.id));
}

function toggleLock(): void {
    const shouldLock = selectedIds.value.some(
        (id) => findObject(document.value, id)?.isLocked === false,
    );

    forEachSelected((id) => {
        session.stores.document.apply((value) => updateObject(value, id, { isLocked: shouldLock }));
    });
}

function remove(): void {
    forEachSelected((id) => {
        session.stores.document.apply((value) => removeObject(value, id));
    });

    session.stores.selection.clear();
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
        class="flex shrink-0 items-center gap-2 overflow-x-auto border-b border-border bg-card px-3 py-2"
        role="toolbar"
        aria-label="Свойства выделения и общие действия"
    >
        <component :is="typeControls" v-if="typeControls !== null" />

        <div
            v-else-if="selected === null"
            class="flex items-center gap-2 whitespace-nowrap text-sm"
        >
            <span class="text-muted-foreground">Холст</span>
            <span class="tabular-nums"
                >{{ document.canvas.width }} × {{ document.canvas.height }}</span
            >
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

        <div class="ml-auto flex items-center gap-1">
            <Button
                variant="ghost"
                size="icon-sm"
                title="На передний план"
                :disabled="!canAct"
                @click="move('top')"
            >
                <ChevronsUp />
            </Button>
            <Button
                variant="ghost"
                size="icon-sm"
                title="Поднять"
                :disabled="!canAct"
                @click="move('up')"
            >
                <ChevronUp />
            </Button>
            <Button
                variant="ghost"
                size="icon-sm"
                title="Опустить"
                :disabled="!canAct"
                @click="move('down')"
            >
                <ChevronDown />
            </Button>
            <Button
                variant="ghost"
                size="icon-sm"
                title="На задний план"
                :disabled="!canAct"
                @click="move('bottom')"
            >
                <ChevronsDown />
            </Button>
            <Button
                variant="ghost"
                size="icon-sm"
                title="Дублировать"
                :disabled="!canAct"
                @click="duplicate"
            >
                <Copy />
            </Button>
            <Button
                variant="ghost"
                size="icon-sm"
                :title="selected?.isLocked === true ? 'Разблокировать' : 'Заблокировать'"
                :disabled="!canAct"
                @click="toggleLock"
            >
                <LockOpen v-if="selected?.isLocked === true" />
                <Lock v-else />
            </Button>
            <Button
                variant="ghost"
                size="icon-sm"
                title="Удалить"
                :disabled="!canAct"
                @click="remove"
            >
                <Trash2 />
            </Button>

            <span class="mx-1 h-6 w-px bg-border" aria-hidden="true" />

            <Button
                variant="ghost"
                size="icon-sm"
                title="Отменить"
                :disabled="!session.stores.document.canUndo"
                @click="session.stores.document.undo()"
            >
                <Undo2 />
            </Button>
            <Button
                variant="ghost"
                size="icon-sm"
                title="Повторить"
                :disabled="!session.stores.document.canRedo"
                @click="session.stores.document.redo()"
            >
                <Redo2 />
            </Button>

            <template v-for="action in session.registry.toolbarActions" :key="action.id">
                <Button
                    variant="ghost"
                    size="icon-sm"
                    :title="action.title"
                    :disabled="action.isDisabled?.() === true"
                    @click="action.run()"
                >
                    <component :is="action.icon" />
                </Button>
            </template>
        </div>
    </div>
</template>
