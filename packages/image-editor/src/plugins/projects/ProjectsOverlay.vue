<script setup lang="ts">
import { LoaderCircle } from '@lucide/vue';
import { ref, watch } from 'vue';
import {
    AlertDialog,
    AlertDialogContent,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogCancel,
    AlertDialogAction,
} from '../../components/ui/alert-dialog';
import type { ProjectsState } from './state';

const props = defineProps<{ state: ProjectsState; onCreate: (name: string) => Promise<void> }>();
const name = ref('');
watch(
    () => props.state.isCreateOpen.value,
    (open) => {
        if (open) name.value = '';
    },
);
async function create(): Promise<void> {
    if (!name.value.trim() || props.state.isLoading.value) return;
    props.state.isCreateOpen.value = false;
    await props.onCreate(name.value.trim());
}
</script>
<template>
    <div
        v-if="state.isLoading.value"
        class="absolute inset-0 z-40 flex items-center justify-center bg-background/70"
        role="status"
        aria-live="polite"
        aria-busy="true"
        @keydown.stop.prevent
    >
        <div
            class="flex items-center gap-3 rounded-lg border border-border bg-card px-5 py-4 shadow-lg"
        >
            <LoaderCircle class="size-5 animate-spin text-primary" aria-hidden="true" />
            <span class="text-sm">Загружаем проект…</span>
        </div>
    </div>
    <AlertDialog
        :open="state.isCreateOpen.value"
        @update:open="(open: boolean) => (state.isCreateOpen.value = open)"
    >
        <AlertDialogContent>
            <AlertDialogHeader>
                <AlertDialogTitle>Новый проект</AlertDialogTitle>
                <AlertDialogDescription
                    >Имя видно в списке проектов — по нему вы вернётесь к этой
                    работе.</AlertDialogDescription
                >
            </AlertDialogHeader>
            <input
                v-model="name"
                type="text"
                maxlength="255"
                class="w-full rounded-md border border-border bg-background px-2 py-1.5 text-base text-foreground"
                aria-label="Имя проекта"
                @keyup.enter="create"
            />
            <AlertDialogFooter>
                <AlertDialogCancel>Отмена</AlertDialogCancel>
                <AlertDialogAction :disabled="!name.trim() || state.isLoading.value" @click="create"
                    >Создать</AlertDialogAction
                >
            </AlertDialogFooter>
        </AlertDialogContent>
    </AlertDialog>
</template>
