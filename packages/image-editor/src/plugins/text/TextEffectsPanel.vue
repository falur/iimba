<script setup lang="ts">
import { computed, onBeforeUnmount, ref, useId, watch } from 'vue';
import { Button } from '../../components/ui/button';
import EffectSlider from '../../components/EffectSlider.vue';
import ExtraTextEffectControls from './ExtraTextEffectControls.vue';
import { useSelectedText } from './use-selected-text';
import TextPresetPreview from './TextPresetPreview.vue';
import {
    TEXT_EFFECT_PRESETS,
    textEffectPresetChanges,
    textEffectPresetPreview,
} from './effect-presets';
import type { TextEffects } from './text-data';

const { session, data, change, changeEffects } = useSelectedText();
const activeTab = ref('effects');
const tabId = useId();
const tabs = [
    { id: 'effects', title: 'Настройки' },
    { id: 'presets', title: 'Готовые' },
];
const previews = TEXT_EFFECT_PRESETS.map((preset) => ({
    preset,
    preview: textEffectPresetPreview(preset),
}));
const effects = computed(() => data.value?.effects);

watch(
    () => data.value === null,
    (isTextDeselected) => {
        if (isTextDeselected && session.activePanelTab.value === 'text-effects') {
            session.activePanelTab.value = 'text';
        }
    },
    { flush: 'sync' },
);
const sections: readonly { id: keyof TextEffects; title: string }[] = [
    { id: 'blurEnabled', title: 'Размытие' },
    { id: 'curveEnabled', title: 'Текст по дуге' },
    { id: 'strokeEnabled', title: 'Обводка текста' },
    { id: 'backgroundEnabled', title: 'Фон текста' },
    { id: 'shadowEnabled', title: 'Тень' },
    { id: 'hollowEnabled', title: 'Прозрачный контур' },
    { id: 'glowEnabled', title: 'Подсветка' },
    { id: 'echoEnabled', title: 'Эхо' },
    { id: 'spliceEnabled', title: 'Совмещение' },
    { id: 'neonEnabled', title: 'Неон' },
    { id: 'glitchEnabled', title: 'Искажение' },
];

function switchTab(event: KeyboardEvent): void {
    activeTab.value = activeTab.value === 'effects' ? 'presets' : 'effects';
    const buttons = (event.currentTarget as HTMLElement).parentElement?.querySelectorAll('button');
    buttons?.[activeTab.value === 'effects' ? 0 : 1]?.focus();
}

function setEnabled(key: keyof TextEffects, enabled: boolean): void {
    changeEffects({ [key]: enabled });
}
function start(): void {
    session.stores.document.begin();
}
function end(): void {
    session.stores.document.commit();
}
onBeforeUnmount(end);
</script>

<template>
    <div class="flex flex-col gap-4 p-3">
        <div class="flex items-center justify-between">
            <h3 class="text-sm font-semibold">Эффекты текста</h3>
            <Button variant="ghost" size="sm" @click="session.activePanelTab.value = 'text'"
                >К тексту</Button
            >
        </div>
        <p v-if="effects === undefined" class="text-sm text-muted-foreground">
            Выберите одну надпись на холсте или в списке слоёв.
        </p>
        <template v-else>
            <div
                role="tablist"
                aria-label="Настройка эффектов текста"
                class="flex border-b border-border"
            >
                <button
                    v-for="tab in tabs"
                    :id="`${tabId}-${tab.id}`"
                    :key="tab.id"
                    type="button"
                    role="tab"
                    :aria-selected="activeTab === tab.id"
                    :aria-controls="`${tabId}-${tab.id}-panel`"
                    :tabindex="activeTab === tab.id ? 0 : -1"
                    class="flex-1 px-2 py-2 text-sm focus-visible:outline-2 focus-visible:outline-ring"
                    :class="
                        activeTab === tab.id
                            ? 'border-b-2 border-primary text-foreground'
                            : 'text-muted-foreground'
                    "
                    @click="activeTab = tab.id"
                    @keydown.right.prevent="switchTab($event)"
                    @keydown.left.prevent="switchTab($event)"
                >
                    {{ tab.title }}
                </button>
            </div>
            <div
                v-if="activeTab === 'presets'"
                :id="`${tabId}-presets-panel`"
                role="tabpanel"
                :aria-labelledby="`${tabId}-presets`"
                class="flex flex-col gap-3"
            >
                <p class="text-xs text-muted-foreground">
                    Готовые стили: шрифт, цвет и эффекты одним нажатием. Текст и размер сохранятся.
                </p>
                <div class="grid grid-cols-2 gap-2">
                    <button
                        v-for="item in previews"
                        :key="item.preset.id"
                        type="button"
                        :aria-label="`Применить стиль: ${item.preset.title}`"
                        class="flex min-w-0 flex-col overflow-hidden rounded-md border border-border text-left transition-colors hover:border-primary focus-visible:outline-2 focus-visible:outline-ring"
                        @click="change(textEffectPresetChanges(item.preset, data?.fontSize))"
                    >
                        <TextPresetPreview
                            :preset="item.preview"
                            :background="item.preset.previewBackground"
                        />
                        <span class="w-full bg-card px-2 py-2 text-xs">{{
                            item.preset.title
                        }}</span>
                    </button>
                </div>
            </div>
            <div
                v-else
                :id="`${tabId}-effects-panel`"
                role="tabpanel"
                :aria-labelledby="`${tabId}-effects`"
                class="flex flex-col gap-4"
            >
                <section
                    v-for="section in sections"
                    :key="section.id"
                    class="border-b border-border pb-4"
                >
                    <label
                        class="flex cursor-pointer items-center justify-between gap-2 text-sm font-medium"
                    >
                        <span>{{ section.title }}</span>
                        <input
                            type="checkbox"
                            role="switch"
                            class="size-4 accent-primary"
                            :aria-label="section.title"
                            :checked="effects[section.id] === true"
                            @change="
                                setEnabled(section.id, ($event.target as HTMLInputElement).checked)
                            "
                        />
                    </label>
                    <div
                        v-if="effects[section.id] === true"
                        class="mt-4 flex flex-col gap-4 rounded-md bg-muted/40 p-3"
                    >
                        <ExtraTextEffectControls
                            :effect="section.id"
                            :effects="effects"
                            @change="changeEffects"
                            @start="start"
                            @end="end"
                        />
                        <template v-if="section.id === 'blurEnabled'">
                            <EffectSlider
                                label="Сила размытия"
                                :model-value="effects.blurRadius"
                                :max="40"
                                @update:model-value="changeEffects({ blurRadius: $event })"
                                @start="start"
                                @end="end"
                            />
                        </template>
                        <template v-if="section.id === 'curveEnabled'">
                            <EffectSlider
                                label="Изгиб"
                                :model-value="effects.curveAmount"
                                :min="-100"
                                :max="100"
                                @update:model-value="changeEffects({ curveAmount: $event })"
                                @start="start"
                                @end="end"
                            />
                            <p class="text-xs text-muted-foreground">
                                Отрицательные значения изгибают текст вниз.
                            </p>
                        </template>
                        <template v-if="section.id === 'strokeEnabled'">
                            <label class="flex items-center justify-between text-xs"
                                >Цвет обводки<input
                                    type="color"
                                    aria-label="Цвет обводки"
                                    :value="effects.strokeColor"
                                    @input="
                                        changeEffects({
                                            strokeColor: ($event.target as HTMLInputElement).value,
                                        })
                                    "
                            /></label>
                            <EffectSlider
                                label="Толщина обводки"
                                :model-value="effects.strokeWidth"
                                :max="30"
                                @update:model-value="changeEffects({ strokeWidth: $event })"
                                @start="start"
                                @end="end"
                            />
                            <label class="flex flex-col gap-2 text-xs"
                                >Углы обводки
                                <select
                                    class="rounded border border-border bg-background p-2"
                                    aria-label="Углы обводки"
                                    :value="effects.strokeJoin"
                                    @change="
                                        changeEffects({
                                            strokeJoin: ($event.target as HTMLSelectElement)
                                                .value as TextEffects['strokeJoin'],
                                        })
                                    "
                                >
                                    <option value="round">Скруглённые</option>
                                    <option value="miter">Острые</option>
                                    <option value="bevel">Скошенные</option>
                                </select>
                            </label>
                        </template>
                        <template v-if="section.id === 'backgroundEnabled'">
                            <label class="flex items-center justify-between text-xs"
                                >Цвет фона текста<input
                                    type="color"
                                    aria-label="Цвет фона текста"
                                    :value="effects.backgroundColor"
                                    @input="
                                        changeEffects({
                                            backgroundColor: ($event.target as HTMLInputElement)
                                                .value,
                                        })
                                    "
                            /></label>
                            <EffectSlider
                                label="Отступ фона"
                                :model-value="effects.backgroundPadding"
                                :max="100"
                                @update:model-value="changeEffects({ backgroundPadding: $event })"
                                @start="start"
                                @end="end"
                            />
                            <EffectSlider
                                label="Скругление фона"
                                :model-value="effects.backgroundRadius"
                                :max="100"
                                @update:model-value="changeEffects({ backgroundRadius: $event })"
                                @start="start"
                                @end="end"
                            />
                            <EffectSlider
                                label="Непрозрачность фона, %"
                                :model-value="Math.round(effects.backgroundOpacity * 100)"
                                :max="100"
                                @update:model-value="
                                    changeEffects({ backgroundOpacity: $event / 100 })
                                "
                                @start="start"
                                @end="end"
                            />
                        </template>
                        <template v-if="section.id === 'shadowEnabled'">
                            <label class="flex items-center justify-between text-xs"
                                >Цвет тени<input
                                    type="color"
                                    aria-label="Цвет тени"
                                    :value="effects.shadowColor"
                                    @input="
                                        changeEffects({
                                            shadowColor: ($event.target as HTMLInputElement).value,
                                        })
                                    "
                            /></label>
                            <EffectSlider
                                label="Размытие тени"
                                :model-value="effects.shadowBlur"
                                :max="100"
                                @update:model-value="changeEffects({ shadowBlur: $event })"
                                @start="start"
                                @end="end"
                            />
                            <EffectSlider
                                label="Смещение тени X"
                                :model-value="effects.shadowOffsetX"
                                :min="-100"
                                :max="100"
                                @update:model-value="changeEffects({ shadowOffsetX: $event })"
                                @start="start"
                                @end="end"
                            />
                            <EffectSlider
                                label="Смещение тени Y"
                                :model-value="effects.shadowOffsetY"
                                :min="-100"
                                :max="100"
                                @update:model-value="changeEffects({ shadowOffsetY: $event })"
                                @start="start"
                                @end="end"
                            />
                            <EffectSlider
                                label="Непрозрачность тени, %"
                                :model-value="Math.round(effects.shadowOpacity * 100)"
                                :max="100"
                                @update:model-value="changeEffects({ shadowOpacity: $event / 100 })"
                                @start="start"
                                @end="end"
                            />
                        </template>
                    </div>
                </section>
            </div>
        </template>
    </div>
</template>
