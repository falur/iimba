<script setup lang="ts">
import { X } from '@lucide/vue';
import { useEditorSession } from '../composables/use-editor-session';

// Сообщения пользователю. В рабочей сборке пакета вывода в консоль браузера нет:
// отброшенный объект черновика и отказ загрузки видны прямо в интерфейсе.
const session = useEditorSession();
</script>

<template>
    <div
        v-if="session.messages.value.length > 0"
        class="pointer-events-auto flex max-w-sm flex-col gap-2"
    >
        <div
            v-for="(message, index) in session.messages.value"
            :key="`${index}-${message}`"
            class="flex items-start gap-2 rounded-md border border-border bg-card px-3 py-2 text-xs shadow-sm"
            role="status"
        >
            <span class="min-w-0 flex-1 break-words">{{ message }}</span>
            <button
                type="button"
                class="shrink-0 text-muted-foreground hover:text-foreground"
                aria-label="Скрыть сообщение"
                @click="session.dismissMessage(index)"
            >
                <X class="size-3.5" />
            </button>
        </div>
    </div>
</template>
