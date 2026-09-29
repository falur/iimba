<script setup lang="ts">
import {
    AlignCenter,
    AlignLeft,
    AlignRight,
    Bold,
    Italic,
    Underline,
    Strikethrough,
    CaseUpper,
    ChevronDown,
    Check,
} from '@lucide/vue';
import { computed } from 'vue';
import {
    SelectRoot,
    SelectTrigger,
    SelectPortal,
    SelectContent,
    SelectViewport,
    SelectItem,
    SelectItemText,
    SelectItemIndicator,
} from 'reka-ui';
import { useEditorSession } from '../../composables/use-editor-session';
import TooltipButton from '../../components/TooltipButton.vue';
import type { TextAlign } from './text-data';
import { useSelectedText } from './use-selected-text';

const props = defineProps<{ fonts: readonly string[] }>();
const { data, change } = useSelectedText();
const session = useEditorSession();
const availableFonts = computed(() => [
    ...new Set([data.value?.fontFamily, ...props.fonts].filter((font): font is string => !!font)),
]);

const alignments: readonly { value: TextAlign; title: string }[] = [
    { value: 'left', title: 'По левому краю' },
    { value: 'center', title: 'По центру' },
    { value: 'right', title: 'По правому краю' },
];
</script>

<template>
    <div v-if="data !== null" class="flex min-w-0 flex-wrap items-center gap-1.5">
        <span class="text-sm text-muted-foreground">Текст</span>

        <SelectRoot
            :model-value="data.fontFamily"
            @update:model-value="
                (value) => {
                    if (typeof value === 'string') change({ fontFamily: value });
                }
            "
        >
            <SelectTrigger
                aria-label="Шрифт"
                class="flex min-h-11 w-full min-w-0 items-center justify-between gap-2 rounded-md border border-border bg-background px-3 py-2 text-left text-base focus-visible:outline-2 focus-visible:outline-ring"
            >
                <span class="truncate" :style="{ fontFamily: data.fontFamily }">{{
                    data.fontFamily.split(',')[0]
                }}</span>
                <ChevronDown class="size-4 shrink-0" />
            </SelectTrigger>
            <SelectPortal :to="session.fullscreenTarget.value ?? undefined">
                <SelectContent
                    position="popper"
                    align="start"
                    :side-offset="4"
                    :collision-padding="8"
                    class="z-[100] max-h-[min(60dvh,var(--reka-select-content-available-height))] w-[var(--reka-select-trigger-width)] min-w-0 overflow-hidden rounded-xl border border-border bg-popover text-popover-foreground shadow-xl"
                >
                    <SelectViewport class="p-1">
                        <SelectItem
                            v-for="font in availableFonts"
                            :key="font"
                            :value="font"
                            class="relative flex min-h-16 cursor-pointer flex-col justify-center gap-1 rounded-lg py-2 pl-3 pr-9 outline-none data-[highlighted]:bg-accent data-[state=checked]:bg-accent/60"
                        >
                            <SelectItemText class="text-xs text-muted-foreground">{{
                                font.split(',')[0]
                            }}</SelectItemText>
                            <span
                                aria-hidden="true"
                                class="block truncate text-xl leading-relaxed"
                                :style="{ fontFamily: font }"
                                >Привет, мир! Aa 123</span
                            >
                            <SelectItemIndicator class="absolute right-3 top-1/2 -translate-y-1/2"
                                ><Check class="size-4 text-primary"
                            /></SelectItemIndicator>
                        </SelectItem>
                    </SelectViewport>
                </SelectContent>
            </SelectPortal>
        </SelectRoot>

        <input
            type="number"
            min="1"
            max="2048"
            class="w-16 rounded-md border border-border bg-background px-2 py-1 text-sm tabular-nums"
            aria-label="Размер шрифта"
            :value="Math.round(data.fontSize * 10) / 10"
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
            title="Курсив"
            :aria-pressed="data.italic"
            :class="data.italic ? 'bg-accent' : ''"
            @click="change({ italic: !data.italic })"
            ><Italic
        /></TooltipButton>
        <TooltipButton
            title="Подчёркнутый"
            :aria-pressed="data.underline"
            :class="data.underline ? 'bg-accent' : ''"
            @click="change({ underline: !data.underline })"
            ><Underline
        /></TooltipButton>
        <TooltipButton
            title="Зачёркнутый"
            :aria-pressed="data.strikethrough"
            :class="data.strikethrough ? 'bg-accent' : ''"
            @click="change({ strikethrough: !data.strikethrough })"
            ><Strikethrough
        /></TooltipButton>
        <TooltipButton
            :title="data.uppercase ? 'Вернуть исходный регистр' : 'Все прописные'"
            :aria-pressed="data.uppercase"
            :class="data.uppercase ? 'bg-accent' : ''"
            @click="change({ uppercase: !data.uppercase })"
            ><CaseUpper
        /></TooltipButton>

        <div class="flex shrink-0 items-center gap-1">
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
    </div>
</template>
