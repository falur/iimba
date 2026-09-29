<script setup lang="ts">
import { Blend } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { PopoverRoot, PopoverAnchor, PopoverPortal, PopoverContent } from 'reka-ui';
import { Button } from './ui/button';
import { useEditorSession } from '../composables/use-editor-session';
import { setObjectsOpacity } from '../core/commands';

const session = useEditorSession();
const open = ref(false);
let editing = false;
const selected = computed(() =>
    session.stores.document.document.objects.filter(
        (object) => session.stores.selection.selectedIds.includes(object.id) && !object.isLocked,
    ),
);
const percent = computed(() => Math.round((selected.value[0]?.opacity ?? 1) * 100));
const mixed = computed(() =>
    selected.value.some((object) => object.opacity !== selected.value[0]?.opacity),
);
function start(): void {
    if (!editing) {
        session.stores.document.begin();
        editing = true;
    }
}
function end(): void {
    if (editing) {
        session.stores.document.commit();
        editing = false;
    }
}
function change(event: Event): void {
    const input = event.target as HTMLInputElement;
    if (input.value === '') return;
    session.stores.document.apply((document) =>
        setObjectsOpacity(
            document,
            session.stores.selection.selectedIds,
            Number(input.value) / 100,
        ),
    );
}
watch(
    () => session.stores.selection.selectedIds.join(','),
    () => {
        end();
        open.value = false;
    },
);
watch(open, (value) => {
    if (!value) end();
});
onBeforeUnmount(end);
</script>

<template>
    <PopoverRoot v-model:open="open">
        <PopoverAnchor as-child>
            <span class="inline-flex">
                <Button
                    variant="ghost"
                    size="sm"
                    title="Прозрачность слоя"
                    :disabled="selected.length === 0"
                    :aria-expanded="open"
                    aria-haspopup="dialog"
                    @click="open = !open"
                >
                    <Blend />
                    Прозрачность
                </Button>
            </span>
        </PopoverAnchor>
        <PopoverPortal :to="session.fullscreenTarget.value ?? undefined">
            <PopoverContent
                align="end"
                :side-offset="8"
                aria-label="Прозрачность слоя"
                class="z-50 w-64 rounded-lg border border-border bg-popover p-4 text-popover-foreground shadow-lg"
            >
                <div class="mb-3 text-sm font-medium">Прозрачность слоя</div>
                <label class="flex flex-col gap-3 text-xs">
                    <span>Непрозрачность, %</span>
                    <span class="flex items-center gap-3">
                        <input
                            type="range"
                            aria-label="Непрозрачность слоя"
                            min="0"
                            max="100"
                            step="1"
                            :value="percent"
                            class="min-w-0 flex-1 accent-primary"
                            @pointerdown="start"
                            @input="change"
                            @change="end"
                            @pointercancel="end"
                            @blur="end"
                        />
                        <input
                            type="number"
                            aria-label="Непрозрачность слоя, %"
                            min="0"
                            max="100"
                            step="1"
                            :value="mixed ? '' : percent"
                            :placeholder="mixed ? '—' : undefined"
                            class="w-16 rounded border border-border bg-background px-2 py-1 text-sm tabular-nums"
                            @change="change"
                        />
                    </span>
                </label>
                <p class="mt-3 text-xs text-muted-foreground">
                    {{
                        mixed
                            ? 'У выбранных слоёв разные значения.'
                            : '0% — невидимый, 100% — непрозрачный.'
                    }}
                </p>
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>
