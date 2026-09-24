<script setup lang="ts">
import { useInfiniteQuery } from '@tanstack/vue-query';
import { FilePlus2, ImagePlus, Pencil, Trash2 } from '@lucide/vue';
import { useMediaQuery } from '@vueuse/core';
import { computed, ref } from 'vue';
import TooltipButton from '../../components/TooltipButton.vue';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '../../components/ui/alert-dialog';
import { Button } from '../../components/ui/button';
import { useEditorSession } from '../../composables/use-editor-session';
import type { EditorProject, ProjectsAdapter } from './adapter';
import { flattenProjectPages, projectsPageQuery } from './queries';
import type { ProjectsState } from './state';
import { formatUpdatedAt } from './state';

// Вкладка проектов: кнопка
// новой работы и список сохранённых. Сеть панель не знает — все обращения
// идут через адаптер, а решения принимает плагин.
const props = defineProps<{
    adapter: ProjectsAdapter;
    state: ProjectsState;
    onOpen: (project: EditorProject) => Promise<void>;
    onNew: () => void;
    acceptedTypes: readonly string[];
    onImage?: (file: File) => Promise<void>;
    onRename: (project: EditorProject, name: string) => Promise<void>;
    onDelete: (project: EditorProject) => Promise<void>;
}>();

const session = useEditorSession();

// На узком экране панель живёт в нижнем листе и закрывает его при выборе
// проекта: иначе холст остался бы наполовину закрытым.
const isWideScreen = useMediaQuery('(min-width: 768px) and (pointer: fine)');

const query = useInfiniteQuery(projectsPageQuery(props.adapter));

const current = props.state.current;

/**
 * Строки списка. Имя и дата текущего проекта берутся из плагина: он знает
 * о последнем сохранении раньше, чем список успевает перечитаться.
 */
const projects = computed<readonly EditorProject[]>(() =>
    flattenProjectPages(query.data.value?.pages ?? []).map((project) =>
        project.id === current.value?.id ? current.value : project,
    ),
);

const isBusy = ref(false);
const input = ref<HTMLInputElement | null>(null);

async function importImage(event: Event): Promise<void> {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0];
    target.value = '';
    if (file === undefined || props.onImage === undefined) return;
    await busy(() => props.onImage!(file));
}

// Открытость диалога и его предмет живут порознь: закрытие приходит раньше
// нажатия на кнопку, и общее состояние обнуляло бы выбор до того, как
// действие о нём узнает.
const isNameOpen = ref(false);
const isConfirmOpen = ref(false);
const name = ref('');
const renamed = ref<EditorProject | null>(null);
const pendingDeletion = ref<EditorProject | null>(null);

const isNameEmpty = computed(() => name.value.trim() === '');

async function busy(action: () => Promise<void>): Promise<void> {
    isBusy.value = true;

    try {
        await action();
    } finally {
        isBusy.value = false;
    }
}

function askNewProject(): void {
    props.onNew();
}

function askRename(project: EditorProject): void {
    renamed.value = project;
    name.value = project.name;
    isNameOpen.value = true;
}

async function confirmName(): Promise<void> {
    const value = name.value.trim();
    const project = renamed.value;

    if (value === '') {
        return;
    }

    isNameOpen.value = false;
    renamed.value = null;

    if (project !== null) await busy(() => props.onRename(project, value));
}

function askDeletion(project: EditorProject): void {
    pendingDeletion.value = project;
    isConfirmOpen.value = true;
}

async function confirmDeletion(): Promise<void> {
    const project = pendingDeletion.value;

    isConfirmOpen.value = false;
    pendingDeletion.value = null;

    if (project !== null) {
        await busy(() => props.onDelete(project));
    }
}

async function open(project: EditorProject): Promise<void> {
    if (project.id === current.value?.id) {
        return;
    }

    if (!isWideScreen.value) {
        session.activePanelTab.value = null;
    }

    await busy(() => props.onOpen(project));
}
</script>

<template>
    <div class="flex flex-col gap-3 p-3">
        <Button size="sm" :disabled="isBusy" @click="askNewProject">
            <FilePlus2 />
            Новый
        </Button>

        <Button
            v-if="onImage"
            size="sm"
            variant="outline"
            :disabled="isBusy || state.isLoading.value"
            @click="input?.click()"
        >
            <ImagePlus />
            {{ isBusy ? 'Подождите…' : 'Из изображения' }}
        </Button>
        <input
            ref="input"
            type="file"
            class="hidden"
            :accept="acceptedTypes.join(',')"
            aria-label="Изображение для нового проекта"
            @change="importImage"
        />

        <p v-if="query.isPending.value" class="text-xs text-muted-foreground">Загружаем проекты…</p>

        <p v-else-if="query.isError.value" class="text-xs text-destructive">
            Проекты не загрузились. Попробуйте ещё раз.
        </p>

        <p v-else-if="projects.length === 0" class="text-xs text-muted-foreground">
            Сохранённых работ пока нет. Начните новую — она останется здесь и откроется на любом
            вашем устройстве.
        </p>

        <ul v-else class="flex flex-col gap-1">
            <li
                v-for="project in projects"
                :key="project.id"
                class="flex items-center gap-1 rounded-md border px-2 py-1.5 transition-colors"
                :class="
                    project.id === current?.id
                        ? 'border-primary bg-accent'
                        : 'border-transparent hover:border-border'
                "
            >
                <button
                    type="button"
                    class="flex min-w-0 flex-1 flex-col text-left"
                    :aria-current="project.id === current?.id ? 'true' : undefined"
                    :aria-label="`Открыть проект «${project.name}»`"
                    :disabled="isBusy"
                    @click="open(project)"
                >
                    <span class="truncate text-sm">{{ project.name }}</span>
                    <span class="text-[10px] text-muted-foreground">
                        {{ formatUpdatedAt(project.updatedAt) }}
                    </span>
                </button>

                <TooltipButton title="Переименовать" :disabled="isBusy" @click="askRename(project)">
                    <Pencil class="size-4" />
                </TooltipButton>

                <TooltipButton title="Удалить" :disabled="isBusy" @click="askDeletion(project)">
                    <Trash2 class="size-4" />
                </TooltipButton>
            </li>
        </ul>

        <Button
            v-if="query.hasNextPage.value"
            size="sm"
            variant="outline"
            :disabled="query.isFetchingNextPage.value"
            @click="query.fetchNextPage()"
        >
            {{ query.isFetchingNextPage.value ? 'Загружаем…' : 'Показать ещё' }}
        </Button>

        <p class="text-xs leading-relaxed text-muted-foreground">
            Работа сохраняется сама: нажимать «Сохранить» не нужно.
        </p>

        <AlertDialog :open="isNameOpen" @update:open="(open: boolean) => (isNameOpen = open)">
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {{ renamed === null ? 'Новый проект' : 'Переименовать проект' }}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        Имя видно в списке проектов — по нему вы вернётесь к этой работе.
                    </AlertDialogDescription>
                </AlertDialogHeader>

                <input
                    v-model="name"
                    type="text"
                    maxlength="255"
                    class="w-full rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground"
                    aria-label="Имя проекта"
                    @keyup.enter="confirmName"
                />

                <AlertDialogFooter>
                    <AlertDialogCancel>Отмена</AlertDialogCancel>
                    <AlertDialogAction :disabled="isNameEmpty" @click="confirmName">
                        {{ renamed === null ? 'Создать' : 'Переименовать' }}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>

        <AlertDialog :open="isConfirmOpen" @update:open="(open: boolean) => (isConfirmOpen = open)">
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>Удалить проект?</AlertDialogTitle>
                    <AlertDialogDescription>
                        Проект «{{ pendingDeletion?.name }}» удалится вместе со сценой, и вернуться
                        к этой работе будет нельзя. Картинки останутся в галерее и в истории
                        генераций.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Отмена</AlertDialogCancel>
                    <AlertDialogAction @click="confirmDeletion">Удалить</AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </div>
</template>
