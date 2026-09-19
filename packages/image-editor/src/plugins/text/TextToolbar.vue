<script setup lang="ts">
import { AlignCenter, AlignLeft, AlignRight, Bold } from '@lucide/vue';
import { computed } from 'vue';
import TooltipButton from '../../components/TooltipButton.vue';
import { useEditorSession } from '../../composables/use-editor-session';
import { updateObject } from '../../core/commands';
import { findObject } from '../../core/document';
import type { TextAlign, TextObjectData } from './text-object';

// Контролы тулбара для выделенной надписи: шрифт, размер, цвет, начертание
// и выравнивание.
const props = defineProps<{ fonts: readonly string[] }>();

const session = useEditorSession();

const selected = computed(() => {
    const id = session.stores.selection.singleSelectedId;

    return id === null ? null : findObject(session.stores.document.document, id);
});

const data = computed<TextObjectData | null>(() =>
    selected.value === null ? null : (selected.value.data as TextObjectData),
);

function change(changes: Partial<TextObjectData>): void {
    const object = selected.value;
    const current = data.value;

    if (object === null || current === null) {
        return;
    }

    session.stores.document.apply((document) =>
        updateObject<TextObjectData>(document, object.id, { data: { ...current, ...changes } }),
    );
}

const alignments: readonly { value: TextAlign; title: string }[] = [
    { value: 'left', title: 'По левому краю' },
    { value: 'center', title: 'По центру' },
    { value: 'right', title: 'По правому краю' },
];
</script>

<template>
    <div v-if="data !== null" class="flex items-center gap-2 whitespace-nowrap">
        <span class="text-sm text-muted-foreground">Текст</span>

        <select
            class="rounded-md border border-border bg-background px-2 py-1 text-sm"
            aria-label="Шрифт"
            :value="data.fontFamily"
            @change="change({ fontFamily: ($event.target as HTMLSelectElement).value })"
        >
            <option v-for="font in props.fonts" :key="font" :value="font">
                {{ font.split(',')[0] }}
            </option>
        </select>

        <input
            type="number"
            min="8"
            max="512"
            class="w-16 rounded-md border border-border bg-background px-2 py-1 text-sm tabular-nums"
            aria-label="Размер шрифта"
            :value="data.fontSize"
            @change="change({ fontSize: Number(($event.target as HTMLInputElement).value) })"
        />

        <input
            type="color"
            class="size-7 cursor-pointer rounded border border-border bg-transparent"
            aria-label="Цвет текста"
            :value="data.fill"
            @input="change({ fill: ($event.target as HTMLInputElement).value })"
        />

        <TooltipButton
            variant="ghost"
            size="icon-sm"
            title="Полужирное начертание"
            :aria-pressed="data.weight === 'bold'"
            :class="data.weight === 'bold' ? 'bg-accent' : ''"
            @click="change({ weight: data.weight === 'bold' ? 'normal' : 'bold' })"
        >
            <Bold />
        </TooltipButton>

        <TooltipButton
            v-for="alignment in alignments"
            :key="alignment.value"
            variant="ghost"
            size="icon-sm"
            :title="alignment.title"
            :aria-pressed="data.align === alignment.value"
            :class="data.align === alignment.value ? 'bg-accent' : ''"
            @click="change({ align: alignment.value })"
        >
            <AlignLeft v-if="alignment.value === 'left'" />
            <AlignCenter v-else-if="alignment.value === 'center'" />
            <AlignRight v-else />
        </TooltipButton>
    </div>
</template>
