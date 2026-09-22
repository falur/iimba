<script setup lang="ts">
import { computed } from 'vue';
import { X } from '@lucide/vue';
import HorizontalScroll from './HorizontalScroll.vue';
import { useEditorSession } from '../composables/use-editor-session';

// Лента вкладок с раскрывающейся панелью. Вкладки приносят плагины: ядро
// о них не знает. На узком экране та же лента и та же панель показываются
// нижним листом — отдельного набора вкладок для телефона нет.
const props = defineProps<{ variant: 'rail' | 'sheet'; openTabId: string | null }>();
const emit = defineEmits<{ 'update:openTabId': [value: string | null] }>();

const session = useEditorSession();
const tabs = computed(() => session.registry.panelTabs);
const navigationTabs = computed(() => tabs.value.filter((tab) => !tab.contextualObjectType));
const openTab = computed(() => tabs.value.find((tab) => tab.id === props.openTabId) ?? null);

function toggle(id: string): void {
    emit('update:openTabId', props.openTabId === id ? null : id);
}
</script>

<template>
    <div
        :class="[
            'shrink-0 border-border bg-card',
            variant === 'rail'
                ? 'flex h-full flex-row border-r'
                : 'relative flex w-full flex-col-reverse border-t',
        ]"
    >
        <component
            :is="variant === 'sheet' ? HorizontalScroll : 'div'"
            :content-class="variant === 'sheet' ? 'flex gap-1 p-2' : undefined"
            :class="[
                'shrink-0',
                variant === 'rail' ? 'flex w-20 flex-col gap-1 overflow-y-auto p-2' : 'w-full',
            ]"
            role="tablist"
            aria-label="Разделы редактора"
        >
            <button
                v-for="tab in navigationTabs"
                :key="tab.id"
                type="button"
                role="tab"
                :aria-selected="tab.id === openTabId"
                :class="[
                    'flex min-w-16 flex-col items-center gap-1 rounded-md px-2 py-2 text-[11px] transition-colors',
                    tab.id === openTabId
                        ? 'bg-accent text-accent-foreground'
                        : 'text-muted-foreground hover:bg-accent/60 hover:text-accent-foreground',
                ]"
                @click="toggle(tab.id)"
            >
                <component :is="tab.icon" class="size-5" />
                <span class="leading-tight">{{ tab.title }}</span>
            </button>

            <p
                v-if="navigationTabs.length === 0"
                class="px-2 py-3 text-[11px] leading-snug text-muted-foreground"
            >
                Вкладок нет: редактор собран без плагинов.
            </p>
        </component>

        <div
            v-if="openTab !== null"
            :class="[
                'min-w-0 overflow-auto overscroll-contain border-border',
                variant === 'rail'
                    ? 'w-72 border-l'
                    : 'absolute inset-x-0 bottom-full z-30 max-h-[55dvh] w-full rounded-t-2xl border border-b-0 bg-zinc-50 shadow-[0_-12px_32px_rgb(0_0_0/0.24)] dark:border-zinc-600/70 dark:bg-zinc-800 dark:shadow-[0_-12px_36px_rgb(0_0_0/0.5)]',
            ]"
            role="tabpanel"
            :aria-label="openTab.title"
        >
            <div
                v-if="variant === 'sheet'"
                class="sticky top-0 z-10 flex items-center justify-between border-b border-zinc-200 bg-zinc-50 px-3 dark:border-zinc-700 dark:bg-zinc-800"
            >
                <span class="text-sm font-medium">{{ openTab.title }}</span>
                <button
                    type="button"
                    class="flex size-11 items-center justify-center"
                    aria-label="Закрыть панель"
                    @click="emit('update:openTabId', null)"
                >
                    <X class="size-5" />
                </button>
            </div>
            <component :is="openTab.panel" />
        </div>
    </div>
</template>
