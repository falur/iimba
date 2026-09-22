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
    WandSparkles,
} from '@lucide/vue';
import TooltipButton from '../../components/TooltipButton.vue';
import type { TextAlign } from './text-data';
import { useSelectedText } from './use-selected-text';

const props = defineProps<{ fonts: readonly string[] }>();
const { session, data, change } = useSelectedText();

const alignments: readonly { value: TextAlign; title: string }[] = [
    { value: 'left', title: 'По левому краю' },
    { value: 'center', title: 'По центру' },
    { value: 'right', title: 'По правому краю' },
];
</script>

<template>
    <div v-if="data !== null" class="flex min-w-0 flex-wrap items-center gap-1.5">
        <span class="text-sm text-muted-foreground">Текст</span>

        <select
            class="rounded-md border border-border bg-background px-2 py-1 text-sm"
            aria-label="Шрифт"
            :value="data.fontFamily"
            @change="change({ fontFamily: ($event.target as HTMLSelectElement).value })"
        >
            <option v-if="!props.fonts.includes(data.fontFamily)" :value="data.fontFamily">
                {{ data.fontFamily.split(',')[0] }}
            </option>
            <option
                v-for="font in props.fonts"
                :key="font"
                :value="font"
                :style="{ fontFamily: font }"
            >
                {{ font.split(',')[0] }}
            </option>
        </select>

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

        <TooltipButton
            v-if="session.activePanelTab.value === 'text'"
            title="Эффекты текста"
            @click="session.activePanelTab.value = 'text-effects'"
        >
            <WandSparkles />
        </TooltipButton>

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
