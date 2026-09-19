<script setup lang="ts">
import { computed } from 'vue';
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
            'flex border-border bg-card',
            variant === 'rail' ? 'h-full flex-row border-r' : 'w-full flex-col-reverse border-t',
        ]"
    >
        <div
            :class="[
                'flex shrink-0 gap-1',
                variant === 'rail'
                    ? 'w-20 flex-col overflow-y-auto p-2'
                    : 'flex-row overflow-x-auto p-2',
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
        </div>

        <div
            v-if="openTab !== null"
            :class="[
                'min-w-0 overflow-auto border-border',
                variant === 'rail' ? 'w-72 border-l' : 'max-h-[45dvh] w-full border-b',
            ]"
            role="tabpanel"
            :aria-label="openTab.title"
        >
            <component :is="openTab.panel" />
        </div>
    </div>
</template>
