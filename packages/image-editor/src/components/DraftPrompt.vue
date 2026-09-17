<script setup lang="ts">
import { Button } from '../components/ui/button';
import { useEditorSession } from '../composables/use-editor-session';

// Черновик прошлого захода. Сцена на сервере не хранится, поэтому единственный
// способ не потерять работу — спросить, продолжать её или начинать заново.
const session = useEditorSession();
</script>

<template>
    <div
        class="pointer-events-auto flex max-w-sm flex-col gap-3 rounded-lg border border-border bg-card p-4 shadow-lg"
        role="dialog"
        aria-label="Черновик прошлого захода"
    >
        <p class="text-sm">Здесь остался черновик прошлого захода. Продолжить работу над ним?</p>
        <div class="flex gap-2">
            <Button size="sm" @click="session.continueDraft()">Продолжить</Button>
            <Button size="sm" variant="outline" @click="session.startFresh()">Начать заново</Button>
        </div>
    </div>
</template>
