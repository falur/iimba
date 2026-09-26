<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';
import { Button } from '../../components/ui/button';
import EffectSlider from '../../components/EffectSlider.vue';
import { useEditorSession } from '../../composables/use-editor-session';
import { findObject } from '../../core/document';
import { updateObject } from '../../core/commands';
import type { ImageObjectData } from './image-object';
import {
    DEFAULT_IMAGE_APPEARANCE,
    IMAGE_FILTERS,
    IMAGE_MASKS,
    parseImageAppearance,
    type ImageAppearance,
} from './appearance';
import ImagePreview from './ImagePreview.vue';
const session = useEditorSession();
const tab = ref('filters');
const id = useId();
const tabs = [
    { id: 'filters', title: 'Фильтры' },
    { id: 'effects', title: 'Эффекты' },
    { id: 'masks', title: 'Маски' },
];
const selected = computed(() => {
    const id = session.stores.selection.singleSelectedId;
    const object = id === null ? null : findObject(session.stores.document.document, id);
    return object?.type === 'image' ? object : null;
});
const data = computed(() => selected.value?.data as ImageObjectData | undefined);
const appearance = computed(() => parseImageAppearance(data.value?.appearance));
const groups = [...new Set(IMAGE_FILTERS.map((filter) => filter.group))].map((title) => ({
    title,
    filters: IMAGE_FILTERS.filter((filter) => filter.group === title),
}));
const adjustments: { key: keyof ImageAppearance; title: string; min: number; max: number }[] = [
    { key: 'blur', title: 'Размытие', min: 0, max: 40 },
    { key: 'brightness', title: 'Яркость', min: -100, max: 100 },
    { key: 'temperature', title: 'Температура', min: -100, max: 100 },
    { key: 'contrast', title: 'Контраст', min: -100, max: 100 },
    { key: 'shadows', title: 'Светлота теней', min: -100, max: 100 },
    { key: 'whites', title: 'Светлые области', min: -100, max: 100 },
    { key: 'blacks', title: 'Тёмные области', min: -100, max: 100 },
    { key: 'vibrance', title: 'Красочность', min: -100, max: 100 },
    { key: 'saturation', title: 'Насыщенность', min: -100, max: 100 },
    { key: 'borderWidth', title: 'Толщина границы', min: 0, max: 100 },
    { key: 'radius', title: 'Скругление углов, %', min: 0, max: 100 },
];
const busy = ref(false);
let revision = 0;
const afterPaint = () =>
    new Promise<void>((resolve) =>
        requestAnimationFrame(() => requestAnimationFrame(() => resolve())),
    );
async function change(values: Partial<ImageAppearance>): Promise<void> {
    if (busy.value || !selected.value || !data.value || selected.value.isLocked) return;
    const object = selected.value;
    const next = {
        ...data.value,
        appearance: parseImageAppearance({ ...appearance.value, ...values }),
    };
    const currentRevision = ++revision;
    busy.value = true;
    try {
        // Дать браузеру показать индикатор до синхронной обработки пикселей.
        await afterPaint();
        if (
            currentRevision !== revision ||
            selected.value?.id !== object.id ||
            selected.value.isLocked
        )
            return;
        session.stores.document.apply((document) =>
            updateObject(document, object.id, { data: next }),
        );
        await nextTick();
        await afterPaint();
    } finally {
        if (currentRevision === revision) busy.value = false;
    }
}
function navigate(event: KeyboardEvent, index: number, direction: number): void {
    const next = (index + direction + tabs.length) % tabs.length;
    tab.value = tabs[next]!.id;
    (event.currentTarget as HTMLElement).parentElement?.querySelectorAll('button')[next]?.focus();
}
watch(
    () => selected.value?.id,
    () => {
        revision++;
        busy.value = false;
        if (!selected.value && session.activePanelTab.value === 'image-effects')
            session.activePanelTab.value = 'image';
    },
);
onBeforeUnmount(() => {
    revision++;
});
</script>
<template>
    <div class="flex flex-col gap-4 p-3">
        <div class="flex items-center justify-between">
            <h3 class="text-sm font-semibold">Оформление изображения</h3>
        </div>
        <template v-if="selected && data">
            <div
                role="tablist"
                aria-label="Оформление изображения"
                class="flex border-b border-border"
            >
                <button
                    v-for="(item, index) in tabs"
                    :id="`${id}-${item.id}`"
                    :key="item.id"
                    type="button"
                    role="tab"
                    :aria-selected="tab === item.id"
                    :aria-controls="`${id}-panel`"
                    :tabindex="tab === item.id ? 0 : -1"
                    class="flex-1 px-1 py-2 text-sm focus-visible:outline-2 focus-visible:outline-ring"
                    :class="tab === item.id ? 'border-b-2 border-primary' : 'text-muted-foreground'"
                    @click="tab = item.id"
                    @keydown.right.prevent="navigate($event, index, 1)"
                    @keydown.left.prevent="navigate($event, index, -1)"
                >
                    {{ item.title }}
                </button>
            </div>
            <p
                v-if="busy"
                role="status"
                class="flex items-center gap-2 text-xs text-muted-foreground"
            >
                <span
                    class="size-3 animate-spin rounded-full border-2 border-current border-t-transparent"
                    aria-hidden="true"
                />
                Применяем оформление…
            </p>
            <fieldset
                :id="`${id}-panel`"
                role="tabpanel"
                :aria-labelledby="`${id}-${tab}`"
                :disabled="selected.isLocked || busy"
                :aria-busy="busy"
                class="flex min-w-0 flex-col gap-4 disabled:opacity-50"
            >
                <template v-if="tab === 'filters'">
                    <Button
                        variant="outline"
                        size="sm"
                        :aria-pressed="appearance.filter === 'none'"
                        @click="change({ filter: 'none' })"
                        >Без фильтра</Button
                    >
                    <EffectSlider
                        commit-on-change
                        v-if="appearance.filter !== 'none'"
                        label="Интенсивность, %"
                        :model-value="appearance.intensity"
                        :max="100"
                        @update:model-value="change({ intensity: $event })"
                    />
                    <section v-for="group in groups" :key="group.title" class="flex flex-col gap-2">
                        <h4 class="text-xs font-medium text-muted-foreground">{{ group.title }}</h4>
                        <div class="grid grid-cols-2 gap-2">
                            <button
                                v-for="filter in group.filters"
                                :key="filter.id"
                                type="button"
                                :aria-label="`Фильтр: ${filter.title}`"
                                :aria-pressed="appearance.filter === filter.id"
                                class="min-w-0 overflow-hidden rounded-md border p-1 text-xs focus-visible:outline-2 focus-visible:outline-ring"
                                :class="
                                    appearance.filter === filter.id
                                        ? 'border-primary bg-accent'
                                        : 'border-border hover:border-primary'
                                "
                                @click="change({ filter: filter.id, intensity: 100 })"
                            >
                                <ImagePreview
                                    :src="data.src"
                                    :cross-origin="data.isCrossOrigin"
                                    :ratio="selected.width / selected.height"
                                    :appearance="{ ...DEFAULT_IMAGE_APPEARANCE, filter: filter.id }"
                                /><span class="block py-2">{{ filter.title }}</span>
                            </button>
                        </div>
                    </section>
                </template>
                <template v-else-if="tab === 'effects'">
                    <EffectSlider
                        commit-on-change
                        v-for="setting in adjustments"
                        :key="setting.key"
                        :label="setting.title"
                        :model-value="Number(appearance[setting.key])"
                        :min="setting.min"
                        :max="setting.max"
                        @update:model-value="change({ [setting.key]: $event })"
                    />
                    <label class="flex items-center justify-between text-xs"
                        >Цвет границы<input
                            type="color"
                            aria-label="Цвет границы"
                            :value="appearance.borderColor"
                            @change="
                                change({ borderColor: ($event.target as HTMLInputElement).value })
                            "
                    /></label>
                    <label
                        class="flex items-center justify-between border-t border-border pt-3 text-sm"
                        >Тень<input
                            type="checkbox"
                            role="switch"
                            :checked="appearance.shadowEnabled"
                            @change="
                                change({
                                    shadowEnabled: ($event.target as HTMLInputElement).checked,
                                })
                            "
                    /></label>
                    <template v-if="appearance.shadowEnabled">
                        <label class="flex items-center justify-between text-xs"
                            >Цвет тени<input
                                type="color"
                                aria-label="Цвет тени изображения"
                                :value="appearance.shadowColor"
                                @change="
                                    change({
                                        shadowColor: ($event.target as HTMLInputElement).value,
                                    })
                                "
                        /></label>
                        <EffectSlider
                            commit-on-change
                            label="Размытие тени"
                            :model-value="appearance.shadowBlur"
                            :max="100"
                            @update:model-value="change({ shadowBlur: $event })"
                        />
                        <EffectSlider
                            commit-on-change
                            label="Смещение тени X"
                            :model-value="appearance.shadowX"
                            :min="-200"
                            :max="200"
                            @update:model-value="change({ shadowX: $event })"
                        />
                        <EffectSlider
                            commit-on-change
                            label="Смещение тени Y"
                            :model-value="appearance.shadowY"
                            :min="-200"
                            :max="200"
                            @update:model-value="change({ shadowY: $event })"
                        />
                        <EffectSlider
                            commit-on-change
                            label="Непрозрачность тени, %"
                            :model-value="Math.round(appearance.shadowOpacity * 100)"
                            :max="100"
                            @update:model-value="change({ shadowOpacity: $event / 100 })"
                        />
                    </template>
                </template>
                <template v-else>
                    <p class="text-xs text-muted-foreground">
                        Форма обрезает изображение, сохраняя исходный файл.
                    </p>
                    <div class="grid grid-cols-2 gap-2">
                        <button
                            v-for="mask in IMAGE_MASKS"
                            :key="mask.id"
                            type="button"
                            :aria-label="`Маска: ${mask.title}`"
                            :aria-pressed="appearance.mask === mask.id"
                            class="min-w-0 overflow-hidden rounded-md border p-1 text-xs focus-visible:outline-2 focus-visible:outline-ring"
                            :class="
                                appearance.mask === mask.id
                                    ? 'border-primary bg-accent'
                                    : 'border-border hover:border-primary'
                            "
                            @click="change({ mask: mask.id })"
                        >
                            <ImagePreview
                                :src="data.src"
                                :cross-origin="data.isCrossOrigin"
                                :ratio="selected.width / selected.height"
                                :appearance="{ ...DEFAULT_IMAGE_APPEARANCE, mask: mask.id }"
                            /><span class="block py-2">{{ mask.title }}</span>
                        </button>
                    </div>
                </template>
                <Button variant="outline" size="sm" @click="change(DEFAULT_IMAGE_APPEARANCE)"
                    >Сбросить оформление</Button
                >
            </fieldset>
        </template>
        <p v-else class="text-sm text-muted-foreground">Выберите одно изображение.</p>
    </div>
</template>
